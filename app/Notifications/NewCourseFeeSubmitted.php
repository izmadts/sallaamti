<?php

namespace App\Notifications;

use App\Models\CourseFeePayment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

// Certificate fee proof for a Digital Skills course (25 Dec 2026). Takes the id
// and looks it up fresh, like NewNikahPaymentSubmitted, so a deleted row just
// skips instead of failing the queued job.
class NewCourseFeeSubmitted extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $paymentId) {}

    public function via($notifiable): array
    {
        return $this->payment() ? ['database', 'mail'] : [];
    }

    public function toMail($notifiable): MailMessage
    {
        $p = $this->payment();

        return (new MailMessage)
            ->subject('New Certificate Fee Proof Submitted — Sallaamti')
            ->greeting('Assalamu Alaikum!')
            ->line('A certificate fee proof was submitted and needs confirmation.')
            ->line('**Member:** '.$p->user->name)
            ->line('**Course:** '.$p->course->title)
            ->line('**Amount:** Rs. '.number_format($p->amount))
            ->line('**Method:** '.ucfirst(str_replace('_', ' ', $p->payment_method)))
            ->action('Review Payment', route('admin.course-fees.index'));
    }

    public function toArray($notifiable): array
    {
        $p = $this->payment();

        return [
            'message' => '🎓 Certificate fee proof from '.$p->user->name.' ('.$p->course->title.') — needs confirmation.',
            'url' => route('admin.course-fees.index'),
        ];
    }

    private function payment(): ?CourseFeePayment
    {
        return CourseFeePayment::with('user', 'course')->find($this->paymentId);
    }
}
