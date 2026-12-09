<!DOCTYPE html>
<html
    lang="en-GB"
    data-analytics-enabled="{{ config('analytics.enabled') ? '1' : '0' }}"
    data-analytics-driver="{{ config('analytics.driver') ?? '' }}"
    data-plausible-domain="{{ config('analytics.plausible.domain') ?? '' }}"
    data-plausible-src="{{ config('analytics.plausible.script_url') ?? '' }}"
    data-google-ads-whatsapp-send-to="{{ config('analytics.google_ads_whatsapp_send_to') ?? '' }}"
    data-google-ads-phone-send-to="{{ config('analytics.google_ads_phone_send_to') ?? '' }}"
    data-google-ads-lead-send-to="{{ config('analytics.google_ads_lead_send_to') ?? '' }}"
>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <x-public.google-ads />

    @php
        $seo ??= app(\App\Services\SeoService::class)->forQuote();
        $jsonLd ??= array_values(array_filter([
            app(\App\Services\SeoService::class)->organizationJsonLd(),
            app(\App\Services\SeoService::class)->breadcrumbJsonLd($seo->breadcrumbs),
        ]));
    @endphp

    <x-public.seo :page="$seo" />

    @foreach ($jsonLd as $block)
        <script type="application/ld+json">{!! json_encode($block, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) !!}</script>
    @endforeach

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preload" as="style" href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700;1,9..40,400&family=Fraunces:opsz,wght@9..144,600;9..144,700&display=swap">
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700;1,9..40,400&family=Fraunces:opsz,wght@9..144,600;9..144,700&display=swap" rel="stylesheet" media="print" onload="this.media='all'">
    <noscript>
        <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700;1,9..40,400&family=Fraunces:opsz,wght@9..144,600;9..144,700&display=swap" rel="stylesheet">
    </noscript>

    @livewireScriptConfig
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="ng-quote-page flex min-h-screen flex-col">
    <x-public.header :show-gallery-nav="$showGalleryNav ?? false" />

    <x-public.breadcrumbs :items="$seo->breadcrumbs" />

    <main id="main-content" class="flex-1" tabindex="-1">
        {{ $slot }}
    </main>

    <x-public.footer :show-gallery-nav="$showGalleryNav ?? false" />

    <x-public.cookie-consent offset-class="bottom-[calc(var(--ng-quote-bar-height)+env(safe-area-inset-bottom))] lg:bottom-6" />
    <x-public.toast-boot />
</body>
</html>
