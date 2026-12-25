<?php

namespace Tests\Feature;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// 25 Dec 2026 (504s on the live site): a setting with no row used to run its
// own query on every call, 35-60 per page.
class SettingCacheTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_missing_setting_costs_no_query_after_the_snapshot(): void
    {
        Setting::set('site_name', 'Sallaamti');
        setting('site_name');

        DB::enableQueryLog();
        foreach (range(1, 20) as $i) {
            $this->assertSame('fallback', setting("not_set_{$i}", 'fallback'));
        }
        $this->assertSame('Sallaamti', setting('site_name'));
        $this->assertCount(0, DB::getQueryLog());
    }

    public function test_a_row_saved_or_deleted_through_the_model_is_seen_at_once(): void
    {
        $this->assertNull(setting('wall_batch_time'));

        $row = Setting::create(['key' => 'wall_batch_time', 'value' => '08:30', 'group' => 'general']);
        $this->assertSame('08:30', setting('wall_batch_time'));

        $row->delete();
        $this->assertNull(setting('wall_batch_time'));
    }
}
