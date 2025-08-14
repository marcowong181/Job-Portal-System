<?php

namespace App\Http\Controllers;


use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use App\Mail\JobNotificationEmail;
use App\Models\JobType;
use App\Models\SavedJob;
use App\Models\Category;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\User;

class JobsController extends Controller
{
    // Display jobs page with filters
    public function index(Request $request)
    {
        // Fetch active categories and job types
        $categories = Category::where('status', 1)->get();
        $jobTypes = JobType::where('status', 1)->get();

        // Query jobs with basic filtering
        $jobs = Job::where('status', 1);

        // Apply keyword search
        if (!empty($request->keyword)) {
            $jobs->where(function ($query) use ($request) {
                $query->orWhere('title', 'like', '%' . $request->keyword . '%')
                      ->orWhere('keywords', 'like', '%' . $request->keyword . '%');
            });
        }

        // Apply location filter
        if (!empty($request->location)) {
            $jobs->where('location', $request->location);
        }

        // Apply category filter
        if (!empty($request->category)) {
            $jobs->where('category_id', $request->category);
        }

        // Apply job type filter
        if (!empty($request->jobType)) {
            $jobTypeArray = explode(',', $request->jobType);
            $jobs->whereIn('job_type_id', $jobTypeArray);
        }

        // Apply experience filter
        if (!empty($request->experience)) {
            $jobs->where('experience', $request->experience);
        }

        // Eager load relationships and apply sorting
        $jobs->with(['jobType', 'category']);
        $jobs->orderBy('created_at', $request->sort == '0' ? 'ASC' : 'DESC');
        
        // Paginate and return the view
        $jobs = $jobs->paginate(9);

        return view('front.jobs', [
            'categories' => $categories,
            'jobTypes' => $jobTypes,
            'jobs' => $jobs,
            'jobTypeArray' => $jobTypeArray ?? []
        ]);
    }

    // Display job detail page
    public function detail($id)
    {
        // Fetch job details with related data
        $job = Job::where('id', $id)
                  ->where('status', 1)
                  ->with(['jobType', 'category'])
                  ->first();

        // Abort with 404 if job not found
        if (!$job) {
            abort(404);
        }

        // Check if user is logged in and count saved jobs
        $count = Auth::user()
            ? SavedJob::where('user_id', Auth::user()->id)
                      ->where('job_id', $id)
                      ->count()
            : 0;

        // Fetch job applications
        $applications = JobApplication::where('job_id', $id)
                                      ->with('user')
                                      ->get();

        return view('front.jobDetail', [
            'job' => $job,
            'count' => $count,
            'applications' => $applications
        ]);
    }

    // Handle job application submission
    public function applyJob(Request $request)
    {
        // Retrieve job ID from request
        $id = $request->id;

        // Fetch the job
        $job = Job::find($id);

        // Return error if job not found
        if (!$job) {
            $message = 'Job does not exist.';
            session()->flash('error', $message);
            return response()->json([
                'status' => false,
                'message' => $message
            ]);
        }

        // Prevent user from applying to own job
        $employer_id = $job->user_id;
        if ($employer_id == Auth::user()->id) {
            $message = 'You cannot apply to your own job.';
            session()->flash('error', $message);
            return response()->json([
                'status' => false,
                'message' => $message
            ]);
        }

        // Check if user already applied to this job
        $jobApplicationCount = JobApplication::where('user_id', Auth::user()->id)
                                            ->where('job_id', $id)
                                            ->count();

        if ($jobApplicationCount > 0) {
            $message = 'You already applied to this job.';
            session()->flash('error', $message);
            return response()->json([
                'status' => false,
                'message' => $message
            ]);
        }

        // Create new job application
        $application = new JobApplication();
        $application->job_id = $id;
        $application->user_id = Auth::user()->id;
        $application->employer_id = $employer_id;
        $application->applied_date = now();
        $application->save();

        // Send notification email to employer
        $employer = User::find($employer_id);

        $mailData = [
            'employer' => $employer,
            'user' => Auth::user(),
            'job' => $job,
        ];

        Mail::to($employer->email)->send(new JobNotificationEmail($mailData));

        // Success message
        $message = 'You have applied successfully!';

        session()->flash('success', $message);

        return response()->json([
            'status' => true,
            'message' => $message
        ]);
    }

    // Handle saving a job for a user
    public function saveJob(Request $request)
    {
        // Retrieve job ID from request
        $id = $request->id;

        // Fetch the job
        $job = Job::find($id);

        // Return error if job not found
        if (!$job) {
            session()->flash('error', 'Jobs not found');
            return response()->json([
                'status' => false,
            ]);
        }

        // Check if user already saved the job
        $count = SavedJob::where('user_id', Auth::user()->id)
                         ->where('job_id', $id)
                         ->count();

        if ($count > 0) {
            session()->flash('error', 'You already saved this job!');
            return response()->json([
                'status' => false,
            ]);
        }

        // Save the job for the user
        $savedJob = new SavedJob;
        $savedJob->job_id = $id;
        $savedJob->user_id = Auth::user()->id;
        $savedJob->save();

        session()->flash('success', 'You have saved the job successfully!');

        return response()->json([
            'status' => true,
        ]);
    }
}
