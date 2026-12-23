<?php

namespace App\Livewire\Concerns;

use App\Support\ErrorLogger;
use InvalidArgumentException;

trait HandlesActionErrors
{
    /**
     * Thin Livewire adapter around ErrorLogger::run() providing default SweetAlert2 error feedback.
     *
     * @param  callable(): mixed  $callback
     * @param  (callable(string, string): void)|null  $onError
     */
    protected function executeSafely(
        callable $callback,
        string $fallbackMessage = 'Terjadi kesalahan sistem. Silakan coba lagi.',
        string $errorTitle = 'Gagal',
        ?callable $onError = null,
        ?string $source = null,
    ): mixed {
        return ErrorLogger::run(
            callback: $callback,
            onError: function () use ($fallbackMessage, $errorTitle, $onError): null {
                $this->handleSafeErrorFeedback($fallbackMessage, $errorTitle, $onError);

                return null;
            },
            onDomainError: function (InvalidArgumentException $exception) use ($errorTitle, $onError): null {
                $this->handleSafeErrorFeedback($exception->getMessage(), $errorTitle, $onError);

                return null;
            },
            function: $source,
        );
    }

    /**
     * Dispatch standardized error feedback using the component's handler or a SweetAlert2 toast.
     *
     * @param  (callable(string, string): void)|null  $onError
     */
    private function handleSafeErrorFeedback(string $message, string $title, ?callable $onError): void
    {
        if ($onError !== null) {
            $onError($message, $title);

            return;
        }

        $this->dispatch('swal-notify', icon: 'error', title: $title, text: $message);
    }
}
