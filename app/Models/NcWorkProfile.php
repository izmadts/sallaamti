<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// One row per Nikah Counselor: their kind of work (office / online), shift,
// target, and where they are right now (Online / Break / Offline).
// App\Support\NcWork reads it with the Settings defaults filled in.
class NcWorkProfile extends Model
{
    protected $fillable = [
        'user_id', 'nc_type', 'shift_start', 'shift_end', 'work_days', 'probation_started_at', 'nc_status',
        'daily_target', 'presence', 'presence_since', 'break_reason', 'last_interaction_at', 'on_call_since',
        'inactivity_reminded_at', 'consent_at', 'geofence_exempt_until',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'daily_target' => 'integer',
            'probation_started_at' => 'date',
            'presence_since' => 'datetime',
            'last_interaction_at' => 'datetime',
            'on_call_since' => 'datetime',
            'inactivity_reminded_at' => 'datetime',
            'consent_at' => 'datetime',
            'geofence_exempt_until' => 'datetime',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
