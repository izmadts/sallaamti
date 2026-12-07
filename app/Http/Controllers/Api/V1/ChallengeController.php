<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Challenge;
use App\Models\ChallengeParticipant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// Member-app Trends & Challenges (owner, 2 Dec 2026). Lists and details are
// public (a logged-out visitor still sees what's on); join/check-in need the
// member's token. Only community totals are returned for a challenge, never
// another member's data, because worship counts stay private (plan section 2).
class ChallengeController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = auth('sanctum')->user();
        $items = Challenge::live()->orderBy('sort_order')->orderByDesc('starts_on')->get();

        return response()->json([
            'items' => $items->map(fn ($c) => $this->payload($c, $user))->values(),
        ]);
    }

    public function show(Challenge $challenge): JsonResponse
    {
        abort_unless($challenge->is_published, 404);

        return response()->json(['item' => $this->payload($challenge, auth('sanctum')->user(), detailed: true)]);
    }

    public function join(Request $request, Challenge $challenge): JsonResponse
    {
        abort_unless($challenge->is_published, 404);
        if ($challenge->hasEnded()) {
            return response()->json(['message' => self::msg('ended')], 422);
        }

        ChallengeParticipant::firstOrCreate(
            ['challenge_id' => $challenge->id, 'user_id' => $request->user()->id],
            ['joined_at' => now(), 'source' => 'app'],
        );
        $challenge->forgetCounters();

        return response()->json(['message' => self::msg('joined'), 'item' => $this->payload($challenge->fresh(), $request->user(), detailed: true)]);
    }

    public function checkin(Request $request, Challenge $challenge): JsonResponse
    {
        abort_unless($challenge->is_published, 404);
        $participant = $challenge->participantFor($request->user());
        if (! $participant) {
            return response()->json(['message' => self::msg('join_first')], 422);
        }

        [$ok, $reason] = $participant->checkIn(source: 'app');
        $message = self::reasonMessage($reason, $challenge);

        return response()->json(['ok' => $ok, 'reason' => $reason, 'message' => $message, 'item' => $this->payload($challenge->fresh(), $request->user(), detailed: true)], $ok ? 200 : 422);
    }

    // App messages in the app's language (X-Locale); the website stays Urdu.
    private static function msg(string $key): string
    {
        $en = [
            'ended' => 'This challenge has ended.',
            'joined' => 'You have joined. May Allah accept it.',
            'join_first' => 'Join the challenge first.',
        ];
        $ur = [
            'ended' => 'یہ چیلنج ختم ہو چکا ہے۔',
            'joined' => 'آپ شامل ہو گئے۔ اللہ قبول فرمائے۔',
            'join_first' => 'پہلے چیلنج میں شامل ہوں۔',
        ];

        return Challenge::isEnglish() ? $en[$key] : $ur[$key];
    }

    public static function reasonMessage(string $reason, Challenge $challenge): string
    {
        if (Challenge::isEnglish()) {
            return match ($reason) {
                'ok' => 'MashaAllah! Today is ticked.',
                'already' => 'Today is already ticked. See you tomorrow.',
                'window_closed' => 'This time has passed. Tick time: ' . ($challenge->windowLabelUr() ?? ''),
                'not_started' => 'This challenge has not started yet.',
                'ended' => 'This challenge has ended.',
                default => 'Something went wrong, please try again.',
            };
        }

        return match ($reason) {
            'ok' => 'ماشاءاللہ! آج کا ٹک لگ گیا۔',
            'already' => 'آج کا ٹک پہلے ہی لگ چکا ہے۔ کل پھر۔',
            'window_closed' => 'یہ وقت گزر گیا۔ ٹک کا وقت: ' . ($challenge->windowLabelUr() ?? ''),
            'not_started' => 'یہ چیلنج ابھی شروع نہیں ہوا۔',
            'ended' => 'یہ چیلنج ختم ہو چکا ہے۔',
            default => 'کچھ غلط ہو گیا، دوبارہ کوشش کریں۔',
        };
    }

    private function payload(Challenge $c, $user, bool $detailed = false): array
    {
        $p = $c->participantFor($user);
        $now = Challenge::now();
        $w = $c->window();

        $data = [
            'id' => $c->id,
            'slug' => $c->slug,
            'title' => (Challenge::isEnglish() && $c->title_en) ? $c->title_en : $c->title,
            'title_en' => $c->title_en,
            'category' => $c->category,
            'cover_url' => $c->coverUrl(),
            'starts_on' => $c->starts_on?->toDateString(),
            'ends_on' => $c->ends_on?->toDateString(),
            'target_days' => $c->target_days,
            'is_worship' => $c->is_worship,
            'checkin_label' => $c->checkinLabel(),
            'window' => [
                'type' => $c->window_type,
                'start' => $w[0] ?? null,
                'end' => $w[1] ?? null,
                'label_ur' => $c->windowLabelUr(),
                'open_now' => $c->isWindowOpen($now),
            ],
            'counters' => $c->counters(),
            'share_url' => $c->shareUrl(),
            'me' => [
                'joined' => (bool) $p,
                'days_done' => $p?->days_done ?? 0,
                'current_streak' => $p?->liveStreak($now) ?? 0,
                'best_streak' => $p?->best_streak ?? 0,
                'checked_in_today' => $p ? $p->checkedInOn($now->copy()->startOfDay()) : false,
                'completed' => (bool) $p?->completed_at,
            ],
        ];

        if ($detailed) {
            // Every day by its real date (done / missed / today).
            $data['me']['calendar'] = $p ? $p->calendar($now) : [];
            $data['description'] = $c->localized('description');
            $data['why_text'] = $c->localized('why_text');
            $data['why_ref'] = $c->localized('why_ref');
            // Both languages, shown together (owner, 5 Dec 2026).
            $data['rules_ur'] = $c->rulesList('ur');
            $data['rules_en'] = $c->rulesList('en');
            $data['whatsapp_group_url'] = $c->whatsappGroupUrl();
            $data['social'] = (object) Challenge::socialLinks();
            $data['share_text'] = Challenge::isEnglish() && $c->title_en
                ? 'I have joined "' . $c->title_en . '", join me: ' . $c->shareUrl()
                : 'میں «' . $c->title . '» میں شامل ہوں، آپ بھی آئیں: ' . $c->shareUrl();
        }

        return $data;
    }
}
