<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// A member asking to move from the counselor the office gave them to another
// one (or to self-service), waiting for the admin (App\Support\CounselorSwitch).
// Owner, 25 Dec 2026.
class CounselorChangeRequest extends Model
{
    protected $fillable = [
        'lead_id', 'member_id', 'from_counselor_id', 'to_counselor_id',
        'state', 'reviewed_by', 'reviewed_at', 'review_note',
    ];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        // The admin sidebar counts pending requests.
        static::saved(fn () => \App\Support\AdminBadges::flush());
        static::deleted(fn () => \App\Support\AdminBadges::flush());
    }

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }

    public function member()
    {
        return $this->belongsTo(User::class, 'member_id');
    }

    public function fromCounselor()
    {
        return $this->belongsTo(User::class, 'from_counselor_id');
    }

    public function toCounselor()
    {
        return $this->belongsTo(User::class, 'to_counselor_id');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function scopePending($query)
    {
        return $query->where('state', 'pending');
    }

    public function apiPayload(): array
    {
        return [
            'id' => $this->id,
            'state' => $this->state,
            'to_counselor' => $this->toCounselor ? ['id' => $this->toCounselor->id, 'name' => $this->toCounselor->name] : null,
            'review_note' => $this->review_note,
            'created_at' => $this->created_at?->toIso8601String(),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
        ];
    }
}
