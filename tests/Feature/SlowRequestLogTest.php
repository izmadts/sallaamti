<?php

use Illuminate\Support\Facades\Log;

// Bad Gateway, 29 Dec 2026: slow requests are written to laravel.log.
test('a request slower than app.slow_request_ms is logged with its page', function () {
    config(['app.slow_request_ms' => 0]);
    Log::spy();

    $this->get('/up');

    Log::shouldHaveReceived('warning')->withArgs(fn ($msg, $ctx) => $msg === 'Slow request' && $ctx['path'] === '/up')->atLeast()->once();
});

test('a fast request is not logged', function () {
    config(['app.slow_request_ms' => 600000]);
    Log::spy();

    $this->get('/up');

    Log::shouldNotHaveReceived('warning');
});
