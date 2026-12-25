<?php

namespace App\Notifications;

use App\Models\CourseFeePayment;
use App\Notifications\Channels\FcmChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

// Tells the student the certificate fee was confirmed (final test is open) or
// not accepted (with the reason), 25 Dec 2026.
class CourseFeeDecided extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $paymentId, public bool $approved) {}

    public function via($notifiable): array
    {
        return $this->payment() ? ['database', 'mail', FcmChannel::class] : [];
    }

    private function payment(): ?CourseFeePayment
    {
        return CourseFeePayment::with('course')->find($this->paymentId);
    }

    private function text(): array
    {
        $p = $this->payment();
        $title = $p->course->title;

        return $this->approved
            ? ['🎓 Certificate fee confirmed', "Your certificate fee for {$title} is confirmed. Your final test is open now."]
            : ['Certificate fee update', "Your payment proof for {$title} wasn't accepted.".($p->rejection_reason ? ' '.$p->rejection_reason : '')];
    }

    public function toMail($notifiable): MailMessage
    {
        [$subject, $line] = $this->text();

        return (new MailMessage)->subject($subject.' — Sallaamti')
            ->greeting('Assalamu Alaikum '.$notifiable->name.'!')
            ->line($line)
            ->action('Open the course', route('courses.show', $this->payment()->course));
    }

    public function toArray($notifiable): array
    {
        [, $line] = $this->text();

        return [
            'type' => $this->approved ? 'course_fee_confirmed' : 'course_fee_rejected',
            'message' => $line,
            'url' => route('courses.show', $this->payment()->course),
        ];
    }

    public function toFcm($notifiable): array
    {
        [$title, $line] = $this->text();

        return [
            'title' => $title,
            'body' => $line,
            'data' => ['type' => $this->approved ? 'course_fee_confirmed' : 'course_fee_rejected', 'course_id' => (string) $this->payment()->course_id],
            'app' => 'sallaamti_app',
        ];
    }
}
