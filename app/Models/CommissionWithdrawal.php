<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Owner, 1 Jan 2027: a counselor's request to be paid their approved
// commission (App\Support\CommissionWithdrawals).
class CommissionWithdrawal extends Model
{
    protected $fillable = [
        'matchmaker_id', 'amount', 'entry_ids', 'status',
        'payout_method', 'payout_account_title', 'payout_account_number', 'payout_bank_name',
        'note', 'payment_reference', 'reject_reason', 'handled_by', 'handled_at',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'entry_ids' => 'array', 'handled_at' => 'datetime'];
    }

    public function matchmaker()
    {
        return $this->belongsTo(User::class, 'matchmaker_id');
    }

    public function handledBy()
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
