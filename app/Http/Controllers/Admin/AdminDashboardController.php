<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lead;
use App\Models\NikahProfile;
use App\Models\NikahReport;
use App\Models\CounselingBooking;
use App\Models\Post;
use App\Models\QuranAdmission;
use App\Models\QuranClassGroup;
use App\Models\QuranGroupStudent;
use App\Models\QuranLiveCourse;
use App\Models\QuranSubscription;
use App\Models\Subscriber;
use App\Models\Donation;
use App\Models\User;
use App\Models\VolunteerApplication;

class AdminDashboardController extends Controller
{
    public function index()
    {
        // 29 Dec 2026: GET /admin failed 24 times in the morning rush. These 35
        // counts are kept for 60 seconds (the inbox below uses AdminBadges, which
        // clears itself when a lead or profile changes).
        $build = fn () => $this->stats();
        $stats = rescue(fn () => \Illuminate\Support\Facades\Cache::remember('admin_dashboard.stats', 60, $build), $build, false);

        $inbox = \App\Support\AdminInbox::items();
        $week = \App\Support\AdminInbox::week();

        return view('admin.dashboard', compact('stats', 'inbox', 'week'));
    }

    private function stats(): array
    {
        return [
            // Users
            'total_users'               => User::count(),
            'new_users_this_month'      => User::whereMonth('created_at', now()->month)->count(),

            // Nikah
            'pending_nikah_payments'    => NikahProfile::where('payment_status', 'submitted')->count(),
            'pending_nikah_verification' => NikahProfile::where('payment_status', 'confirmed')
                ->where('verification_status', 'pending')->count(),
            'total_nikah_profiles'      => NikahProfile::count(),
            'verified_nikah_profiles'   => NikahProfile::where('verification_status', 'verified')->count(),
            'pending_nikah_reports'     => NikahReport::where('status', 'pending')->count(),
            'pending_package_payments'  => Lead::where('package_payment_status', 'submitted')->count(),

            // Quran Self-Paced Courses — track-filtered so these numbers
            // don't silently blend in Digital Skills courses now that the
            // two share the same courses/enrollments/certificates tables.
            'total_courses'             => Course::where('track', 'quran')->count(),
            'published_courses'         => Course::where('track', 'quran')->where('is_published', true)->count(),
            'total_enrollments'         => Enrollment::whereHas('course', fn ($q) => $q->where('track', 'quran'))->count(),
            'total_certificates'        => Certificate::whereHas('course', fn ($q) => $q->where('track', 'quran'))->count(),

            // Digital Skills
            'total_skills_courses'      => Course::where('track', 'skills')->count(),
            'published_skills_courses'  => Course::where('track', 'skills')->where('is_published', true)->count(),
            'total_skills_enrollments'  => Enrollment::whereHas('course', fn ($q) => $q->where('track', 'skills'))->count(),
            'total_skills_certificates' => Certificate::whereHas('course', fn ($q) => $q->where('track', 'skills'))->count(),

            // Quran Live Classes
            'total_live_courses'        => QuranLiveCourse::count(),
            'published_live_courses'    => QuranLiveCourse::where('is_published', true)->count(),
            'total_class_groups'        => QuranClassGroup::count(),
            'active_class_groups'       => QuranClassGroup::where('is_active', true)->count(),
            'total_live_students'       => QuranGroupStudent::where('status', 'active')->count(),
            'pending_admissions'        => QuranAdmission::where('status', 'pending')->count(),
            'total_admissions'          => QuranAdmission::count(),
            'pending_live_subscriptions' => QuranSubscription::where('payment_status', 'submitted')->count(),

            // Volunteers
            'pending_volunteers'        => VolunteerApplication::where('status', 'pending')->count(),
            'total_volunteers'          => VolunteerApplication::where('status', 'approved')->count(),

            // Donations
            'total_donations'           => Donation::count(),
            'pending_donations'         => Donation::where('payment_status', 'submitted')->count(),

            // Subscribers
            'total_subscribers'         => Subscriber::count(),

            // Public Posts
            'pending_posts'             => Post::where('status', 'pending')->count(),
            'published_posts'           => Post::where('status', 'published')->count(),

            // Family Support (Counseling Bookings)
            'counseling_requested' => CounselingBooking::where('status', 'requested')->count(),
            'counseling_confirmed' => CounselingBooking::where('status', 'confirmed')->count(),
            'counseling_completed' => CounselingBooking::where('status', 'completed')->count(),
            'counseling_cancelled' => CounselingBooking::whereIn('status', ['cancelled', 'no_show'])->count(),
        ];
    }
}
