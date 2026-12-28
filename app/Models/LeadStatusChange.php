<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// One row per lead status change, with the counselor who held the lead then
// (owner, 29 Dec 2026: the NC dashboard's per-period counts).
class LeadStatusChange extends Model
{
    public $timestamps = false;

    protected $fillable = ['lead_id', 'from_status', 'to_status', 'assigned_to', 'changed_by', 'changed_at', 'backfilled'];

    protected function casts(): array
    {
        return [
            'lead_id' => 'integer',
            'assigned_to' => 'integer',
            'changed_by' => 'integer',
            'changed_at' => 'datetime',
            'backfilled' => 'boolean',
        ];
    }
}
