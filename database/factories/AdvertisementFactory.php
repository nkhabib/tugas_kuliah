<?php

namespace Database\Factories;

use App\Enums\AdPlacement;
use App\Models\Advertisement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Advertisement>
 */
class AdvertisementFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $placement = $this->faker->randomElement(AdPlacement::cases());

        return [
            'placement' => $placement,
            'title' => $this->faker->words(3, true),
            'description' => $this->faker->sentence(8),
            'sponsor_name' => $this->faker->company(),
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
            'priority' => 0,
            'starts_at' => null,
            'ends_at' => null,
            'clicks_count' => 0,
        ];
    }

    public function forPlacement(AdPlacement $placement): static
    {
        return $this->state(fn (): array => [
            'placement' => $placement,
            'size_hint' => $placement->defaultSizeHint(),
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
        ]);
    }

    public function withLink(string $url = 'https://sponsor.example.com'): static
    {
        return $this->state(fn (): array => [
            'link_url' => $url,
        ]);
    }
}
