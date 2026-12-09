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
        $seo ??= app(\App\Services\SeoService::class)->forQuoteConfirmation();
        $jsonLd ??= [app(\App\Services\SeoService::class)->organizationJsonLd()];
    @endphp

    <x-public.seo :page="$seo" />

    @foreach ($jsonLd as $block)
        <script type="application/ld+json">{!! json_encode($block, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) !!}</script>
    @endforeach

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700;1,9..40,400&family=Fraunces:opsz,wght@9..144,600;9..144,700&display=swap" rel="stylesheet">

    @livewireScriptConfig
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="flex min-h-screen flex-col">
    <x-public.header :show-gallery-nav="$showGalleryNav ?? false" />

    <main id="main-content" class="flex-1" tabindex="-1">
        {{ $slot }}
    </main>

    <x-public.footer :show-gallery-nav="$showGalleryNav ?? false" />

    <x-public.cookie-consent />
    <x-public.toast-boot />
</body>
</html>
