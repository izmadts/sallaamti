<?php

use App\Models\Challenge;
use App\Models\ChallengeParticipant;
use App\Models\CounselingBooking;
use App\Models\Lead;
use App\Models\NikahProfile;
use App\Models\QuranAdmission;
use App\Models\QuranLiveCourse;
use App\Models\SupportQuery;
use App\Models\User;

// Owner (5 Dec 2026): Quran admissions, family counseling bookings and
// challenge joins become leads automatically.

function moduleMember(string $phone = '03001234567'): User
{
    $u = User::factory()->create(['is_active' => true]);
    $u->forceFill(['phone' => $phone])->save();

    return $u;
}

test('a quran admission creates a quran lead; a second one adds a note instead', function () {
    $u = moduleMember();
    $course = QuranLiveCourse::forceCreate(['title' => 'Nazrah Live', 'created_by' => $u->id]);
    $make = fn (string $student) => QuranAdmission::forceCreate([
        'quran_live_course_id' => $course->id, 'user_id' => $u->id, 'guardian_name' => 'Abu Ahmed',
        'whatsapp_number' => '03009998877', 'country' => 'Pakistan', 'student_name' => $student,
        'student_gender' => 'male', 'student_age' => 9,
    ]);

    $make('Ahmed');
    $lead = Lead::where('interest', 'quran')->sole();
    expect($lead->name)->toBe('Abu Ahmed')
        ->and($lead->phone)->toBe('03009998877')
        ->and($lead->status)->toBe('new')
        ->and($lead->notes)->toContain('Nazrah Live')->toContain('Ahmed');

    $make('Fatima');
    expect(Lead::where('interest', 'quran')->count())->toBe(1)
        ->and($lead->fresh()->notes)->toContain('Fatima');
});

test('a counseling booking creates a family counseling lead without the private details', function () {
    $u = moduleMember();
    $q = SupportQuery::create(['user_id' => $u->id, 'category' => 'marital', 'subject' => 'Private subject', 'description' => 'Private problem text']);
    CounselingBooking::create(['support_query_id' => $q->id, 'member_id' => $u->id, 'scheduled_at' => now()->addDay(), 'status' => 'requested']);

    $lead = Lead::where('interest', 'family_counseling')->sole();
    expect($lead->name)->toBe($u->name)
        ->and($lead->notes)->toContain('family counseling session')
        ->and($lead->notes)->not->toContain('Private');
});

test('joining rijal al-fajr creates a rijal al-fajr lead that nikah status sync leaves alone', function () {
    $u = moduleMember('03005556677');
    $c = Challenge::create(['slug' => 'rijal-al-fajr', 'title' => 'رجال الفجر', 'title_en' => 'Rijal al-Fajr', 'starts_on' => '2026-12-01', 'target_days' => 40, 'is_published' => true]);
    ChallengeParticipant::create(['challenge_id' => $c->id, 'user_id' => $u->id, 'joined_at' => now()]);

    $lead = Lead::where('interest', 'rijal_al_fajr')->sole();
    expect($lead->notes)->toContain('Rijal al-Fajr');

    // Same person makes a Nikah profile: only Nikah leads follow it.
    $profile = NikahProfile::create(['user_id' => $u->id, 'age' => 28, 'city' => 'Lahore', 'guardian_name' => 'G', 'guardian_contact' => '03001112233']);
    Lead::syncForProfile($profile);
    Lead::syncForUser($u);

    expect($lead->fresh()->status)->toBe('new');
});

test('no lead without a phone or email to follow up', function () {
    $u = User::factory()->create(['is_active' => true]);
    $u->forceFill(['phone' => null, 'email' => null])->saveQuietly();
    $c = Challenge::create(['slug' => 'x-' . uniqid(), 'title' => 'X', 'starts_on' => '2026-12-01', 'target_days' => 3, 'is_published' => true]);

    ChallengeParticipant::create(['challenge_id' => $c->id, 'user_id' => $u->id, 'joined_at' => now()]);

    expect(Lead::count())->toBe(0);
})->skip(fn () => \Illuminate\Support\Facades\Schema::getColumns('users') && collect(\Illuminate\Support\Facades\Schema::getColumns('users'))->firstWhere('name', 'email')['nullable'] === false, 'email is required on users');

test('the backfill command turns earlier joins into leads once', function () {
    $u = moduleMember('03007778899');
    $c = Challenge::create(['slug' => 'rijal-al-fajr', 'title' => 'R', 'title_en' => 'Rijal al-Fajr', 'starts_on' => '2026-12-01', 'target_days' => 40, 'is_published' => true]);
    ChallengeParticipant::withoutEvents(fn () => ChallengeParticipant::create(['challenge_id' => $c->id, 'user_id' => $u->id, 'joined_at' => now()->subDays(2)]));
    expect(Lead::count())->toBe(0);

    $this->artisan('leads:backfill-modules')->assertSuccessful();
    $this->artisan('leads:backfill-modules')->assertSuccessful();

    $lead = Lead::sole();
    expect($lead->interest)->toBe('rijal_al_fajr')
        ->and(substr_count($lead->notes, 'Joined the challenge'))->toBe(1);
});
