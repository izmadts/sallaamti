<?php

use App\Models\Donation;
use App\Models\DonationAllocation;
use App\Models\DonationFund;
use App\Models\FundExpense;
use App\Models\User;
use App\Notifications\DonationUsed;
use App\Services\DonationTransparency;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

// Donation transparency (owner, 5-6 Dec 2026): funds, expenses with receipts,
// first in first used, the donor's page and the public page.

beforeEach(function () {
    $this->seed(SettingsSeeder::class);
    Notification::fake();
    Storage::fake('public');
});

function donate(User $u, string $fund, int $amount, string $status = 'confirmed', ?string $at = null): Donation
{
    return Donation::create([
        'donation_number' => 'D-' . uniqid(), 'user_id' => $u->id, 'donor_name' => $u->name, 'amount' => $amount,
        'fund_id' => DonationFund::where('slug', $fund)->value('id'), 'purpose' => $fund,
        'payment_method' => 'bank_transfer', 'payment_status' => $status,
        'payment_confirmed_at' => $status === 'confirmed' ? ($at ?? now()) : null,
    ]);
}

test('the five funds exist and old purposes map to them', function () {
    expect(DonationFund::orderBy('sort_order')->pluck('slug')->all())->toBe(['aam', 'quran_students', 'masjid_madrasa', 'nikah_madad', 'rashan'])
        ->and(DonationFund::fromPurpose('quran_education')->slug)->toBe('quran_students')
        ->and(DonationFund::fromPurpose('something odd')->slug)->toBe('aam');
});

test('an expense is paid from the oldest donations first and those donors are told', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    $c = User::factory()->create();
    $d1 = donate($a, 'quran_students', 3000, at: '2026-12-01 10:00');
    $d2 = donate($b, 'quran_students', 5000, at: '2026-12-02 10:00');
    donate($c, 'rashan', 9000); // another fund: never touched

    $fund = DonationFund::where('slug', 'quran_students')->first();
    $e = FundExpense::create(['fund_id' => $fund->id, 'amount' => 4000, 'spent_on' => '2026-12-05', 'title_ur' => '12 بچوں کی فیس', 'title_en' => 'Fees for 12 students']);
    DonationTransparency::allocate($fund->id);

    expect((float) DonationAllocation::where('donation_id', $d1->id)->sum('amount'))->toBe(3000.0)
        ->and((float) DonationAllocation::where('donation_id', $d2->id)->sum('amount'))->toBe(1000.0);
    Notification::assertSentTo($a, DonationUsed::class);
    Notification::assertSentTo($b, DonationUsed::class);
    Notification::assertNotSentTo($c, DonationUsed::class);

    expect(DonationTransparency::usesOf($d2->fresh()))->toMatchArray(['used' => 1000.0, 'percent' => 20]);

    // Running it again changes nothing and tells nobody twice.
    DonationTransparency::allocate($fund->id);
    expect(DonationAllocation::count())->toBe(2);
    Notification::assertSentToTimes($a, DonationUsed::class, 1);
});

test('an expense bigger than the fund fills in when a new donation is confirmed; a rejected one gives its share back', function () {
    $a = User::factory()->create();
    $fund = DonationFund::where('slug', 'rashan')->first();
    donate($a, 'rashan', 1000, at: '2026-12-01');
    FundExpense::create(['fund_id' => $fund->id, 'amount' => 2500, 'spent_on' => '2026-12-03', 'title_ur' => 'راشن کے 5 بیگ']);
    DonationTransparency::allocate($fund->id);
    expect((float) DonationAllocation::sum('amount'))->toBe(1000.0);

    $late = donate($a, 'rashan', 2000, 'submitted');
    $late->update(['payment_status' => 'confirmed', 'payment_confirmed_at' => now()]); // the hook matches it
    expect((float) DonationAllocation::sum('amount'))->toBe(2500.0);

    $late->update(['payment_status' => 'rejected']);
    expect((float) DonationAllocation::sum('amount'))->toBe(1000.0);
});

test('admin records an expense with a receipt; the public page and the donor page show it', function () {
    $this->seed(RoleSeeder::class);
    $admin = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $admin->assignRole('admin');
    $donor = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'name' => 'Secret Donor']);
    donate($donor, 'masjid_madrasa', 7000);
    $fund = DonationFund::where('slug', 'masjid_madrasa')->first();

    $this->actingAs($admin)->get('/admin/transparency')->assertOk()->assertSee('Masjid / Madrasa');
    $this->actingAs($admin)->post('/admin/transparency/expenses', [
        'fund_id' => $fund->id, 'amount' => 2000, 'spent_on' => now()->toDateString(),
        'title_ur' => 'مسجد کے پنکھے', 'title_en' => 'Fans for the masjid',
        'receipt' => UploadedFile::fake()->image('r.jpg'),
    ])->assertRedirect()->assertSessionHas('status');

    $this->get('/transparency')->assertOk()->assertSee('Fans for the masjid')->assertSee('7,000')->assertDontSee('Secret Donor');
    $this->actingAs($donor)->get('/my-donations')->assertOk()->assertSee('Fans for the masjid')->assertSee('28%');
});

test('the app gets the funds as choices and each donation with its uses', function () {
    $this->seed(RoleSeeder::class);
    $u = User::factory()->create(['is_active' => true]);
    // App build 62+ gets the funds; older builds keep their old three choices.
    $this->actingAs($u, 'sanctum')->getJson('/api/v1/donations/meta', ['X-App-Build' => '62'])->assertOk()
        ->assertJsonPath('purposes.0.value', 'aam')->assertJsonCount(5, 'purposes');
    $this->actingAs($u, 'sanctum')->getJson('/api/v1/donations/meta', ['X-App-Build' => '61'])->assertOk()
        ->assertJsonPath('purposes.0.value', 'general')->assertJsonCount(3, 'purposes');
    $this->actingAs($u, 'sanctum')->post('/api/v1/donations', ['amount' => 500, 'payment_method' => 'bank_transfer', 'purpose' => 'rashan'], ['Accept' => 'application/json'])->assertSuccessful();
    expect(Donation::latest('id')->first()->fund->slug)->toBe('rashan');
    $this->actingAs($u, 'sanctum')->getJson('/api/v1/donations')->assertOk()->assertJsonPath('donations.0.uses.percent', 0);
});
