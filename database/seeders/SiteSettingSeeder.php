<?php

namespace Database\Seeders;

use App\Models\SiteSetting;
use Illuminate\Database\Seeder;
use Spatie\Activitylog\Facades\Activity;

class SiteSettingSeeder extends Seeder
{
    /**
     * Seed default website configuration without polluting the activity log.
     */
    public function run(): void
    {
        Activity::withoutLogging(function (): void {
            if (! SiteSetting::query()->exists()) {
                SiteSetting::query()->create(SiteSetting::defaults());
            }
        });
    }
}
