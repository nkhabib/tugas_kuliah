<?php

namespace Database\Seeders;

use App\Enums\AdPlacement;
use App\Models\Advertisement;
use Illuminate\Database\Seeder;
use Spatie\Activitylog\Facades\Activity;

class AdvertisementSeeder extends Seeder
{
    /**
     * Seed the default placeholder advertisement slots for the homepage.
     */
    public function run(): void
    {
        Activity::withoutLogging(static function (): void {
            foreach (AdPlacement::cases() as $placement) {
                Advertisement::query()->firstOrCreate(
                    ['placement' => $placement->value],
                    [
                        'title' => $placement->defaultTitle(),
                        'description' => $placement->defaultDescription(),
                        'sponsor_name' => null,
                        'badge_label' => 'Iklan',
                        'size_hint' => $placement->defaultSizeHint(),
                        'banner_path' => null,
                        'alt_text' => null,
                        'link_url' => null,
                        'cta_text' => null,
                        'open_in_new_tab' => true,
                        'is_sponsored' => true,
                        'show_label' => true,
                        'is_active' => true,
                        'priority' => 1,
                        'starts_at' => null,
                        'ends_at' => null,
                        'clicks_count' => 0,
                    ],
                );
            }
        });
    }
}
