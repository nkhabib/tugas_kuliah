<?php

namespace App\Support;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class ErrorLogger
{
    /**
     * Execute any controller, Livewire, API, service, or console callback with unified try/catch and structured logging.
     *
     * @param  callable(): mixed  $callback
     * @param  (callable(Throwable): mixed)|null  $onError
     * @param  (callable(InvalidArgumentException): mixed)|null  $onDomainError
     */
    public static function run(
        callable $callback,
        ?callable $onError = null,
        ?callable $onDomainError = null,
        ?string $function = null,
    ): mixed {
        try {
            return $callback();
        } catch (ValidationException|HttpExceptionInterface $exception) {
            // Always preserve framework validation bags and 403/404/HTTP responses.
            throw $exception;
        } catch (InvalidArgumentException $exception) {
            if ($onDomainError !== null) {
                return $onDomainError($exception);
            }

            throw $exception;
        } catch (Throwable $exception) {
            self::log($exception, $function ?? self::resolveCallerFunction());

            if ($onError !== null) {
                return $onError($exception);
            }

            throw $exception;
        }
    }

    /**
     * Log an unexpected exception with exact file, function, line, error message, and safe request context.
     *
     * @param  array<string, mixed>  $extra
     */
    public static function log(Throwable $exception, ?string $function = null, array $extra = [], ?string $channel = null): void
    {
        $context = array_filter([
            'file' => $exception->getFile(),
            'function' => $function ?? self::resolveCallerFunction(),
            'line' => $exception->getLine(),
            'error' => $exception->getMessage(),
            'exception' => $exception::class,
            ...self::requestContext(),
            ...$extra,
        ], static fn (mixed $value): bool => $value !== null && $value !== '');

        if ($channel !== null && $channel !== '') {
            Log::channel($channel)->error('Application error caught.', $context);

            return;
        }

        Log::error('Application error caught.', $context);
    }

    /**
     * Extract safe, non-sensitive HTTP request metadata (never secrets, tokens, or payloads).
     *
     * @return array<string, mixed>
     */
    public static function requestContext(): array
    {
        if (app()->runningInConsole() && ! app()->bound('request')) {
            return ['context' => 'console'];
        }

        try {
            $request = request();

            return array_filter([
                'route' => $request->route()?->getName(),
                'method' => $request->method(),
                'path' => $request->path(),
                'user_id' => Auth::id(),
                'ip' => $request->ip(),
            ], static fn (mixed $value): bool => $value !== null && $value !== '');
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Resolve the calling class::method string outside internal error-handling helpers.
     */
    private static function resolveCallerFunction(): string
    {
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 8);

        foreach ($trace as $frame) {
            $class = $frame['class'] ?? '';
            $method = $frame['function'] ?? '';

            if (
                $class === self::class
                || in_array($method, ['run', 'log', 'executeSafely', 'resolveActionSource', 'handleSafeErrorFeedback'], true)
            ) {
                continue;
            }

            return $class !== '' ? "{$class}::{$method}" : $method;
        }

        return 'unknown';
    }
}
