<?php

namespace Tests\Feature;

use App\Livewire\Admin\Categories;
use App\Models\User;
use App\Services\Article\ArticleContract;
use App\Services\Category\CategoryContract;
use App\Support\ErrorLogger;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;
use Mockery;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class ErrorLoggingTest extends TestCase
{
    use RefreshDatabase;

    public function test_error_logger_records_file_function_line_and_error_message(): void
    {
        Log::spy();

        $exception = new RuntimeException('Boom test error');
        $expectedLine = $exception->getLine();

        ErrorLogger::log($exception, self::class.'::'.__FUNCTION__);

        Log::shouldHaveReceived('error')
            ->once()
            ->withArgs(function (string $message, array $context) use ($expectedLine): bool {
                return $message === 'Application error caught.'
                    && ($context['file'] ?? null) === __FILE__
                    && ($context['function'] ?? null) === self::class.'::test_error_logger_records_file_function_line_and_error_message'
                    && ($context['line'] ?? null) === $expectedLine
                    && ($context['error'] ?? null) === 'Boom test error';
            });
    }

    public function test_livewire_module_catches_unexpected_exception_logs_details_and_shows_safe_feedback(): void
    {
        Log::spy();
        $this->seed(RolePermissionSeeder::class);

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $realService = app(CategoryContract::class);
        $mock = Mockery::mock(CategoryContract::class);
        $mock->shouldReceive('paginate')->andReturnUsing(fn (...$args) => $realService->paginate(...$args));
        $mock->shouldReceive('getOverviewStats')->andReturnUsing(fn () => $realService->getOverviewStats());
        $mock->shouldReceive('create')->once()->andThrow(new RuntimeException('Database disk full secret detail'));
        $this->app->instance(CategoryContract::class, $mock);

        Livewire::test(Categories::class)
            ->call('openCreateModal')
            ->set('name', 'Kategori Uji Log')
            ->set('slug', 'kategori-uji-log')
            ->call('save')
            ->assertDispatched('swal-notify')
            ->assertDontSee('Database disk full secret detail')
            ->assertSee('Terjadi kesalahan sistem. Silakan coba lagi.');

        Log::shouldHaveReceived('error')
            ->once()
            ->withArgs(function (string $message, array $context): bool {
                return $message === 'Application error caught.'
                    && isset($context['file'], $context['line'])
                    && str_contains((string) ($context['function'] ?? ''), 'Categories::save')
                    && ($context['error'] ?? null) === 'Database disk full secret detail';
            });
    }

    public function test_controller_catches_unexpected_exception_and_logs_structured_context(): void
    {
        Log::spy();
        $this->seed(RolePermissionSeeder::class);

        $admin = User::factory()->admin()->create();

        $mock = Mockery::mock(ArticleContract::class);
        $mock->shouldReceive('resolveInlineImage')
            ->once()
            ->andThrow(new RuntimeException('Storage mount unreachable'));
        $this->app->instance(ArticleContract::class, $mock);

        $filename = 'inline-11111111-1111-4111-8111-111111111111.png';

        $this->actingAs($admin)
            ->get(route('admin.articles.media.show', ['filename' => $filename]))
            ->assertStatus(500);

        Log::shouldHaveReceived('error')
            ->once()
            ->withArgs(function (string $message, array $context): bool {
                return $message === 'Application error caught.'
                    && isset($context['file'], $context['line'])
                    && str_contains((string) ($context['function'] ?? ''), 'ArticleMediaController::show')
                    && ($context['error'] ?? null) === 'Storage mount unreachable';
            });
    }

    public function test_error_logger_run_handles_domain_http_and_api_responses_uniformly(): void
    {
        Log::spy();

        // Domain error calls onDomainError without logging an error entry
        $domainResult = ErrorLogger::run(
            callback: fn () => throw new \InvalidArgumentException('Input tidak valid.'),
            onDomainError: fn (\InvalidArgumentException $e) => ['status' => 422, 'message' => $e->getMessage()],
            onError: fn () => ['status' => 500],
            function: self::class.'::domainTest',
        );
        $this->assertSame(['status' => 422, 'message' => 'Input tidak valid.'], $domainResult);
        Log::shouldNotHaveReceived('error');

        // Unexpected error logs once with exact file/function/line/error and returns fallback
        $apiResult = ErrorLogger::run(
            callback: fn () => throw new RuntimeException('Gateway timeout'),
            onError: fn () => ['status' => 500, 'message' => 'Terjadi kesalahan sistem.'],
            function: self::class.'::apiTest',
        );
        $this->assertSame(['status' => 500, 'message' => 'Terjadi kesalahan sistem.'], $apiResult);
        Log::shouldHaveReceived('error')
            ->once()
            ->withArgs(function (string $message, array $context): bool {
                return ($context['function'] ?? null) === self::class.'::apiTest'
                    && ($context['error'] ?? null) === 'Gateway timeout'
                    && isset($context['file'], $context['line']);
            });

        // HTTP exceptions (403/404) are always rethrown untouched
        $this->expectException(NotFoundHttpException::class);
        ErrorLogger::run(
            callback: fn () => abort(404),
            onError: fn () => ['status' => 500],
            function: self::class.'::httpTest',
        );
    }
}
