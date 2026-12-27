<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// A counselor asks for a closed lead that another counselor held (the client
// got back in touch with them). The admin approves or rejects it
// (App\Support\LeadReopen). Owner, 27 Dec 2026.
class LeadReopenRequest extends Model
{
    protected $fillable = [
        'lead_id', 'requested_by', 'note', 'state', 'reviewed_by', 'reviewed_at', 'review_note',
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
}
