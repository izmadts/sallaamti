<?php

namespace App\Notifications;

use App\Models\CounselorChangeRequest;
use App\Notifications\Channels\FcmChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

// Tells the member the admin's answer on their counselor change (25 Dec 2026).
class CounselorChangeDecided extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $requestId) {}

    private function request(): ?CounselorChangeRequest
    {
        return CounselorChangeRequest::with(['toCounselor', 'fromCounselor'])->find($this->requestId);
    }

    public function via($notifiable): array
    {
        return $this->request() ? ['database', FcmChannel::class] : [];
    }

    private function text(): array
    {
        $r = $this->request();
        if ($r->state === 'approved') {
            return ['Counselor changed', $r->toCounselor
                ? "Your Nikah Counselor is now {$r->toCounselor->name}."
                : 'You are back to self-service.'];
        }

        return ['Counselor change not approved', 'Your counselor stays '.($r->fromCounselor?->name ?? 'the same').'.'.($r->review_note ? ' '.$r->review_note : '')];
    }

    public function toArray($notifiable): array
    {
        [, $line] = $this->text();

        return ['type' => 'counselor_change_decided', 'message' => $line, 'url' => route('nikah.show')];
    }

    public function toFcm($notifiable): array
    {
        [$title, $line] = $this->text();

        return [
            'title' => $title,
            'body' => $line,
            'data' => ['type' => 'counselor_change_decided'],
            'app' => 'sallaamti_app',
        ];
    }
}
