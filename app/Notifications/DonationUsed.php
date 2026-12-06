<?php

namespace App\Notifications;

use App\Models\Donation;
use App\Models\FundExpense;
use App\Notifications\Messages\WebPushMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

// "Your donation was used for ..." (donation transparency). Only the donor
// gets it, about their own donation.
class DonationUsed extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Donation $donation, public FundExpense $expense, public float $amount) {}

    public function via($notifiable): array
    {
        return \App\Support\SocialPush::channels(); // no push 11 pm to Fajr
    }

    private function text($notifiable): array
    {
        $rs = number_format($this->amount);
        if (\App\Support\SocialPush::lang($notifiable) === 'en') {
            return ['JazakAllah Khair', "Rs {$rs} of your donation was used for: {$this->expense->title('en')}."];
        }

        return ['جزاک اللہ خیراً', "آپ کے عطیے میں سے {$rs} روپے اس پر خرچ ہوئے: {$this->expense->title('ur')}۔"];
    }

    public function toWebPush($notifiable): WebPushMessage
    {
        [$t, $b] = $this->text($notifiable);

        return (new WebPushMessage)->title($t)->body($b)->url(route('donate.my'));
    }

    public function toFcm($notifiable): array
    {
        [$t, $b] = $this->text($notifiable);

        return ['title' => $t, 'body' => $b, 'data' => ['type' => 'donation_used'], 'app' => 'sallaamti_app'];
    }

    public function toArray($notifiable): array
    {
        return ['type' => 'donation_used', 'message' => $this->text($notifiable)[1], 'donation_id' => $this->donation->id, 'url' => route('donate.my')];
    }
}
