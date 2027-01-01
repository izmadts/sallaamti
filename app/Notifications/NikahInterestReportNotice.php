<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

// Owner, 1 Jan 2027: members reported the sender's interests as not meeting
// their requirements: a warning at 3 reports in 30 days, a 7-day pause at 5.
class NikahInterestReportNotice extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $kind, public ?string $until = null) {}

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toArray($notifiable): array
    {
        return [
            'type' => 'interest_report_' . $this->kind,
            'message' => $this->kind === 'paused'
                ? "آپ کے بھیجے گئے رشتوں کی کئی رپورٹس آئیں کہ آپ ان کی شرائط پوری نہیں کرتے، اس لیے {$this->until} تک آپ رشتہ نہیں بھیج سکتے۔ رشتہ صرف انہی کو بھیجیں جن کی شرائط آپ پوری کرتے ہوں۔"
                : 'کچھ ممبرز نے رپورٹ کیا کہ آپ نے انہیں رشتہ بھیجا جبکہ آپ ان کی شرائط (عمر، ازدواجی حیثیت، تعلیم) پوری نہیں کرتے۔ مزید رپورٹس پر رشتہ بھیجنا کچھ دن کے لیے بند ہو جائے گا۔',
            'url' => route('nikah.interests'),
        ];
    }
}
