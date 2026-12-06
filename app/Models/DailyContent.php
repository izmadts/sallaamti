<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailyContent extends Model
{
    protected $fillable = ['type', 'arabic_text', 'translation', 'translation_en', 'reference', 'reference_en', 'is_active'];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    // Deterministic pick — same content for every visitor on a given day, no
    // "shown today" tracking table needed, zero write cost per view.
    // One a day, the same for everyone: a verse one day and a hadith the
    // next (owner, 7 Dec 2026), each list going round in order.
    public static function forToday(): ?self
    {
        $pool = static::where('is_active', true)->orderBy('id')->get();
        if ($pool->isEmpty()) {
            return null;
        }
        $day = (int) now()->dayOfYear + 366 * ((int) now()->year - 2026);
        $ayat = $pool->where('type', 'ayah')->values();
        $hadith = $pool->where('type', 'hadith')->values();
        if ($ayat->isEmpty() || $hadith->isEmpty()) {
            return $pool[$day % $pool->count()];
        }
        $list = $day % 2 === 0 ? $ayat : $hadith;

        return $list[intdiv($day, 2) % $list->count()];
    }
}
