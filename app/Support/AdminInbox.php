<?php

namespace App\Support;

use App\Models\AdminMessage;
use App\Models\CounselorChangeRequest;
use App\Models\CourseFeePayment;
use App\Models\Donation;
use App\Models\DuaRequest;
use App\Models\Lead;
use App\Models\LeadCloseRequest;
use App\Models\NikahProfile;
use App\Models\ProposalBatch;
use App\Models\Question;
use App\Models\QuranAdmission;

/**
 * "Aaj ka kaam": every queue that waits on the office, with its count and the
 * page that works it (owner, 25 Dec 2026, admin audit D1/D2). Each count is
 * wrapped in rescue() so one missing table can't break the dashboard.
 */
class AdminInbox
{
    /** @return array<int, array{icon:string,label:string,count:int,url:string,tone:string}> */
    public static function items(?\App\Models\User $user = null): array
    {
        $user ??= auth()->user();
        $isAdmin = $user?->hasRole(['admin', 'super_admin']);
        $tomorrow = now()->addDay()->startOfDay();
        $open = array_values(array_diff(Lead::statusKeys(), array_merge(['verified'], Lead::INACTIVE_STATUSES)));

        $rows = [
            ['🆕', 'New leads today', fn () => Lead::where('created_at', '>=', now()->startOfDay())->count(), route('admin.leads.index', ['sort' => 'newest']), 'blue', 'leads'],
            ['🔴', 'Late: new leads with no call for 24 hours', fn () => Lead::late()->count(), route('admin.leads.index', ['status' => ['late']]), 'red', 'leads'],
            ['👤', 'Leads with no counselor', fn () => Lead::whereNull('assigned_to')->whereIn('status', $open)->count(), route('admin.leads.index', ['assigned_to' => 'none']), 'red', 'leads'],
            ['📞', 'Calls due today', fn () => Lead::whereNotNull('next_follow_up_at')->where('next_follow_up_at', '<', $tomorrow)->whereNotIn('status', Lead::NO_FOLLOW_UP_STATUSES)->count(), route('admin.leads.index', ['follow_ups_due' => 1]), 'amber', 'leads'],
            ['🔒', 'Close requests', fn () => LeadCloseRequest::pending()->count(), route('admin.leads.close-requests.index'), 'gray', 'leads'],
            ['🔓', 'Reopen requests', fn () => \App\Models\LeadReopenRequest::pending()->count(), route('admin.leads.close-requests.index'), 'gray', 'leads'],
            ['🔁', 'Counselor change requests', fn () => CounselorChangeRequest::pending()->count(), route('admin.leads.counselor-changes.index'), 'gray', 'leads'],
            ['💳', 'Nikah fee receipts to check', fn () => NikahProfile::where('payment_status', 'submitted')->count(), route('admin.nikah.payments'), 'amber', 'nikah'],
            ['✅', 'Profiles to verify', fn () => NikahProfile::where('payment_status', 'confirmed')->where('verification_status', 'pending')->count(), route('admin.nikah.verifications', ['payment_status' => 'confirmed', 'status' => 'pending']), 'green', 'nikah'],
            ['📋', 'Proposal batches to approve', fn () => ProposalBatch::where('status', 'pending_approval')->count(), route('admin.proposal-batches.index'), 'purple', 'probation-batches'],
            ['🎓', 'Certificate fee receipts', fn () => CourseFeePayment::where('status', 'submitted')->count(), route('admin.course-fees.index'), 'teal', null],
            ['❓', 'Q&A waiting for an answer', fn () => Question::where('status', 'pending')->count(), route('admin.questions.index'), 'purple', 'questions'],
            ['💬', 'Unread member messages', fn () => AdminMessage::where('is_read', false)->whereColumn('sender_id', 'user_id')->count(), route('admin.support-messages.index'), 'blue', null],
            ['🤲', 'Wall duas to review', fn () => DuaRequest::where('status', 'pending')->count(), route('admin.wall.index'), 'teal', 'wall'],
            ['💝', 'Donations to confirm', fn () => Donation::where('payment_status', 'submitted')->count(), route('admin.donations.index'), 'pink', 'donations'],
            ['📖', 'Quran class admissions', fn () => QuranAdmission::where('status', 'pending')->count(), route('admin.quran-admissions.index'), 'green', null],
        ];

        $items = [];
        foreach ($rows as [$icon, $label, $count, $url, $tone, $perm]) {
            // Staff see only the queues they can open (null = admin only).
            if (!$isAdmin && ($perm === null || !($user?->can($perm . '.view') || $user?->can($perm . '.manage')))) {
                continue;
            }
            $items[] = ['icon' => $icon, 'label' => $label, 'count' => AdminBadges::count('inbox.' . md5($label), fn () => (int) rescue($count, 0, false)), 'url' => $url, 'tone' => $tone];
        }

        return $items;
    }

    /** Last 7 days at a glance. */
    public static function week(): array
    {
        // Kept 5 minutes: a weekly glance (29 Dec 2026, server load).
        return (array) rescue(fn () => \Illuminate\Support\Facades\Cache::remember('admin_inbox.week', 300, fn () => self::weekCounts()), fn () => self::weekCounts(), false);
    }

    private static function weekCounts(): array
    {
        $since = now()->subDays(7);

        return [
            ['label' => 'New leads', 'value' => (int) rescue(fn () => Lead::where('created_at', '>=', $since)->count(), 0, false)],
            ['label' => 'Profiles verified', 'value' => (int) rescue(fn () => NikahProfile::where('verification_status', 'verified')->where('updated_at', '>=', $since)->count(), 0, false)],
            ['label' => 'Nikah fees confirmed (Rs)', 'value' => (int) rescue(fn () => NikahProfile::where('payment_status', 'confirmed')->where('payment_confirmed_at', '>=', $since)->sum('payment_amount'), 0, false)],
            ['label' => 'Course enrollments', 'value' => (int) rescue(fn () => \App\Models\Enrollment::where('created_at', '>=', $since)->count(), 0, false)],
        ];
    }
}
