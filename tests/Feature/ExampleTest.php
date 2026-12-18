<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * A basic test example.
     */
    public function test_the_application_returns_a_successful_response(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200)
            ->assertSee('Dalam Tahap Development')
            ->assertSee('Nur Mukhammad Khabib')
            ->assertSee('nur.m.khabib@outlook.com');

        $visibleContent = strip_tags((string) preg_replace('/<style\b[^>]*>.*?<\/style>/is', '', $response->getContent()));

        $this->assertStringNotContainsStringIgnoringCase('laravel', $visibleContent);
    }
}
