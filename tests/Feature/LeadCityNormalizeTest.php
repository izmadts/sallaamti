<?php

use App\Models\Lead;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

// Owner, 2 Jan 2027: one name per city in the Admin > Leads filter.

it('turns misspellings, short forms and provinces into one city name', function (string $typed, ?string $clean) {
    expect(Lead::normalizeCity($typed))->toBe($clean);
})->with([
    ['Dear Ghazi Khan', 'Dera Ghazi Khan'],
    ['Dgkhan', 'Dera Ghazi Khan'],
    ['dera ghazi khan', 'Dera Ghazi Khan'],
    ['Dera Ismael Khan Kpk', 'Dera Ismail Khan'],
    ['Dera Ismail Khan', 'Dera Ismail Khan'],
    ['Dhirkot , Bagh Azad Kashmir', 'Dhirkot'],
    ['Faislabad', 'Faisalabad'],
    ['Lahore, Punjab', 'Lahore'],
    ['Punjab', 'Punjab'],
    ['Dajal', 'Dajal'],
    ['Daska', 'Daska'],
    ['', null],
]);

it('cleans the city whenever a lead is saved, and the command fixes old leads', function () {
    $lead = Lead::create(['name' => 'Client', 'phone' => '03009990501', 'city' => 'Dgkhan', 'gender' => 'male', 'source' => 'facebook', 'status' => 'new', 'interest' => 'nikah']);
    expect($lead->fresh()->city)->toBe('Dera Ghazi Khan');

    \Illuminate\Support\Facades\DB::table('leads')->where('id', $lead->id)->update(['city' => 'Dear Ghazi Khan']);
    $this->artisan('leads:normalize-cities --dry-run')->expectsOutputToContain('Would change 1 spelling(s) on 1 lead(s).')->assertSuccessful();
    expect($lead->fresh()->city)->toBe('Dear Ghazi Khan');

    $this->artisan('leads:normalize-cities')->assertSuccessful();
    expect($lead->fresh()->city)->toBe('Dera Ghazi Khan');
});
