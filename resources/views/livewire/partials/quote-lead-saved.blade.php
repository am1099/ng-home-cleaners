@php
    $tone = $tone ?? 'light';
    $onDark = $tone === 'dark';
@endphp

@if (filled($this->whatsappFallbackUrl))
    <div
        @class([
            'mt-4 rounded-xl px-4 py-3',
            'bg-white/10' => $onDark,
            'border border-border bg-brand-50' => ! $onDark,
            ($class ?? '') => filled($class ?? ''),
        ])
        role="status"
    >
        <p @class(['text-sm font-semibold', 'text-white' => $onDark, 'text-ink' => ! $onDark])>
            {{ $this->whatsappNotice }}
        </p>
        <a
            href="{{ $this->whatsappFallbackUrl }}"
            data-ng-ads-skip
            target="_blank"
            rel="noopener noreferrer"
            class="mt-3 inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-full bg-[#25D366] px-5 text-sm font-semibold text-white transition hover:bg-[#1ebe5d] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#25D366]"
        >
            Open WhatsApp
        </a>
    </div>
@endif
