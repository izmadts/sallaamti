<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Owner (28 Nov 2026): Nikah Counselors no longer handle verification or the
// verification fee (customer service does), and the Consent step is gone
// (it's recorded automatically). Two training-quiz questions still taught
// the old rules — rewrite them in place so existing rows (and anyone's
// attempt history pointing at them) stay intact. TrainingQuizQuestionSeeder
// carries the same new text for fresh installs.
return new class extends Migration
{
    private const OLD_VERIFICATION = 'A client submits their verification fee payment. When does the "Trusted" badge appear on their profile?';
    private const OLD_CONSENT = 'What must exist before a Proposal Batch can be sent to a client?';

    public static function newQuestions(): array
    {
        return [
            self::OLD_VERIFICATION => [
                'question_en' => 'Who verifies a client and takes their verification fee?',
                'question_ur' => 'کلائنٹ کی تصدیق کون کرتا ہے اور تصدیقی فیس کون لیتا ہے؟',
                'options' => [
                    ['text_en' => 'The Nikah Counselor', 'text_ur' => 'نکاح کاؤنسلر'],
                    ['text_en' => 'Customer service (the verification representative)', 'text_ur' => 'کسٹمر سروس (تصدیق کا نمائندہ)'],
                    ['text_en' => 'The client\'s family', 'text_ur' => 'کلائنٹ کا خاندان'],
                    ['text_en' => 'Nobody — it happens automatically', 'text_ur' => 'کوئی نہیں — یہ خود بخود ہو جاتا ہے'],
                ],
                'correct_index' => 1,
            ],
            self::OLD_CONSENT => [
                'question_en' => 'A client you registered shows an orange "Verification pending" marker. What should you do?',
                'question_ur' => 'آپ کے رجسٹر کیے ہوئے کلائنٹ پر نارنجی "تصدیق باقی" کا نشان ہے۔ آپ کو کیا کرنا چاہیے؟',
                'options' => [
                    ['text_en' => 'Start sending matches right away', 'text_ur' => 'فوراً رشتے بھیجنا شروع کر دیں'],
                    ['text_en' => 'Press "Tell representative" and don\'t work the client until they\'re verified', 'text_ur' => '"نمائندے کو بتائیں" دبائیں اور تصدیق تک کلائنٹ پر کام نہ کریں'],
                    ['text_en' => 'Collect the verification fee yourself', 'text_ur' => 'تصدیقی فیس خود لے لیں'],
                    ['text_en' => 'Delete the client and register them again', 'text_ur' => 'کلائنٹ کو ڈیلیٹ کر کے دوبارہ رجسٹر کریں'],
                ],
                'correct_index' => 1,
            ],
        ];
    }

    public function up(): void
    {
        foreach (self::newQuestions() as $oldText => $new) {
            DB::table('training_quiz_questions')->where('question_en', $oldText)->update([
                'question_en' => $new['question_en'],
                'question_ur' => $new['question_ur'],
                'options' => json_encode($new['options'], JSON_UNESCAPED_UNICODE),
                'correct_index' => $new['correct_index'],
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Content-only change; the previous wording isn't worth restoring.
    }
};
