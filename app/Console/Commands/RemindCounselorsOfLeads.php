<?php

namespace App\Console\Commands;

use App\Models\Lead;
use App\Models\LeadCloseRequest;
use App\Models\User;
use App\Notifications\CounselorLeadsReminder;
use App\Support\LeadGuard;
use Illuminate\Console\Command;

// Owner, 25 Dec 2026: "NC ko reminder bhi mily jald az jald apni lead final
// karny ka". Daily: each counselor with work waiting gets one reminder
// (calls due today or late, New leads not called, leads on their last
// follow-up, close requests the admin did not approve). Nothing waiting,
// no message.
class RemindCounselorsOfLeads extends Command
{
    protected $signature = 'leads:remind-counselors {--dry-run : Only list who would be reminded}';

    protected $description = 'Remind each Nikah Counselor of the leads waiting on them';

    public function handle(): int
    {
        $open = fn () => Lead::whereNotNull('assigned_to')->whereNotIn('status', Lead::NO_FOLLOW_UP_STATUSES);
        $byUser = fn ($query) => $query->selectRaw('assigned_to, COUNT(*) as n')->groupBy('assigned_to')->pluck('n', 'assigned_to');

        $due = $byUser($open()->whereDate('next_follow_up_at', '<=', now()));
        $new = $byUser($open()->where('status', 'new'));
        $lastChance = $byUser($open()->where('follow_up_count', '>=', LeadGuard::MAX_FOLLOW_UPS - 1)
            ->whereNotIn('status', LeadGuard::PROGRESS_STATUSES));
        $rejected = LeadCloseRequest::where('state', 'rejected')
            ->where('reviewed_at', '>=', now()->subDay())
            ->selectRaw('requested_by, COUNT(*) as n')->groupBy('requested_by')->pluck('n', 'requested_by');

        $ids = collect([$due, $new, $lastChance, $rejected])->flatMap(fn ($c) => $c->keys())->unique()->values();
        $users = User::whereIn('id', $ids)->where('is_active', true)->get();

        $sent = 0;
        foreach ($users as $user) {
            $counts = [
                'due' => (int) ($due[$user->id] ?? 0),
                'new' => (int) ($new[$user->id] ?? 0),
                'last_chance' => (int) ($lastChance[$user->id] ?? 0),
                'rejected' => (int) ($rejected[$user->id] ?? 0),
            ];
            if (array_sum($counts) === 0) {
                continue;
            }

            $this->line("{$user->name}: " . json_encode($counts));
            if ($this->option('dry-run')) {
                continue;
            }

            try {
                $user->notify(new CounselorLeadsReminder($counts));
                $sent++;
            } catch (\Throwable $e) {
                \Log::error('CounselorLeadsReminder failed for user ' . $user->id . ': ' . $e->getMessage());
            }
        }

        $this->info($this->option('dry-run') ? 'Dry run: nothing sent.' : "Reminded {$sent} counselor(s).");

        return self::SUCCESS;
    }
}
