<?php

namespace App\Notifications;

use App\Models\CommissionWithdrawal;
use App\Notifications\Channels\FcmChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

// Owner, 1 Jan 2027: the counselor hears when their withdrawal is paid or rejected.
class CommissionWithdrawalUpdate extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public CommissionWithdrawal $withdrawal) {}

    public function via($notifiable): array
    {
        return ['database', FcmChannel::class];
    }

    private function message(): string
    {
        $amount = number_format((float) $this->withdrawal->amount);

        return $this->withdrawal->status === 'paid'
            ? __('db.Rs :amount has been sent to you. Reference: :ref', ['amount' => $amount, 'ref' => $this->withdrawal->payment_reference])
            : __('db.Your withdrawal request was not approved: :reason', ['reason' => $this->withdrawal->reject_reason]);
    }

    public function toFcm($notifiable): array
    {
        return [
            'app' => 'nikah_counselor',
            'title' => $this->withdrawal->status === 'paid' ? '💸 Withdrawal paid' : 'Withdrawal request',
            'body' => $this->message(),
            'data' => ['type' => 'commission_withdrawal', 'withdrawal_id' => (string) $this->withdrawal->id],
        ];
    }

    public function toArray($notifiable): array
    {
        return [
            'message' => ($this->withdrawal->status === 'paid' ? '💸 ' : '⚠️ ').$this->message(),
            'url' => route('matchmaker.commissions.index'),
        ];
    }
}
