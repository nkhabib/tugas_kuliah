<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_custom_error_views_render_cleanly_in_indonesian_without_laravel_branding(): void
    {
        $expectedTitles = [
            400 => 'Permintaan Tidak Valid',
            401 => 'Autentikasi Diperlukan',
            402 => 'Akses Memerlukan Pembayaran',
            403 => 'Akses Ditolak',
            404 => 'Halaman Tidak Ditemukan',
            405 => 'Metode Tidak Diizinkan',
            419 => 'Sesi Telah Kedaluwarsa',
            429 => 'Terlalu Banyak Permintaan',
            500 => 'Terjadi Kesalahan Server',
            503 => 'Sedang Dalam Pemeliharaan',
        ];

        foreach ($expectedTitles as $code => $title) {
            $html = view("errors.{$code}")->render();

            $this->assertStringContainsString("Error {$code}", $html);
            $this->assertStringContainsString("HTTP {$code}", $html);
            $this->assertStringContainsString($title, $html);
            $this->assertStringContainsString('Kembali ke Beranda', $html);
            $this->assertStringNotContainsStringIgnoringCase('laravel', $html);
            $this->assertStringNotContainsString('SQLSTATE', $html);
            $this->assertStringNotContainsString('Stack trace', $html);
        }
    }

    public function test_http_404_403_and_405_responses_use_custom_dry_error_pages(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $this->get('/halaman-yang-tidak-ada')
            ->assertNotFound()
            ->assertSee('Error 404')
            ->assertSee('Halaman Tidak Ditemukan');

        $noRole = User::factory()->create();
        $this->actingAs($noRole)
            ->get(route('admin.users.index'))
            ->assertForbidden()
            ->assertSee('Error 403')
            ->assertSee('Akses Ditolak');

        $this->delete(route('home'))
            ->assertStatus(405)
            ->assertSee('Error 405')
            ->assertSee('Metode Tidak Diizinkan');
    }
}
