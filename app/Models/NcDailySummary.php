<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// One row per Nikah Counselor per day (nc:daily-summary at 23:30). The
// computed attendance stays in `attendance`; an admin change goes in
// `attendance_override` with its reason, and finalAttendance() reads both.
class NcDailySummary extends Model
{
    public const ATTENDANCE = ['full', 'half', 'absent', 'leave'];

    protected $fillable = [
        'date', 'user_id', 'first_online_at', 'last_offline_at', 'active_minutes', 'on_call_minutes', 'break_minutes',
        'break_count', 'leads_assigned', 'leads_touched', 'calls', 'whatsapps', 'status_counts', 'verified_count',
        'follow_ups_set', 'follow_ups_overdue_end', 'report_submitted_at', 'attendance', 'late', 'score',
        'attendance_override', 'override_reason', 'override_by', 'override_at',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'user_id' => 'integer',
            'first_online_at' => 'datetime',
            'last_offline_at' => 'datetime',
            'report_submitted_at' => 'datetime',
            'override_at' => 'datetime',
            'status_counts' => 'array',
            'late' => 'boolean',
            'override_by' => 'integer',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function overrideBy()
    {
        return $this->belongsTo(User::class, 'override_by');
    }

    public function finalAttendance(): ?string
    {
        return $this->attendance_override ?: $this->attendance;
    }
}
