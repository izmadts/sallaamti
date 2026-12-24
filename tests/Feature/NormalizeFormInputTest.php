<?php

use App\Http\Middleware\NormalizeFormInput;
use Illuminate\Http\Request;

// Owner (24 Dec 2026): people type phones, CNICs and names in many shapes;
// the server stores one shape and never rejects a form just for the shape.

function normalized(array $input): array
{
    $request = Request::create('/x', 'POST', $input);
    (new NormalizeFormInput)->handle($request, fn ($r) => response('ok'));

    return $request->all();
}

test('pakistani phones in any shape become 03XXXXXXXXX', function () {
    foreach (['+92 300 1234567', '923001234567', '3001234567', '0300-1234567', '0092 300 1234567', '۰۳۰۰۱۲۳۴۵۶۷'] as $raw) {
        expect(normalized(['phone' => $raw])['phone'])->toBe('03001234567');
    }
    expect(normalized(['whatsapp_number' => '+92 321 7654321'])['whatsapp_number'])->toBe('03217654321');
});

test('numbers abroad keep their country code and odd values are left alone', function () {
    expect(normalized(['phone' => '+44 7700 900123'])['phone'])->toBe('+447700900123');
    expect(normalized(['phone' => '00971501234567'])['phone'])->toBe('+971501234567');
    expect(normalized(['phone' => 'abc'])['phone'])->toBe('abc');
    expect(normalized(['phone' => '0300'])['phone'])->toBe('0300');
});

test('cnic gets its dashes and names lose extra spaces', function () {
    expect(normalized(['cnic_number' => '3520212345671'])['cnic_number'])->toBe('35202-1234567-1');
    expect(normalized(['cnic_number' => '35202'])['cnic_number'])->toBe('35202');
    expect(normalized(['name' => '  Muhammad   Ali '])['name'])->toBe('Muhammad Ali');
});
