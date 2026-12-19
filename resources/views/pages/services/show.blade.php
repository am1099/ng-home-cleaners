@extends('layouts.public')

@section('content')
    <x-public.page-hero
        :eyebrow="$service->name ?: 'Cleaning service'"
        :title="$service->pageHeading()"
        :subtitle="$service->short_description"
        :image="$service->heroImageUrl()"
        :image-alt="$service->name.' by NG Home Cleaners in Nottingham'"
    >
        <div class="flex flex-wrap gap-3">
            <x-public.estimate-cta :label="$service->cta_label ?: 'Get a free estimate'" size="lg" />
            <x-public.whatsapp-cta size="lg" />
        </div>
        @php $heroOnDark = filled($service->heroImageUrl()); @endphp
        @if ($settings->show_google_reviews && filled($settings->google_business_url))
            <p class="mt-4">
                <a
                    href="{{ $settings->google_business_url }}"
                    class="{{ $heroOnDark ? 'text-sm font-semibold text-white underline decoration-white/40 underline-offset-4 hover:decoration-white' : 'ng-link text-sm' }}"
                    target="_blank"
                    rel="noopener noreferrer"
                >5 star reviews</a>
            </p>
        @endif
        @php
            $trustItems = array_values(array_filter([
                $settings->show_dbs_statement && filled($settings->dbs_statement) ? $settings->dbs_statement : null,
                $settings->show_insurance_statement && (filled($settings->insurance_amount) || filled($settings->insurance_statement))
                    ? trim(($settings->insurance_amount ? $settings->insurance_amount.' insured. ' : '').($settings->insurance_statement ?? ''))
                    : null,
                filled($settings->guarantee_statement) ? $settings->guarantee_statement : null,
            ]));
        @endphp
        @if ($trustItems !== [])
            <ul class="mt-6 grid gap-3 sm:grid-cols-3">
                @foreach ($trustItems as $trustItem)
                    <li class="flex items-start gap-2 text-sm leading-snug {{ $heroOnDark ? 'text-white' : 'text-ink' }}">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="mt-0.5 size-4 shrink-0 {{ $heroOnDark ? 'text-brand-100' : 'text-brand-700' }}" aria-hidden="true"><path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 0 1 .143 1.052l-8 10.5a.75.75 0 0 1-1.127.075l-4.5-4.5a.75.75 0 0 1 1.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 0 1 1.05-.143Z" clip-rule="evenodd"/></svg>
                        <span>{{ $trustItem }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-public.page-hero>

    @if ($service->full_description)
        <x-public.section variant="sunken" spacing="follow">
            <x-public.container>
                <div class="max-w-3xl py-8 lg:py-10">
                    <p class="text-lg leading-relaxed text-ink-muted">{{ $service->full_description }}</p>
                </div>
            </x-public.container>
        </x-public.section>
    @endif

    <x-public.section>
        <x-public.container>
            <div>
                <h2 class="ng-display text-2xl">What is included</h2>
                @if ($service->inclusions->isNotEmpty())
                    <ul class="mt-5 grid gap-x-8 gap-y-2.5 sm:grid-cols-2">
                        @foreach ($service->inclusions as $inclusion)
                            <li class="flex gap-3 text-sm leading-relaxed text-ink">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="mt-0.5 size-5 shrink-0 text-brand-600" aria-hidden="true"><path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.857-9.809a.75.75 0 0 0-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 1 0-1.06 1.061l2.5 2.5a.75.75 0 0 0 1.137-.089l4-5.5Z" clip-rule="evenodd"/></svg>
                                {{ $inclusion->content }}
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="mt-5 text-sm text-ink-muted">Ask us what is included for your property when you request an estimate.</p>
                @endif
                @if ($service->slug === 'deep-clean')
                    <p class="mt-6 flex items-start gap-3 text-sm font-semibold leading-relaxed text-ink">
                        <span class="text-brand-700" aria-hidden="true">&#10003;</span>
                        <span>Not happy? Tell us within 48 hours and we'll re-clean free</span>
                    </p>
                @endif
                @if ($reviews->isNotEmpty())
                    <div class="mt-10">
                        <h3 class="ng-display text-xl">What customers say</h3>
                        <div class="mt-5 grid items-start gap-4 md:grid-cols-2 xl:grid-cols-3">
                            @foreach ($reviews as $review)
                                <x-public.testimonial-card :testimonial="$review" wire:key="service-review-{{ $review->id }}" />
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>

            <div class="mt-12">
                <h2 class="ng-display text-2xl">What is not included</h2>
                @if ($service->exclusions->isNotEmpty())
                    <x-public.exclusion-list :exclusions="$service->exclusions" class="mt-8" />
                @else
                    <p class="mt-8 text-sm text-ink-muted">We will confirm anything outside the standard checklist before we start.</p>
                @endif
            </div>
        </x-public.container>
    </x-public.section>

    @if ($service->addons->isNotEmpty())
        <x-public.section variant="sunken">
            <x-public.container narrow>
                <x-public.heading eyebrow="Optional extras" title="Add-ons priced separately" subtitle="Each extra uses one price from our system. What you see is what we calculate." />
                <ul class="mt-8 space-y-3">
                    @foreach ($service->addons as $addon)
                        <li class="flex flex-wrap items-start justify-between gap-3 rounded-[var(--radius-md)] border border-border bg-surface-card px-4 py-3">
                            <div>
                                <p class="font-semibold text-ink">{{ $addon->label }}</p>
                                @if ($addon->description)
                                    <p class="mt-1 text-sm text-ink-muted">{{ $addon->description }}</p>
                                @endif
                            </div>
                            <p class="font-semibold text-brand-800">{{ $addon->formattedPrice() }}</p>
                        </li>
                    @endforeach
                </ul>
            </x-public.container>
        </x-public.section>
    @endif

    @php $howItWorks = array_slice($settings->how_it_works_steps ?? [], 0, 3); @endphp
    @if ($howItWorks !== [])
        <x-public.section variant="sunken">
            <x-public.container>
                <x-public.heading eyebrow="How it works" title="From enquiry to a booked clean" align="center" class="mx-auto" />
                <ol class="mx-auto mt-10 grid max-w-5xl gap-6 sm:grid-cols-3">
                    @foreach ($howItWorks as $index => $step)
                        <li class="rounded-[var(--radius-card)] border border-border bg-surface-card p-6">
                            <p class="text-sm font-semibold text-brand-700">{{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}</p>
                            <h3 class="ng-display mt-3 text-xl">{{ $step['title'] ?? '' }}</h3>
                            <p class="mt-2 text-sm leading-relaxed text-ink-muted">{{ $step['body'] ?? '' }}</p>
                        </li>
                    @endforeach
                </ol>
            </x-public.container>
        </x-public.section>
    @endif

    @if (isset($recentWorks) && $recentWorks->isNotEmpty())
        <x-public.recent-work :items="$recentWorks" />
    @endif

    @if ($service->faqs->isNotEmpty())
        <x-public.section>
            <x-public.container narrow>
                <x-public.heading title="Questions about {{ strtolower($service->name) }}" />
                <div class="mt-8">
                    <x-public.faq-list :faqs="$service->faqs" />
                </div>
            </x-public.container>
        </x-public.section>
    @endif

    @if ($service->serviceAreas->isNotEmpty())
        <x-public.section variant="sunken">
            <x-public.container>
                <x-public.heading
                    title="Where we offer {{ strtolower($service->name) }}"
                    subtitle="We stay within Nottingham and nearby districts so we can keep appointments on time."
                />
                <ul class="mt-6 flex flex-wrap gap-2">
                    @foreach ($service->serviceAreas as $area)
                        <li>
                            <a href="{{ route('areas.service', [$area, $service]) }}" class="inline-flex rounded-[var(--radius-pill)] border border-border bg-surface-card px-4 py-2 text-sm font-semibold text-brand-800 hover:bg-brand-50">
                                {{ $area->name }}
                            </a>
                        </li>
                    @endforeach
                </ul>
                <p class="mt-6 text-sm text-ink-muted">
                    <a href="{{ route('areas') }}" class="ng-link">See all areas we cover</a>
                    or
                    <a href="{{ route('services') }}" class="ng-link">browse other services</a>.
                </p>
            </x-public.container>
        </x-public.section>
    @endif

    <x-public.final-cta
        title="Get your fixed price in writing"
        subtitle="Tell us about your home and we'll send you a fixed price. Nothing is booked until you say yes."
    />
@endsection

@push('scripts')
    @isset($analyticsEvent)
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                window.ngTrack && window.ngTrack(@json($analyticsEvent), @json($analyticsPayload ?? []));
            });
        </script>
    @endisset
@endpush
