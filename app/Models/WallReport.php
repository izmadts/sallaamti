<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// A member's report of a Wall post or comment (owner, 29 Dec 2026, W1).
// See App\Support\WallModeration.
class WallReport extends Model
{
    protected $fillable = ['reporter_id', 'item_type', 'item_id', 'author_id', 'reason', 'note', 'status', 'handled_by', 'handled_at'];

    protected $casts = [
        'reporter_id' => 'integer',
        'item_id' => 'integer',
        'author_id' => 'integer',
        'handled_at' => 'datetime',
    ];

    public function reporter()
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function author()
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
