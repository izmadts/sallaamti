<?php

namespace App\Support;

use App\Models\ChallengeParticipant;
use App\Models\CounselingBooking;
use App\Models\Lead;
use App\Models\QuranAdmission;
use App\Models\User;
use Illuminate\Support\Facades\Log;

// Owner (5 Dec 2026): Quran admissions, family counseling bookings and
// challenge joins become leads automatically, so the lead manager can follow
// them up like Nikah leads. One open lead per person per purpose: a repeat
// (second course, second booking) adds a dated line to that lead's notes.
// Never blocks the admission/booking/join itself.
class ModuleLeads
{
    public static function register(): void
    {
        QuranAdmission::created(fn (QuranAdmission $a) => self::safely(fn () => self::fromQuranAdmission($a)));
        CounselingBooking::created(fn (CounselingBooking $b) => self::safely(fn () => self::fromCounselingBooking($b)));
        ChallengeParticipant::created(fn (ChallengeParticipant $p) => self::safely(fn () => self::fromChallengeJoin($p)));
    }

    public static function fromQuranAdmission(QuranAdmission $a): ?Lead
    {
        $user = $a->user;
        $course = $a->course?->title;
        $note = 'Quran admission' . ($course ? ": {$course}" : '')
            . ($a->student_name ? ", student {$a->student_name}" . ($a->student_age ? " ({$a->student_age})" : '') : '') . '.';

        return self::capture('quran', $a->created_at, $user, [
            'name' => $a->guardian_name ?: ($user?->name ?? $a->student_name),
            'phone' => $a->whatsapp_number ?: $user?->phone,
            'city' => $a->city_state ?: $user?->city,
        ], $note);
    }

    public static function fromCounselingBooking(CounselingBooking $b): ?Lead
    {
        // No details of the problem itself: those stay with the counselor.
        $when = $b->scheduled_at ? $b->scheduled_at->format('d M Y, g:i a') : null;

        return self::capture('family_counseling', $b->created_at, $b->member, [], 'Booked a family counseling session' . ($when ? " for {$when}" : '') . '.');
    }

    public static function fromChallengeJoin(ChallengeParticipant $p): ?Lead
    {
        $challenge = $p->challenge;
        $interest = $challenge?->slug === 'rijal-al-fajr' ? 'rijal_al_fajr' : 'other';

        return self::capture($interest, $p->joined_at ?? $p->created_at, $p->user, [], 'Joined the challenge: ' . ($challenge?->title_en ?: $challenge?->title ?: 'challenge') . '.');
    }

    private static function capture(string $interest, $at, ?User $user, array $data, string $note): ?Lead
    {
        $data = array_filter($data + [
            'name' => $user?->name,
            'phone' => $user?->phone,
            'email' => $user?->email,
            'gender' => $user?->gender,
            'city' => $user?->city ?? null,
        ], fn ($v) => filled($v));

        if (empty($data['phone']) && empty($data['email'])) {
            return null; // nobody to follow up with
        }

        $line = ($at ?? now())->format('d M Y') . ': ' . $note;
        $existing = self::findExisting($interest, $data['phone'] ?? null, $data['email'] ?? null);
        if ($existing) {
            if ($existing->notes && str_contains($existing->notes, $line)) {
                return $existing; // already recorded (a re-run of the backfill)
            }
            $existing->forceFill(['notes' => trim(($existing->notes ? $existing->notes . "\n" : '') . $line)])->saveQuietly();

            return $existing;
        }

        return Lead::create($data + [
            'name' => 'Unknown',
            'interest' => $interest,
            'source' => 'other',
            'status' => 'new',
            'notes' => $line,
            'created_by' => $user?->id,
        ]);
    }

    private static function findExisting(string $interest, ?string $phone, ?string $email): ?Lead
    {
        $key = Lead::phoneKey($phone);

        return Lead::where('interest', $interest)
            ->whereNotIn('status', Lead::INACTIVE_STATUSES)
            ->where(function ($q) use ($key, $email) {
                if ($key) {
                    $q->orWhere('phone', 'like', '%' . $key);
                }
                if ($email) {
                    $q->orWhere('email', $email);
                }
            })
            ->latest('id')
            ->first();
    }

    private static function safely(callable $fn): void
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            Log::warning('Module lead not created: ' . $e->getMessage());
        }
    }
}
