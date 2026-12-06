<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

// Money spent from a fund, with its receipt and a photo of the work
// (donation transparency). Never the names or faces of those helped.
class FundExpense extends Model
{
    protected $fillable = ['fund_id', 'amount', 'spent_on', 'title_ur', 'title_en', 'receipt_path', 'work_photo_path', 'created_by'];

    protected $casts = ['spent_on' => 'date', 'amount' => 'decimal:2'];

    public function fund()
    {
        return $this->belongsTo(DonationFund::class, 'fund_id');
    }

    public function allocations()
    {
        return $this->hasMany(DonationAllocation::class);
    }

    public function title(?string $lang = null): string
    {
        return ($lang ?? app()->getLocale()) === 'ur' || ! $this->title_en ? $this->title_ur : $this->title_en;
    }

    public function receiptUrl(): ?string
    {
        return $this->receipt_path ? Storage::disk('public')->url($this->receipt_path) : null;
    }

    public function workPhotoUrl(): ?string
    {
        return $this->work_photo_path ? Storage::disk('public')->url($this->work_photo_path) : null;
    }
}
