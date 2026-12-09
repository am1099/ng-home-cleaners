@php
    $tone = $tone ?? 'light';
    $idPrefix = $idPrefix ?? 'quote';
    $columns = (int) ($columns ?? 1);
    $onDark = $tone === 'dark';
    $labelClass = $onDark
        ? 'text-xs font-semibold text-white/80'
        : 'text-xs font-semibold text-ink';
    $errorClass = $onDark ? 'mt-1 text-xs text-red-200' : 'mt-1 text-xs text-red-700';
@endphp

<div @class(['grid gap-3', 'grid-cols-2' => $columns === 2, 'grid-cols-1' => $columns !== 2])>
    <div class="min-w-0">
        <label class="{{ $labelClass }}" for="{{ $idPrefix }}-full-name">
            Full name
            <span class="sr-only">(required)</span>
        </label>
        <input
            id="{{ $idPrefix }}-full-name"
            type="text"
            wire:model.blur="fullName"
            autocomplete="name"
            required
            aria-required="true"
            class="ng-field"
            @error('fullName') aria-invalid="true" aria-describedby="{{ $idPrefix }}-full-name-error" @enderror
        >
        @error('fullName')
            <p id="{{ $idPrefix }}-full-name-error" class="{{ $errorClass }}" role="alert">{{ $message }}</p>
        @enderror
    </div>
    <div class="min-w-0">
        <label class="{{ $labelClass }}" for="{{ $idPrefix }}-mobile">
            Mobile
            <span class="sr-only">(required)</span>
        </label>
        <input
            id="{{ $idPrefix }}-mobile"
            type="tel"
            wire:model.blur="phone"
            autocomplete="tel"
            inputmode="tel"
            required
            aria-required="true"
            placeholder="07123 456789"
            class="ng-field"
            @error('phone') aria-invalid="true" aria-describedby="{{ $idPrefix }}-mobile-error" @enderror
        >
        @error('phone')
            <p id="{{ $idPrefix }}-mobile-error" class="{{ $errorClass }}" role="alert">{{ $message }}</p>
        @enderror
    </div>
</div>
