<?php

use App\Models\QuranLiveCourse;
use Database\Seeders\NikahPackageSeeder;

// Owner, 1 Jan 2027: the payment gateway (PayFast) asks for refund and service
// policies and the services with prices on the website.

it('shows the refund and service delivery policies', function () {
    $this->get('/refund-policy')->assertOk()->assertSee('Refund & Cancellation Policy')->assertSee('7 to 14 working days');
    $this->get('/service-policy')->assertOk()->assertSee('Service Delivery Policy');
});

it('lists every service with its live price', function () {
    $this->seed(NikahPackageSeeder::class);

    $this->get('/services')
        ->assertOk()
        ->assertSee('Nikah Profile Verification')
        ->assertSee('Rs. 5,000')
        ->assertSee('Rs. 12,000')
        ->assertSee('Course Certificate')
        ->assertSee('Family Counseling')
        ->assertSee('Donations');
});

it('links the new pages from the footer', function () {
    $this->get('/refund-policy')->assertSee(route('service-policy'), false)->assertSee(route('services'), false);
});
