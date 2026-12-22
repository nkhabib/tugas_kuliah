<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;
use Spatie\Activitylog\Facades\Activity;

class CategorySeeder extends Seeder
{
    /**
     * Seed default article categories without polluting the activity log.
     */
    public function run(): void
    {
        $categories = [
            [
                'name' => 'Berita Utama',
                'slug' => 'berita-utama',
                'description' => 'Berita pilihan dan sorotan utama portal.',
                'is_active' => true,
            ],
            [
                'name' => 'Teknologi',
                'slug' => 'teknologi',
                'description' => 'Artikel seputar perkembangan teknologi, sains, dan inovasi digital.',
                'is_active' => true,
            ],
            [
                'name' => 'Pendidikan',
                'slug' => 'pendidikan',
                'description' => 'Informasi akademik, kampus, dan dunia pendidikan.',
                'is_active' => true,
            ],
            [
                'name' => 'Opini',
                'slug' => 'opini',
                'description' => 'Tulisan editorial, analisis, dan pandangan kontributor.',
                'is_active' => true,
            ],
        ];

        Activity::withoutLogging(function () use ($categories): void {
            foreach ($categories as $category) {
                Category::query()->firstOrCreate(
                    ['slug' => $category['slug']],
                    [
                        'name' => $category['name'],
                        'description' => $category['description'],
                        'is_active' => $category['is_active'],
                    ],
                );
            }
        });
    }
}
