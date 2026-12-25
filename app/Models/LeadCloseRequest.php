<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// A counselor's request to close a lead, waiting for the admin
// (App\Support\LeadGuard). Owner, 25 Dec 2026.
class LeadCloseRequest extends Model
{
    protected $fillable = [
        'lead_id', 'requested_by', 'from_status', 'to_status', 'reason',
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
    }

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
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
            'to_status' => $this->to_status,
            'to_status_label' => Lead::statusLabel($this->to_status, true),
            'reason' => $this->reason,
            'review_note' => $this->review_note,
            'created_at' => $this->created_at?->toIso8601String(),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
        ];
    }
}
