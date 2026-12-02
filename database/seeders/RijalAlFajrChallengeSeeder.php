<?php

namespace Database\Seeders;

use App\Models\Challenge;
use Illuminate\Database\Seeder;

// First challenge (owner "TC1 OK", 2 Dec 2026). Run once on deploy:
// php artisan db:seed --class=RijalAlFajrChallengeSeeder --force
// Safe to re-run: updates the text, never touches participants.
// 2 Dec 2026 (owner): five prayers for 40 days in a row, one tick each night after Isha (19:00-23:59 PKT),
// lucky draw Rs 10,000 among members whose best_streak reaches 40 (see Challenge::drawEligible()).
class RijalAlFajrChallengeSeeder extends Seeder
{
    public function run(): void
    {
        Challenge::updateOrCreate(['slug' => 'rijal-al-fajr'], [
            'title' => 'رجال الفجر: 40 دن، پانچوں نمازیں',
            'title_en' => 'Rijal al-Fajr: 40 days, all five prayers',
            'description' => 'جب ساری دنیا سو رہی ہوتی ہے تو فجر پکارتی ہے۔ 40 دن لگاتار پانچوں نمازیں ادا کریں (فجر مسجد میں، اپنے بچوں کے ساتھ) اور روز رات عشاء کے بعد یہاں ٹک لگائیں۔ روز مسجد سے اپنی تصویر یا ویڈیو سلامتی وال پر #RijalAlFajr کے ساتھ پوسٹ کریں۔ لکی ڈرا: 40 دن لگاتار مکمل کرنے والوں میں 10,000 روپے (شرائط: فیس بک، انسٹاگرام، یوٹیوب اور ٹک ٹاک پر سلامتی کو فالو کریں؛ ڈرا فروری 2027 کے پہلے ہفتے میں)۔ آپ کی گنتی صرف آپ دیکھتے ہیں؛ سب کو صرف مل کر کی تعداد دکھائی جاتی ہے۔',
            'why_text' => 'یقیناً فجر کے وقت قرآن کا پڑھا جانا مشہود ہے',
            'why_ref' => 'سورۃ بنی اسرائیل (۱۷)، آیت ۷۸، ترجمہ: بیان القرآن',
            'cover_path' => 'images/challenges/rijal-al-fajr.jpg',
            'category' => 'fajr',
            'starts_on' => '2026-12-02',
            'ends_on' => '2027-01-31',
            'target_days' => 40,
            'window_type' => 'custom',
            'window_start' => '19:00:00',
            'window_end' => '23:59:00',
            'checkin_label' => 'الحمدللہ، آج پانچوں نمازیں ادا کیں',
            // English app (30 Nov / 2 Dec 2026: English app showed Urdu).
            'description_en' => 'When the whole world is asleep, Fajr calls. Pray Fajr in the mosque with your children and tick here every day, until from Fajr to Isha it becomes the habit of our generations. Only you see your own count; everyone else sees only the total together.',
            'why_text_en' => 'Indeed, the recitation of the Quran at dawn is ever witnessed.',
            'why_ref_en' => 'Surah Al-Isra (17), verse 78, translation: Sahih International',
            'checkin_label_en' => 'Alhamdulillah, I prayed all five prayers today',
            'is_worship' => true,
            'sort_order' => 1,
            'is_published' => true,
            'published_at' => now(),
        ]);
    }
}
