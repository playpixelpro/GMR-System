@props(['action'])

@php($turnstileService = app(\App\Services\TurnstileService::class))

@if ($turnstileService->isActive())
    @once
        @push('head')
            <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
        @endpush
    @endonce

    <div class="flex justify-center">
        <div
            class="cf-turnstile"
            data-sitekey="{{ $turnstileService->siteKey() }}"
            data-action="{{ $action }}"
            data-theme="light"
        ></div>
    </div>
@endif
