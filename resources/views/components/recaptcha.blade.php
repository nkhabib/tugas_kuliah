@props([
    'enabled' => (bool) config('services.recaptcha.enabled', false),
    'siteKey' => (string) config('services.recaptcha.site_key', ''),
    'field' => 'recaptchaToken',
])

@if ($enabled)
    @if ($siteKey !== '')
        @pushOnce('scripts')
            <script>
                window.__recaptchaReady ??= new Promise((resolve) => {
                    if (window.grecaptcha && typeof window.grecaptcha.render === 'function') {
                        resolve(window.grecaptcha);

                        return;
                    }

                    window.__onRecaptchaLoad = () => resolve(window.grecaptcha);
                });
            </script>
            <script src="https://www.google.com/recaptcha/api.js?onload=__onRecaptchaLoad&render=explicit" async defer></script>
        @endPushOnce
    @endif

    <div
        {{ $attributes->merge(['class' => 'flex flex-col items-center justify-center gap-2']) }}
        x-data="{
            siteKey: @js($siteKey),
            widgetId: null,
            async initWidget() {
                if (!this.siteKey || !window.__recaptchaReady) {
                    return;
                }

                const grecaptcha = await window.__recaptchaReady;
                if (!this.$refs.container || this.widgetId !== null) {
                    return;
                }

                this.widgetId = grecaptcha.render(this.$refs.container, {
                    sitekey: this.siteKey,
                    theme: document.documentElement.classList.contains('dark') ? 'dark' : 'light',
                    callback: (token) => $wire.set(@js($field), token, false),
                    'expired-callback': () => $wire.set(@js($field), '', false),
                    'error-callback': () => $wire.set(@js($field), '', false),
                });
            },
            resetWidget() {
                $wire.set(@js($field), '', false);

                if (this.widgetId !== null && window.grecaptcha) {
                    window.grecaptcha.reset(this.widgetId);
                }
            }
        }"
        x-init="initWidget()"
        x-on:recaptcha-reset.window="resetWidget()"
    >
        @if ($siteKey !== '')
            <div wire:ignore class="w-full flex justify-center">
                <div x-ref="container"></div>
            </div>
        @endif

        @error($field)
            <x-alert type="error" :message="$message" class="w-full" />
        @enderror
    </div>
@endif
