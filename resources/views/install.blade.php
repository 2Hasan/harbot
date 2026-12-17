<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('install.title') }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <script>document.documentElement.classList.toggle('dark', matchMedia('(prefers-color-scheme: dark)').matches)</script>
    @vite('resources/css/filament/admin/theme.css')
</head>
<body class="min-h-screen bg-[var(--color-paper)] font-sans text-[var(--color-ink)] antialiased">
<main class="mx-auto flex min-h-screen max-w-xl flex-col justify-center px-4 py-12">
    <div class="mb-8 flex items-center gap-3">
        <span class="inline-block size-7">{!! str_replace('<svg ', '<svg style="width:100%;height:100%;display:block" ', $mark) !!}</span>
        <span class="font-display text-lg font-bold">Harbot</span>
    </div>

    <div class="rounded-[6px] border border-[var(--color-line)] bg-[var(--color-surface)] p-6">
        <h1 class="font-display text-2xl font-bold">{{ __('install.title') }}</h1>
        <p class="mt-2 text-sm text-[var(--color-ink-muted)]">{{ __('install.intro') }}</p>

        <form method="POST" action="{{ route('install.store') }}" class="mt-6 space-y-6">
            @csrf

            <fieldset class="space-y-4">
                <legend class="font-display text-base font-bold">{{ __('install.setup_heading') }}</legend>

                <label class="block">
                    <span class="text-sm font-semibold">{{ __('install.locale') }}</span>
                    <select name="locale" onchange="location.search = '?locale=' + this.value" class="mt-1 block w-full rounded-[3px] border border-[var(--color-line)] bg-[var(--color-paper)] px-3 py-2 text-sm focus-visible:outline-2 focus-visible:outline-[var(--color-saffron)]">
                        @foreach ($locales as $code)
                            <option value="{{ $code }}" @selected(old('locale', $defaultLocale) === $code)>{{ __('settings.general.languages.'.$code) }}</option>
                        @endforeach
                    </select>
                    @error('locale')
                        <span class="mt-1 block text-sm text-[var(--color-danger)]">{{ $message }}</span>
                    @enderror
                </label>

                <label class="block">
                    <span class="text-sm font-semibold">{{ __('install.time_zone') }}</span>
                    <select name="time_zone" class="mt-1 block w-full rounded-[3px] border border-[var(--color-line)] bg-[var(--color-paper)] px-3 py-2 text-sm focus-visible:outline-2 focus-visible:outline-[var(--color-saffron)]">
                        @foreach ($timeZones as $zone)
                            <option value="{{ $zone }}" @selected(old('time_zone', $defaultTimeZone) === $zone)>{{ $zone }}</option>
                        @endforeach
                    </select>
                    @error('time_zone')
                        <span class="mt-1 block text-sm text-[var(--color-danger)]">{{ $message }}</span>
                    @enderror
                </label>
            </fieldset>

            <fieldset class="space-y-4">
                <legend class="font-display text-base font-bold">{{ __('install.owner_heading') }}</legend>

                <label class="block">
                    <span class="text-sm font-semibold">{{ __('install.name') }}</span>
                    <input type="text" name="name" value="{{ old('name') }}" required autocomplete="name" class="mt-1 block w-full rounded-[3px] border border-[var(--color-line)] bg-[var(--color-paper)] px-3 py-2 text-sm focus-visible:outline-2 focus-visible:outline-[var(--color-saffron)]">
                    @error('name')
                        <span class="mt-1 block text-sm text-[var(--color-danger)]">{{ $message }}</span>
                    @enderror
                </label>

                <label class="block">
                    <span class="text-sm font-semibold">{{ __('install.email') }}</span>
                    <input type="email" name="email" value="{{ old('email') }}" required autocomplete="username" class="mt-1 block w-full rounded-[3px] border border-[var(--color-line)] bg-[var(--color-paper)] px-3 py-2 text-sm focus-visible:outline-2 focus-visible:outline-[var(--color-saffron)]">
                    @error('email')
                        <span class="mt-1 block text-sm text-[var(--color-danger)]">{{ $message }}</span>
                    @enderror
                </label>

                <label class="block">
                    <span class="text-sm font-semibold">{{ __('install.password') }}</span>
                    <input type="password" name="password" required autocomplete="new-password" class="mt-1 block w-full rounded-[3px] border border-[var(--color-line)] bg-[var(--color-paper)] px-3 py-2 text-sm focus-visible:outline-2 focus-visible:outline-[var(--color-saffron)]">
                    <span class="mt-1 block text-xs text-[var(--color-ink-muted)]">{{ __('install.password_help') }}</span>
                    @error('password')
                        <span class="mt-1 block text-sm text-[var(--color-danger)]">{{ $message }}</span>
                    @enderror
                </label>

                <label class="block">
                    <span class="text-sm font-semibold">{{ __('install.password_confirmation') }}</span>
                    <input type="password" name="password_confirmation" required autocomplete="new-password" class="mt-1 block w-full rounded-[3px] border border-[var(--color-line)] bg-[var(--color-paper)] px-3 py-2 text-sm focus-visible:outline-2 focus-visible:outline-[var(--color-saffron)]">
                </label>
            </fieldset>

            <button type="submit" class="w-full rounded-[3px] bg-[#8F6419] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#9A6C1C] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--color-saffron)] dark:bg-[var(--color-saffron)] dark:text-[#141E1D] dark:hover:bg-[#DFC07C]">{{ __('install.submit') }}</button>
        </form>
    </div>
</main>
</body>
</html>
