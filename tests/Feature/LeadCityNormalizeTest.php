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
    ['Dhirkot , Bagh Azad Kashmir', 'Dhirkot, Bagh'],
    ['D,I,Khan', 'Dera Ismail Khan'],
    ['D I Khan', 'Dera Ismail Khan'],
    ['D.G.Khan', 'Dera Ghazi Khan'],
    ['Teh, Jand Dist, Attock P/O Box Kahal', 'Attock'],
    ['Chak Mubark (Sargodha)', 'Sargodha'],
    ['Karachi(As Soon Shift To Lahore)', 'Karachi'],
    ['Kohat (Kpk)', 'Kohat'],
    ['Gujranwala,Kamoke', 'Kamoke'],
    ['Ghakhar', 'Ghakhar'],
    ['Sajawal', 'Sujawal'],
    ['Hearipur', 'Haripur'],
    ['Gojrawala', 'Gujranwala'],
    ['Jhalam', 'Jhelum'],
    ['Pakistan', null],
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

it('takes the city out of a city written with its area or town', function (string $typed, string $city, ?string $area) {
    expect(Lead::cityAndArea($typed))->toBe([$city, $area]);
})->with([
    ['Faisal Abad Maunera Abad', 'Faisalabad', 'Maunera Abad'],
    ['Faisalabad Panjab', 'Faisalabad', null],
    ['G.r.w', 'Gujranwala', null],
    ['Chowk azam layyah', 'Layyah', 'Chowk Azam'],
    ['Tehsil Sahiwal  Sargodha', 'Sargodha', 'Tehsil Sahiwal'],
    ['taxila mughal market', 'Taxila', 'Mughal Market'],
    ['Gujranwala  Mein', 'Gujranwala', null],
    ['Gujranwala cantt', 'Gujranwala', 'Cantt'],
    ['khanewal Multan', 'Multan', 'Khanewal'],
    ['Wah model town Wah Cantt', 'Wah Cantt', 'Wah Model Town'],
    ['poona Samahni, district bhimber Azad kashmir', 'Bhimber', 'Poona Samahni'],
    ['Faqir Wali', 'Faqir Wali', null],
    ['Lahore', 'Lahore', null],
    ['Cha Miran Lahore', 'Lahore', 'Cha Miran'],
    ['Farooq Abad', 'Farooqabad', null],
    ['Mondi Baodin', 'Mandi Bahauddin', null],
    ['Gojra Mindibowdin', 'Mandi Bahauddin', 'Gojra'],
    ['Samindri', 'Samundri', null],
    ['Multan Road Lahore', 'Lahore', 'Multan Road'],
    ['Hanjerwal Multan Road Lahore', 'Lahore', 'Hanjerwal Multan Road'],
    ['Chak Mubark', 'Chak Mubark', null],
    ['Noorpour Thal', 'Noorpour Thal', null],
    ['Jila Multan Sultan', 'Multan', 'Jila Sultan'],
    ['Lilla Twon Pd Khan Jhulam', 'Jhelum', 'Lilla Twon Pd Khan'],
    ['Kotmomin/ Sragodha', 'Sargodha', 'Kotmomin'],
    ['Kamra Attock', 'Attock', 'Kamra'],
    ['City Narang Mandi', 'Narang Mandi', null],
    ['Burewala Mara Ghar', 'Burewala', 'Mara Ghar'],
    ['Now In Islamabad', 'Islamabad', null],
    ['Wah Model Town Wah Cantt', 'Wah Cantt', 'Wah Model Town'],
    ['Teh, Jand Dist, Attock P/O Box Kahal', 'Attock', 'P O Box Kahal, Teh, Jand Dist'],
]);

it('keeps the area in the notes when a lead is saved', function () {
    $lead = Lead::create(['name' => 'Client', 'phone' => '03009990502', 'city' => 'Faisal Abad Maunera Abad', 'notes' => 'Called once', 'gender' => 'male', 'source' => 'facebook', 'status' => 'new', 'interest' => 'nikah']);
    $lead = $lead->fresh();

    expect($lead->city)->toBe('Faisalabad')
        ->and($lead->notes)->toBe("Area: Maunera Abad\nCalled once");
});
