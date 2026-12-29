@php
    $brandName = $siteSettings->site_name ?? 'Portal Editorial';
    $brandIconUrl = $siteSettings->iconUrl();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        @if ($brandIconUrl)
            <link rel="icon" href="{{ $brandIconUrl }}">
        @endif

        <title>Otorisasi Aplikasi - {{ $brandName }}</title>

        <x-theme-script />

        @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
            @vite(['resources/css/app.css', 'resources/js/app.js'])
        @endif
    </head>
    <body class="min-h-screen bg-[#e9eef5] text-slate-900 dark:bg-slate-950 dark:text-slate-200 antialiased">
        <main class="min-h-screen flex flex-col items-center justify-center p-4 sm:p-6">
            <div class="w-full max-w-md">
                <x-auth-card
                    badge="Otorisasi Akses"
                    title="Izinkan Akses Aplikasi?"
                    :subtitle="$client->name.' meminta izin untuk mengakses akun member Anda.'"
                >
                    <div class="space-y-4">
                        <div class="rounded-lg border border-slate-300/80 dark:border-slate-700 bg-[#e9eef5]/70 dark:bg-slate-800/70 px-3.5 py-2.5 text-xs text-slate-600 dark:text-slate-300">
                            Masuk sebagai: <span class="font-semibold text-slate-900 dark:text-slate-100">{{ $user->name }}</span>
                            @if ($user->email)
                                ({{ $user->email }})
                            @endif
                        </div>

                        @if (count($scopes) > 0)
                            <div class="space-y-2">
                                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                                    Izin yang diminta:
                                </p>
                                <ul class="space-y-1.5 rounded-lg border border-slate-300/80 dark:border-slate-700 bg-white/70 dark:bg-slate-800/60 p-3 text-sm text-slate-700 dark:text-slate-200">
                                    @foreach ($scopes as $scope)
                                        <li class="flex items-start gap-2">
                                            <span class="mt-1.5 h-1.5 w-1.5 rounded-full bg-indigo-500 shrink-0"></span>
                                            <span>{{ $scope->description }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        <div class="flex items-center gap-3 pt-2">
                            <form method="POST" action="{{ route('passport.authorizations.approve') }}" class="flex-1">
                                @csrf
                                <input type="hidden" name="state" value="{{ $request->state }}">
                                <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
                                <input type="hidden" name="auth_token" value="{{ $authToken }}">
                                <x-button type="submit" class="w-full">
                                    Izinkan
                                </x-button>
                            </form>

                            <form method="POST" action="{{ route('passport.authorizations.deny') }}" class="flex-1">
                                @csrf
                                @method('DELETE')
                                <input type="hidden" name="state" value="{{ $request->state }}">
                                <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
                                <input type="hidden" name="auth_token" value="{{ $authToken }}">
                                <x-button type="submit" variant="secondary" class="w-full">
                                    Tolak
                                </x-button>
                            </form>
                        </div>
                    </div>
                </x-auth-card>
            </div>
        </main>
    </body>
</html>
