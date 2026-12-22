<?php

namespace App\Notifications;

use App\Models\NikahProfile;
use App\Notifications\Channels\FcmChannel;
use App\Support\SocialPush;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * "A newly verified profile that suits you has joined" (owner, 22 Dec 2026).
 * See App\Services\Matchmaking\NewProfileMatchNotifier for who gets it.
 *
 * Not queued itself: it is sent from a queued job, and the daily limit
 * counts the saved rows, so each row must exist before the next check.
 *
 * Privacy: no name and no photo, only the profile number, age and city.
 * What it asks depends on the recipient: a verified member can open the
 * profile; a member who has not paid is asked to finish verification; a
 * member waiting for review is told they can see it once verified.
 */
class NikahNewMatchingProfile extends Notification
{
    use Queueable;

    private int $profileId;
    private string $summary;
    private string $state; // can_view | needs_payment | awaiting_review

    public function __construct(NikahProfile $new, NikahProfile $recipient)
    {
        $this->profileId = $new->id;
        $this->summary = '#' . $new->id . ' · ' . $new->age . ' · ' . trim((string) $new->city);
        $this->state = $recipient->canInteract()
            ? 'can_view'
            : ($recipient->payment_status === 'confirmed' ? 'awaiting_review' : 'needs_payment');
    }

    public function via($notifiable): array
    {
        // No push from 11 pm until Fajr; the row still shows in the bell list.
        return SocialPush::quiet() ? ['database'] : ['database', FcmChannel::class];
    }

    private function texts($notifiable): array
    {
        $ur = SocialPush::lang($notifiable) === 'ur';
        $title = $ur ? '💍 نئی تصدیق شدہ پروفائل' : '💍 A new verified profile';
        $who = $ur
            ? "پروفائل {$this->summary} آپ کی ترجیحات سے ملتی ہے۔"
            : "Profile {$this->summary} suits your preferences.";
        $next = match ($this->state) {
            'can_view' => $ur ? 'ابھی دیکھیں۔' : 'Have a look now.',
            'awaiting_review' => $ur ? 'آپ کی پروفائل کی تصدیق ہوتے ہی آپ اسے دیکھ سکیں گے۔' : 'You can see it as soon as your own profile is verified.',
            default => $ur ? 'دیکھنے کے لیے اپنی پروفائل کی تصدیق مکمل کریں۔' : 'Complete your profile verification to see it.',
        };

        return [$title, $who . ' ' . $next];
    }

    private function url(): string
    {
        return match ($this->state) {
            'can_view' => route('nikah.profile.view', $this->profileId),
            'awaiting_review' => route('nikah.show'),
            default => route('nikah.payment'),
        };
    }

    public function toFcm($notifiable): array
    {
        [$title, $body] = $this->texts($notifiable);

        return [
            'app' => 'sallaamti_app',
            'title' => $title,
            'body' => $body,
            'data' => [
                'type' => 'nikah_new_match',
                'profile_id' => (string) $this->profileId,
                'state' => $this->state,
            ],
        ];
    }

    public function toArray($notifiable): array
    {
        [$title, $body] = $this->texts($notifiable);

        return [
            'type' => 'nikah_new_match',
            'message' => $title . ': ' . $body,
            'profile_id' => $this->profileId,
            'state' => $this->state,
            'url' => $this->url(),
        ];
    }
}
