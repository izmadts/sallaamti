<?php

namespace App\Support;

use App\Models\Donation;
use App\Models\Question;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Small anti-spam rules for the public/member forms (owner, 25 Dec 2026,
 * admin audit section 11: donations, Q&A and family counseling were filling
 * the admin queues with junk). Each rule is cheap and explains itself to a
 * real member.
 */
class SpamGuard
{
    public const DONATIONS_PER_DAY = 3;
    public const QUESTIONS_PER_DAY = 3;
    public const QUESTION_MIN_LENGTH = 15;

    /**
     * True when this donor already sent DONATIONS_PER_DAY donations in the last
     * 24 hours (by account, email or phone). Guests with no email/phone are
     * limited by IP instead, more loosely (mobile networks share IPs).
     */
    public static function tooManyDonations(Request $request): bool
    {
        $userId = $request->user()?->id;
        $email = trim((string) $request->input('donor_email'));
        $phone = preg_replace('/\D+/', '', (string) $request->input('donor_phone'));

        if (!$userId && $email === '' && strlen($phone) < 10) {
            $key = 'donations-day:' . $request->ip();
            if (RateLimiter::tooManyAttempts($key, 10)) {
                return true;
            }
            RateLimiter::hit($key, 86400);

            return false;
        }

        return Donation::query()
            ->where('created_at', '>=', now()->subDay())
            ->where(function ($q) use ($userId, $email, $phone) {
                if ($userId) {
                    $q->orWhere('user_id', $userId);
                }
                if ($email !== '') {
                    $q->orWhere('email', $email);
                }
                if (strlen($phone) >= 10) {
                    $q->orWhere('phone', 'like', '%' . substr($phone, -10));
                }
            })
            ->count() >= self::DONATIONS_PER_DAY;
    }

    /** Throws a validation error the app/website shows under the field. */
    public static function checkQuestion(int $userId, string $text): void
    {
        $clean = trim(preg_replace('/\s+/u', ' ', $text));

        if (mb_strlen($clean) < self::QUESTION_MIN_LENGTH) {
            throw ValidationException::withMessages(['question' => __('db.Please write your full question (at least :n letters).', ['n' => self::QUESTION_MIN_LENGTH])]);
        }

        if (preg_match('~(https?://|www\.|\.com\b|t\.me/|wa\.me/)~iu', $clean)) {
            throw ValidationException::withMessages(['question' => __('db.Links are not allowed in a question.')]);
        }

        $recent = Question::where('user_id', $userId)->where('created_at', '>=', now()->subDay());

        if ((clone $recent)->count() >= self::QUESTIONS_PER_DAY) {
            throw ValidationException::withMessages(['question' => __('db.You can ask :n questions a day. Please wait for the answers first.', ['n' => self::QUESTIONS_PER_DAY])]);
        }

        if ((clone $recent)->where('question', $text)->exists()) {
            throw ValidationException::withMessages(['question' => __('db.You have already asked this question. We will answer it soon.')]);
        }
    }

    /** A member may have one open (requested/confirmed) counseling booking at a time. */
    public static function hasOpenCounselingBooking(int $userId): bool
    {
        return \App\Models\CounselingBooking::where('member_id', $userId)
            ->whereIn('status', ['requested', 'confirmed'])
            ->exists();
    }

    public const OPEN_BOOKING_MESSAGE = 'You already have an open counseling request. Our counselor will contact you; you can book again after it is done or cancelled.';
}
