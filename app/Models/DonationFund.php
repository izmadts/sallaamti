<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// A standing fund donors choose when they give (donation transparency).
class DonationFund extends Model
{
    protected $fillable = ['slug', 'name_ur', 'name_en', 'description_ur', 'description_en', 'is_active', 'sort_order'];

    protected $casts = ['is_active' => 'boolean'];

    public function donations()
    {
        return $this->hasMany(Donation::class, 'fund_id');
    }

    public function expenses()
    {
        return $this->hasMany(FundExpense::class, 'fund_id');
    }

    public function name(?string $lang = null): string
    {
        return ($lang ?? app()->getLocale()) === 'ur' ? $this->name_ur : $this->name_en;
    }

    public function description(?string $lang = null): ?string
    {
        return ($lang ?? app()->getLocale()) === 'ur' ? $this->description_ur : ($this->description_en ?: $this->description_ur);
    }

    /** Old free-text "purpose" values (older app builds) → a fund. */
    public static function fromPurpose(?string $purpose): ?self
    {
        $map = ['general' => 'aam', 'quran_education' => 'quran_students', 'nikah_fund' => 'nikah_madad', 'orphan_support' => 'aam'];
        $slug = $map[$purpose ?? ''] ?? $purpose;

        return self::where('slug', $slug)->where('is_active', true)->first()
            ?? self::where('slug', 'aam')->first();
    }
}
