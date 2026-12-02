<?php

namespace Database\Seeders;

use App\Models\Challenge;
use Illuminate\Database\Seeder;

// First challenge (owner "TC1 OK", 2 Dec 2026). Run once on deploy:
// php artisan db:seed --class=RijalAlFajrChallengeSeeder --force
// Safe to re-run: updates the text, never touches participants.
class RijalAlFajrChallengeSeeder extends Seeder
{
    public function run(): void
    {
        Challenge::updateOrCreate(['slug' => 'rijal-al-fajr'], [
            'title' => 'رجال الفجر: 40 دن فجر باجماعت',
            'title_en' => 'Rijal al-Fajr: 40 days of Fajr in congregation',
            'description' => 'جب ساری دنیا سو رہی ہوتی ہے تو فجر پکارتی ہے۔ اپنے بچوں کے ساتھ فجر کی نماز مسجد میں ادا کریں، اور روز یہاں ٹک لگائیں، یہاں تک کہ فجر سے عشاء تک یہ ہماری نسلوں کی عادت بن جائے۔ آپ کی گنتی صرف آپ دیکھتے ہیں؛ سب کو صرف مل کر کی تعداد دکھائی جاتی ہے۔',
            'why_text' => 'یقیناً فجر کے وقت قرآن کا پڑھا جانا مشہود ہے',
            'why_ref' => 'سورۃ بنی اسرائیل (۱۷)، آیت ۷۸، ترجمہ: بیان القرآن',
            'cover_path' => 'images/challenges/rijal-al-fajr.jpg',
            'category' => 'fajr',
            'starts_on' => '2026-12-02',
            'ends_on' => '2027-01-31',
            'target_days' => 40,
            'window_type' => 'fajr',
            'checkin_label' => 'الحمدللہ، آج فجر باجماعت ادا کی',
            'is_worship' => true,
            'sort_order' => 1,
            'is_published' => true,
            'published_at' => now(),
        ]);
    }
}
