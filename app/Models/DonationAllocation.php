<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// How much of one donation paid for one expense ("first in, first used").
class DonationAllocation extends Model
{
    protected $fillable = ['donation_id', 'fund_expense_id', 'amount', 'notified_at'];

    protected $casts = ['amount' => 'decimal:2', 'notified_at' => 'datetime'];

    public function donation()
    {
        return $this->belongsTo(Donation::class);
    }

    public function expense()
    {
        return $this->belongsTo(FundExpense::class, 'fund_expense_id');
    }
}
