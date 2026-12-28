<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Setting::$cachedAll is static: a setting saved in one test (e.g.
        // nc_daily_target = 12) leaked into the next one's fresh database.
        \Closure::bind(fn () => \App\Models\Setting::$cachedAll = null, null, \App\Models\Setting::class)();
    }
}
