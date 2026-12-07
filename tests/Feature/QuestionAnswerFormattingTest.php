<?php

use App\Models\Question;
use App\Models\User;
use App\Notifications\QuestionAnswered;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Facades\Notification;

// Ask from Alim/Mufti (owner, 7 Dec 2026): answers written in the rich text
// editor, shown well formatted; older app builds still get readable text.

beforeEach(function () {
    $this->seed(SettingsSeeder::class);
    $this->seed(RoleSeeder::class);
    Notification::fake();
});

test('admin answers in rich text; unsafe tags go; the app gets text and formatted html; an edit is quiet', function () {
    $admin = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $admin->assignRole('admin');
    $asker = User::factory()->create(['is_active' => true]);
    $q = Question::create(['user_id' => $asker->id, 'question' => 'Is this halal?', 'status' => 'pending']);

    $this->actingAs($admin)->get('/admin/questions')->assertOk()->assertSee('Write the answer')->assertSee('trix-editor', false);

    $html = '<div><strong>Short answer:</strong> yes.</div><ul><li>First point</li><li>Second point</li></ul><script>alert(1)</script>';
    $this->actingAs($admin)->post("/admin/questions/{$q->id}/answer", ['answer' => $html])->assertRedirect();
    $q->refresh();
    expect($q->status)->toBe('answered')->and($q->answer)->toContain('<strong>')->and($q->answer)->not->toContain('<script>');
    Notification::assertSentToTimes($asker, QuestionAnswered::class, 1);

    $row = collect($this->actingAs($asker, 'sanctum')->getJson('/api/v1/questions')->assertOk()->json('questions'))->firstWhere('id', $q->id);
    expect($row['answer'])->toContain('Short answer: yes.')->toContain('• First point')->not->toContain('<')
        ->and($row['answer_html'])->toContain('<li>First point</li>');

    // Editing a published answer does not notify again.
    $this->actingAs($admin)->post("/admin/questions/{$q->id}/answer", ['answer' => '<div>Updated</div>'])->assertRedirect();
    Notification::assertSentToTimes($asker, QuestionAnswered::class, 1);
    $this->actingAs($admin)->get('/admin/questions?status=answered')->assertOk()->assertSee('Edit the answer');
});

test('an old plain-text answer keeps its line breaks when shown as html', function () {
    expect(Question::toHtml("Line one\nLine two"))->toBe("Line one<br />\nLine two")
        ->and(Question::plainText('<p>A</p><p>B</p>'))->toBe("A\nB");
});
