<?php

namespace App\Http\Controllers;

use App\Models\QuranClassGroup;
use App\Models\QuranGroupStudent;
use App\Models\QuranLiveCourse;
use App\Support\LeadJourney;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    public function index()
    {
        $authUser = Auth::user();

        // Teacher and counselor accounts get their own purpose-built panels
        // instead of the member dashboard (Nikah/course-enrollment cards
        // that don't apply to their role).
        if ($authUser->hasRole('teacher')) {
            return $this->teacherDashboard($authUser);
        }

        if ($authUser->hasRole('family_counselor')) {
            return $this->counselorDashboard($authUser);
        }

        if ($authUser->hasRole('matchmaker')) {
            return $this->matchmakerDashboard($authUser);
        }

        return $this->memberDashboard($authUser);
    }

    // Direct link target for the Matchmaking nav dropdown's "Matchmaker
    // Dashboard" link, so an account that holds another role too (e.g.
    // counselor) doesn't get bounced to that other role's panel — unlike
    // index() above, this never falls through to a different dashboard.
    public function matchmaker()
    {
        $authUser = Auth::user();
        abort_unless($authUser->hasRole('matchmaker'), 403);

        return $this->matchmakerDashboard($authUser);
    }

    protected function matchmakerDashboard($authUser)
    {
        // Owner, 24 Dec 2026: tapping a headline card opens its clients
        // right below it (first 25, with call/WhatsApp and the quick
        // "call done" form), plus a link to the full filtered list. Web only:
        // matchmakerDashboardData() also feeds the NC app's API.
        // Bad Gateway, 29 Dec 2026: the page used to build all four panels
        // (100 client cards, each with its call form) on every load, at 10 AM
        // for every counselor at once. Now only the counts come with the page;
        // a panel's clients load when it is opened (matchmakerPanel()).
        // A "Call done" form that came back with errors is in that panel, so
        // its errors and old input are kept for the panel's own request.
        if (session()->has('errors')) {
            session()->reflash();
        }

        return view('dashboard.matchmaker', array_merge(['user' => $authUser], $this->matchmakerDashboardData($authUser)));
    }

    public const NC_PANELS = ['due', 'new', 'batches', 'registered'];

    // One dashboard panel's clients (first 25), loaded when it is opened.
    public function matchmakerPanel(string $key)
    {
        $authUser = Auth::user();
        abort_unless($authUser->hasRole('matchmaker') && in_array($key, self::NC_PANELS, true), 404);

        $q = \App\Models\Lead::where('assigned_to', $authUser->id);
        match ($key) {
            'due' => $q->whereDate('next_follow_up_at', '<=', now())->whereNotIn('status', \App\Models\Lead::NO_FOLLOW_UP_STATUSES),
            'new' => $q->where('status', 'new'),
            'batches' => $q->whereHas('proposalBatches', fn ($b) => $b->whereIn('status', ['sent', 'partially_responded'])),
            'registered' => $q->whereIn('status', \App\Models\Lead::REGISTERED_STATUSES),
        };
        $count = (clone $q)->count();
        $leads = $q->with(['nikahProfile', 'latestCloseRequest'])->orderByFollowUpPriority()->take(25)->get();

        return view('dashboard.partials.matchmaker-panel', [
            'key' => $key,
            'card' => self::ncPanelCards([$key => $count])[$key],
            'leads' => $leads,
        ]);
    }

    /** The four dashboard cards, given their counts. */
    public static function ncPanelCards(array $counts): array
    {
        $cards = [
            'due' => ['label' => '📞 ' . __('db.Calls Due Today'), 'color' => '#dc2626', 'all' => route('matchmaker.clients.index', ['due' => 1]), 'empty' => __("db.Nothing due — you're caught up.")],
            'new' => ['label' => '🆕 ' . __('db.New Leads'), 'color' => '#2563eb', 'all' => route('matchmaker.clients.index', ['status' => 'new']), 'empty' => __('db.No new leads right now.')],
            'batches' => ['label' => '💌 ' . __('db.Active Proposal Batches'), 'color' => '#9d174d', 'all' => route('matchmaker.clients.index', ['active_batches' => 1]), 'empty' => __('db.No proposal batch is waiting on a client.')],
            'registered' => ['label' => '✅ ' . __('db.Registered Clients'), 'color' => '#16a34a', 'all' => route('matchmaker.clients.index', ['registered' => 1]), 'empty' => __('db.No registered clients yet.'), 'hint' => __('db.Account made: Account Created, Payment Pending, Verified')],
        ];
        foreach ($cards as $k => $c) {
            $cards[$k]['count'] = (int) ($counts[$k] ?? 0);
        }

        return array_intersect_key($cards, $counts);
    }

    // Split out from matchmakerDashboard() so Api\V1\Matchmaker\DashboardController
    // can reuse the exact same stats/queries (via composition, not
    // inheritance — extending this class broke PHP's method-signature
    // compatibility check on index()) and JSON-encode them instead of
    // re-deriving a second copy that could drift from the web version.
    public function matchmakerDashboardData($authUser): array
    {
        $requests = \App\Models\NikahContactRequest::where('requested_by', $authUser->id)->get();

        $myLeads = \App\Models\Lead::where('assigned_to', $authUser->id);

        $myBatches = \App\Models\ProposalBatch::where('matchmaker_id', $authUser->id);

        $stats = [
            'total_profiles' => \App\Models\NikahProfile::where('is_active', true)->whereNull('suspended_at')->count(),
            'pending_requests' => $requests->where('status', 'pending')->count(),
            'approved_requests' => $requests->where('status', 'approved')->count(),
            'new_leads' => (clone $myLeads)->where('status', 'new')->count(),
            'follow_ups_due' => (clone $myLeads)->whereDate('next_follow_up_at', '<=', now())->whereNotIn('status', \App\Models\Lead::NO_FOLLOW_UP_STATUSES)->count(),
            'registered_leads' => (clone $myLeads)->whereIn('status', \App\Models\Lead::REGISTERED_STATUSES)->count(),
            'active_batches' => (clone $myBatches)->whereIn('status', ['sent', 'partially_responded'])->count(),
            'awaiting_response' => \App\Models\MatchProposal::whereHas('batch', fn($q) => $q->where('matchmaker_id', $authUser->id))->where('status', 'sent')->count(),
            'interested_this_week' => \App\Models\MatchProposal::whereHas('batch', fn($q) => $q->where('matchmaker_id', $authUser->id))->where('response', 'interested')->where('responded_at', '>=', now()->subDays(7))->count(),
        ];

        $followUps = (clone $myLeads)->whereDate('next_follow_up_at', '<=', now())
            ->whereNotIn('status', \App\Models\Lead::NO_FOLLOW_UP_STATUSES)
            ->orderBy('next_follow_up_at')
            ->take(5)
            ->get();

        $recentLeads = (clone $myLeads)->latest()->take(5)->get();

        $recentActivity = \App\Models\MatchmakingTimelineEvent::whereHas('lead', fn($q) => $q->where('assigned_to', $authUser->id))
            ->latest('created_at')
            ->take(6)
            ->get();

        // "Needs Your Attention" — the dashboard's reminder panel. Scoped to
        // open leads only (closed/not_interested aren't anyone's open task);
        // relations eager-loaded since LeadJourney checks each one per lead.
        $activeLeads = (clone $myLeads)
            ->whereNotIn('status', \App\Models\Lead::INACTIVE_STATUSES)
            ->orderByFollowUpPriority()
            ->with(['requirement.items', 'shortlistItems', 'proposalBatches'])
            ->get();

        return [
            'stats' => $stats,
            'followUps' => $followUps,
            'recentLeads' => $recentLeads,
            'recentActivity' => $recentActivity,
            'attentionGroups' => LeadJourney::needsAttention($activeLeads),
        ];
    }

    private function teacherDashboard($authUser)
    {
        $courses = QuranLiveCourse::where('teacher_id', $authUser->id)->get();
        $groupIds = QuranClassGroup::where('teacher_id', $authUser->id)->pluck('id');

        $stats = [
            'total_courses' => $courses->count(),
            'total_students' => QuranGroupStudent::whereIn('quran_class_group_id', $groupIds)
                ->where('status', 'active')
                ->count(),
            'todays_links_posted' => $courses->filter(fn ($course) => $course->todaysLink())->count(),
        ];

        return view('dashboard.teacher', [
            'user' => $authUser,
            'courses' => $courses,
            'stats' => $stats,
        ]);
    }

    private function counselorDashboard($authUser)
    {
        $stats = [
            'pending_requests' => \App\Models\CounselingBooking::where('counselor_id', $authUser->id)->where('status', 'requested')->count(),
            'upcoming' => \App\Models\CounselingBooking::where('counselor_id', $authUser->id)->whereIn('status', ['requested', 'confirmed'])->count(),
            'completed_total' => \App\Models\CounselingBooking::where('counselor_id', $authUser->id)->where('status', 'completed')->count(),
            'avg_rating' => round((float) \App\Models\CounselingBooking::where('counselor_id', $authUser->id)->whereNotNull('member_rating')->avg('member_rating'), 1),
        ];

        $nextBookings = \App\Models\CounselingBooking::where('counselor_id', $authUser->id)
            ->whereIn('status', ['requested', 'confirmed'])
            ->with(['member', 'supportQuery'])
            ->orderBy('scheduled_at')
            ->take(5)
            ->get();

        return view('dashboard.counselor', ['user' => $authUser, 'stats' => $stats, 'nextBookings' => $nextBookings]);
    }

    private function memberDashboard($authUser)
    {
        $user = $authUser->load([
            'nikahProfile',
            'enrollments.course',
            'certificates.course',
        ]);

        $this->updateVisitStreak($user);

        // Course progress, split by track — the dashboard shows separate
        // Quran and Skills cards, each with its own enrollment count, so a
        // Skills enrollment must never inflate the Quran card's badge (and
        // vice versa).
        $allEnrollments = $user->enrollments->map(function ($enrollment) use ($user) {
            return [
                'course' => $enrollment->course,
                'progress' => $enrollment->course->progressFor($user),
            ];
        });
        $enrollments = $allEnrollments->filter(fn ($e) => $e['course']->track === 'quran')->values();
        $skillsEnrollments = $allEnrollments->filter(fn ($e) => $e['course']->track === 'skills')->values();

        // Nikah module status
        $nikahProfile = $user->nikahProfile;

        // Quran Live subscriptions
        $liveSubscriptions = \App\Models\QuranSubscription::where('user_id', $user->id)
            ->where('month', now()->format('Y-m'))
            ->where('payment_status', 'confirmed')
            ->with('course')
            ->get();

        // Recent notifications
        $notifications = $user->notifications()->latest()->take(5)->get();
        $unreadCount = $user->unreadNotifications()->count();

        // Certificates earned
        $certificates = $user->certificates->take(3);

        \App\Services\MemberJourney::recordAttendance($user, 'web'); // «حاضری»
        $journey = \App\Services\MemberJourney::cachedFor($user);

        return view('dashboard', compact(
            'journey',
            'user',
            'enrollments',
            'skillsEnrollments',
            'nikahProfile',
            'liveSubscriptions',
            'notifications',
            'unreadCount',
            'certificates'
        ));
    }

    // Called once per dashboard visit (not on every request) — a simple
    // "did you open the dashboard today" streak, not tied to any specific
    // module. $user is the same instance Auth::user() returns for this
    // request, so updating it here is enough for the Blade view's
    // Auth::user()->current_streak to reflect the new value immediately.
    private function updateVisitStreak($user): void
    {
        $today = now()->toDateString();

        if ($user->last_active_date?->toDateString() === $today) {
            return;
        }

        $streak = $user->last_active_date?->toDateString() === now()->subDay()->toDateString()
            ? $user->current_streak + 1
            : 1;

        $user->update([
            'current_streak' => $streak,
            'longest_streak' => max($streak, $user->longest_streak),
            'last_active_date' => $today,
        ]);
    }
}
