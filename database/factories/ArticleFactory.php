<?php

namespace Database\Factories;

use App\Enums\ArticleStatus;
use App\Models\Article;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Article>
 */
class ArticleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = fake()->unique()->sentence(6);
        $content = collect(fake()->paragraphs(5))->implode("\n\n");

        return [
            'author_id' => User::factory(),
            'title' => $title,
            'slug' => Str::slug($title),
            'excerpt' => fake()->paragraph(2),
            'content' => $content,
            'featured_image_path' => null,
            'featured_image_alt' => null,
            'featured_image_caption' => null,
            'status' => ArticleStatus::Draft,
            'is_featured' => false,
            'allow_comments' => true,
            'tags' => ['berita', 'editorial'],
            'reading_time_minutes' => Article::estimateReadingTime($content),
            'views_count' => 0,
            'meta_title' => null,
            'meta_description' => null,
            'published_at' => null,
        ];
    }

    /**
     * Mark the article as featured.
     */
    public function featured(): static
    {
        return $this->state(fn (): array => [
            'is_featured' => true,
        ]);
    }

    /**
     * Mark the article as published.
     */
    public function published(): static
    {
        return $this->state(fn (): array => [
            'status' => ArticleStatus::Published,
            'published_at' => now(),
        ]);
    }

    /**
     * Mark the article as soft-deleted.
     */
    public function trashed(): static
    {
        return $this->state(fn (): array => [
            'deleted_at' => now(),
        ]);
    }
}
