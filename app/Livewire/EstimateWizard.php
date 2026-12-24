<?php

namespace App\Livewire;

use App\Actions\DispatchQuoteRequestNotifications;
use App\Data\WizardSubmissionData;
use App\Enums\AccessOption;
use App\Enums\ArrivalWindow;
use App\Enums\CleaningFrequency;
use App\Enums\ConditionFlag;
use App\Enums\ExtraRoomType;
use App\Enums\ParkingOption;
use App\Enums\PropertyStatus;
use App\Enums\PropertyType;
use App\Enums\QuoteRequestSource;
use App\Livewire\Concerns\FlashesToasts;
use App\Models\Addon;
use App\Models\GalleryItem;
use App\Models\PricingSetting;
use App\Models\QuoteRequest;
use App\Models\Service;
use App\Models\ServiceInclusion;
use App\Models\SiteSetting;
use App\Models\Testimonial;
use App\Pricing\AddonPriceFormatter;
use App\Pricing\Data\CalculationResult;
use App\Pricing\Data\EstimateInput;
use App\Pricing\EstimateInputFactory;
use App\Pricing\Money;
use App\Pricing\PricingEngine;
use App\Pricing\RegularCleanGuidePrice;
use App\Rules\NotAnEmailAddress;
use App\Rules\NotAPhoneNumber;
use App\Rules\UkNgPostcode;
use App\Rules\UkPhoneNumber;
use App\Services\QuoteRequestService;
use App\Services\SeoService;
use App\Support\Analytics\Analytics;
use App\Support\Media;
use App\Support\Toast;
use App\Support\UkContactNormalizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

#[Layout('layouts.quote')]
class EstimateWizard extends Component
{
    use FlashesToasts;
    use WithFileUploads;

    /** @var list<TemporaryUploadedFile|null> */
    public array $propertyPhotos = [];

    public ?int $serviceId = null;

    public ?string $frequency = 'one_off';

    public ?string $propertyType = 'house';

    public int $bedrooms = 1;

    public bool $splitLevelFlat = false;

    public int $floors = 2;

    public int $bathrooms = 1;

    public int $wcs = 0;

    public int $kitchens = 1;

    public int $receptionRooms = 1;

    /** @var list<string> */
    public array $extraRooms = [];

    public ?string $propertyStatus = null;

    /** @var list<string> */
    public array $conditionFlags = [];

    public string $conditionNotes = '';

    /** @var list<int> */
    public array $addonIds = [];

    public ?string $preferredDate = null;

    public ?string $arrivalWindow = 'flexible';

    public string $fullName = '';

    public string $firstName = '';

    public string $lastName = '';

    public string $phone = '';

    public string $email = '';

    public string $postcode = '';

    public string $addressLine1 = '';

    public string $addressLine2 = '';

    public string $city = 'Nottingham';

    public string $parkingNotes = '';

    public string $parkingOther = '';

    public string $accessNotes = '';

    public string $accessOther = '';

    public bool $extrasOpen = true;

    public bool $inclusionsOpen = false;

    /** Short price form. The detailed route keeps the full estimate form. */
    public bool $detailed = false;

    public bool $submitting = false;

    public ?string $savedReference = null;

    public ?string $whatsappNotice = null;

    public ?string $whatsappFallbackUrl = null;

    /** Honeypot — must remain empty. */
    public string $website = '';

    public function mount(): void
    {
        $services = $this->services;

        if ($services->isEmpty()) {
            return;
        }

        $requested = request()->query('service');
        $match = $requested
            ? $services->firstWhere('slug', $requested)
            : null;

        $this->detailed = request()->routeIs('quote.detailed');
        $this->extrasOpen = $this->detailed;

        $this->serviceId = ($match ?? $services->first())->id;
        $this->applyPropertyDefaults();

        $this->js(Analytics::scriptCall(Analytics::QUOTE_STARTED, [
            'service' => $this->selectedService()?->slug,
        ]));
    }

    public function updatedServiceId(): void
    {
        $this->forgetEstimateCaches();
        unset($this->availableAddons);
        unset($this->quoteTestimonials);

        $this->addonIds = [];
        $this->frequency = $this->selectedService()?->isRegularClean()
            ? CleaningFrequency::OneOff->value
            : null;
        $this->propertyStatus = null;
    }

    public function updatedFrequency(): void
    {
        if (! $this->selectedService()?->isRegularClean()) {
            $this->frequency = null;
        }

        $this->forgetEstimateCaches();
    }

    public function updatedPropertyType(): void
    {
        $this->splitLevelFlat = false;
        $this->applyPropertyDefaults();
        $this->forgetEstimateCaches();
    }

    public function updatedSplitLevelFlat(bool $value): void
    {
        if ($value && $this->propertyType === PropertyType::Flat->value) {
            $this->floors = max($this->floors, 2);
        }

        $this->forgetEstimateCaches();
    }

    public function adjustQuantity(string $field, int $delta): void
    {
        $limits = [
            'bedrooms' => [0, 5],
            'floors' => [1, 5],
            'bathrooms' => [1, 6],
            'wcs' => [0, 4],
            'kitchens' => [1, 3],
            'receptionRooms' => [0, 6],
        ];

        if (! isset($limits[$field])) {
            return;
        }

        [$min, $max] = $limits[$field];
        $this->{$field} = max($min, min($max, (int) $this->{$field} + $delta));
        $this->forgetEstimateCaches();
    }

    public function updatedBedrooms(): void
    {
        $this->forgetEstimateCaches();
    }

    public function updatedFloors(): void
    {
        $this->forgetEstimateCaches();
    }

    public function updatedBathrooms(): void
    {
        $this->forgetEstimateCaches();
    }

    public function updatedWcs(): void
    {
        $this->forgetEstimateCaches();
    }

    public function updatedKitchens(): void
    {
        $this->forgetEstimateCaches();
    }

    public function updatedReceptionRooms(): void
    {
        $this->forgetEstimateCaches();
    }

    public function updatedExtraRooms(): void
    {
        $this->forgetEstimateCaches();
    }

    public function updatedPropertyStatus(): void
    {
        $this->forgetEstimateCaches();
    }

    public function updatedConditionFlags(): void
    {
        $this->forgetEstimateCaches();
    }

    public function updatedAddonIds(): void
    {
        $this->addonIds = array_values(array_map('intval', $this->addonIds));
        $this->extrasOpen = true;
        $this->forgetEstimateCaches();
    }

    public function toggleExtras(): void
    {
        $this->extrasOpen = ! $this->extrasOpen;
    }

    public function toggleAddon(int $addonId): void
    {
        $ids = array_map('intval', $this->addonIds);

        if (in_array($addonId, $ids, true)) {
            $this->addonIds = array_values(array_filter($ids, fn (int $id): bool => $id !== $addonId));
        } else {
            $ids[] = $addonId;
            $this->addonIds = array_values($ids);
        }

        $this->forgetEstimateCaches();
    }

    public function updatedDetailed(): void
    {
        $this->forgetEstimateCaches();
    }

    #[Computed]
    public function services(): Collection
    {
        return Service::query()
            ->active()
            ->select([
                'id',
                'name',
                'slug',
                'card_title',
                'estimate_description',
                'equipment_note',
                'guide_duration_base_hours',
                'guide_duration_extra_bedroom_hours',
                'guide_duration_extra_bathroom_hours',
                'is_active',
                'quoted_on_whatsapp',
                'sort_order',
            ])
            ->orderBy('sort_order')
            ->get();
    }

    #[Computed]
    public function selectedService(): ?Service
    {
        if ($this->serviceId === null) {
            return null;
        }

        return $this->services->firstWhere('id', $this->serviceId);
    }

    #[Computed]
    public function visibleSections(): array
    {
        if (! $this->detailed) {
            $sections = ['clean', 'home'];

            if (! $this->selectedService()?->requiresManualQuote()) {
                $sections[] = 'extras';
            }

            $sections[] = 'lead';

            return $sections;
        }

        if ($this->selectedService()?->requiresManualQuote()) {
            return ['clean', 'property', 'when', 'details'];
        }

        return ['clean', 'property', 'rooms', 'condition', 'extras', 'when', 'details'];
    }

    #[Computed]
    public function siteSettings(): SiteSetting
    {
        return SiteSetting::instance();
    }

    /**
     * @return Collection<int, ServiceInclusion>
     */
    #[Computed]
    public function inclusions(): Collection
    {
        $service = $this->selectedService();

        if (! $service) {
            return collect();
        }

        return $service->inclusions()->orderBy('sort_order')->get();
    }

    public function priceFigure(): ?string
    {
        $calculation = $this->calculation;

        if (! $calculation?->isNumericEstimate || $calculation->finalSinglePricePence === null) {
            return null;
        }

        return Money::formatPence($calculation->finalSinglePricePence);
    }

    public function homeSummary(): string
    {
        $beds = $this->bedrooms === 0 ? 'Studio' : $this->bedrooms.' bed';

        return $beds.' · '.$this->bathrooms.' bath';
    }

    /**
     * Display-only visit length from the service's admin hours. Does not change the guide price.
     */
    public function guideDurationLabel(): ?string
    {
        return $this->selectedService()?->guideDurationLabel($this->bedrooms, $this->bathrooms);
    }

    #[Computed]
    public function availableAddons(): Collection
    {
        $service = $this->selectedService();

        if (! $service || $service->requiresManualQuote()) {
            return collect();
        }

        return $service->addons()->active()->orderBy('sort_order')->get();
    }

    /**
     * @return Collection<int, Testimonial>
     */
    #[Computed]
    public function quoteTestimonials(): Collection
    {
        return Testimonial::query()
            ->publishedForProduction()
            ->orderBy('sort_order')
            ->limit(3)
            ->get();
    }

    /**
     * Published gallery photos for the quote-page recent-work strip.
     *
     * @return list<array{src: string, alt: string, caption: string}>
     */
    #[Computed]
    public function quoteGalleryPhotos(): array
    {
        return GalleryItem::query()
            ->published()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(function (GalleryItem $item): ?array {
                $src = Media::url($item->image_path);

                if (! filled($src)) {
                    return null;
                }

                return [
                    'src' => $src,
                    'alt' => filled($item->alt_text) ? $item->alt_text : '',
                    'caption' => filled($item->caption) ? $item->caption : '',
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    public function regularCleanFromPrice(): ?string
    {
        return app(RegularCleanGuidePrice::class)->formatted();
    }

    public function frequencyLabel(): ?string
    {
        if (! $this->selectedService()?->isRegularClean() || ! $this->frequency) {
            return null;
        }

        return CleaningFrequency::tryFrom($this->frequency)?->label();
    }

    /**
     * Percentage badge for a frequency option (e.g. "10% off").
     * Uses the CRM-configured schedule discount only — never invents percentages.
     */
    public function frequencyDiscountBadge(CleaningFrequency $frequency): ?string
    {
        $percent = $this->configuredFrequencyDiscountPercent($frequency);

        if ($percent === null) {
            return null;
        }

        $label = rtrim(rtrim(number_format($percent, 2, '.', ''), '0'), '.');

        return $label.'% off';
    }

    public function selectedFrequencyDiscountBadge(): ?string
    {
        $frequency = CleaningFrequency::tryFrom($this->frequency ?? '');

        return $frequency ? $this->frequencyDiscountBadge($frequency) : null;
    }

    protected function configuredFrequencyDiscountPercent(CleaningFrequency $frequency): ?float
    {
        $settings = PricingSetting::instance();

        $percent = match ($frequency) {
            CleaningFrequency::Weekly => (float) $settings->weekly_discount_percent,
            CleaningFrequency::Fortnightly => (float) $settings->fortnightly_discount_percent,
            CleaningFrequency::Monthly => (float) $settings->monthly_discount_percent,
            CleaningFrequency::OneOff => 0.0,
        };

        return $percent > 0 ? $percent : null;
    }

    #[Computed]
    public function estimateInput(): ?EstimateInput
    {
        $service = $this->selectedService();

        if (! $service || $this->bedrooms < 0) {
            return null;
        }

        $propertyType = PropertyType::tryFrom($this->propertyType ?? '');

        if (! $propertyType) {
            return null;
        }

        return EstimateInputFactory::make(
            service: $service,
            propertyType: $propertyType,
            bedrooms: $this->bedrooms,
            bathrooms: $this->bathrooms,
            wcs: $this->wcs,
            kitchens: $this->kitchens,
            receptionRooms: $this->receptionRooms,
            floors: $this->floors,
            extraRoomSlugs: $this->extraRooms,
            frequency: $this->frequency ? CleaningFrequency::tryFrom($this->frequency) : null,
            propertyStatus: $this->propertyStatus ? PropertyStatus::tryFrom($this->propertyStatus) : null,
            conditionFlagValues: $this->conditionFlags,
            addonIds: $this->addonIds,
            postcode: $this->postcode,
            preferredDate: $this->preferredDate,
            conditionNotes: $this->conditionNotes,
            parkingNotes: $this->resolvedParkingNotes(),
            accessNotes: $this->resolvedAccessNotes(),
            arrivalWindow: $this->arrivalWindow ? ArrivalWindow::tryFrom($this->arrivalWindow) : null,
        );
    }

    #[Computed]
    public function calculation(): ?CalculationResult
    {
        $input = $this->estimateInput;

        if (! $input) {
            return null;
        }

        try {
            return app(PricingEngine::class)->calculate($input);
        } catch (\Throwable) {
            return null;
        }
    }

    public function addonDisplayLabel(Addon $addon): string
    {
        return app(AddonPriceFormatter::class)->displayLabel($addon, $this->estimateInput);
    }

    public function submit(): void
    {
        if ($this->submitting) {
            return;
        }

        if ($this->isHoneypotTriggered()) {
            $this->redirect(route('home'), navigate: true);

            return;
        }

        if ($this->savedReference) {
            $this->redirect(route('quote.confirmation', $this->savedReference), navigate: true);

            return;
        }

        $this->ensureWithinQuoteRateLimit();

        $this->submitting = true;

        try {
            $this->validateAllSections();

            $quoteRequest = $this->persistLead(QuoteRequestSource::Web);

            $this->savedReference = $quoteRequest->reference;

            app(DispatchQuoteRequestNotifications::class)->handle($quoteRequest);

            $this->js(Analytics::scriptCall(Analytics::QUOTE_COMPLETED, [
                'reference' => $quoteRequest->reference,
                'channel' => 'web',
            ]));

            Toast::success('Request received', 'We\'ll be in touch shortly.');

            $this->redirect(route('quote.confirmation', $quoteRequest->reference));
        } catch (ValidationException $exception) {
            $this->toastFromValidation(
                $exception,
                submitTitle: 'Could not send request',
            );
            $this->dispatch('estimate-validation-failed');

            throw $exception;
        } catch (\Throwable $exception) {
            report($exception);

            $message = 'We could not send your estimate request just now. Please try again, or contact us by phone or WhatsApp.';
            $this->toastError('Could not send request', $message);

            throw ValidationException::withMessages([
                'submit' => $message,
            ]);
        } finally {
            $this->submitting = false;
        }
    }

    public function submitViaWhatsApp(): void
    {
        if ($this->submitting) {
            return;
        }

        if ($this->isHoneypotTriggered()) {
            $this->flashWhatsAppToast();

            return;
        }

        $this->ensureWithinQuoteRateLimit();

        $this->submitting = true;

        try {
            if ($this->savedReference) {
                $quoteRequest = QuoteRequest::query()
                    ->where('reference', $this->savedReference)
                    ->firstOrFail();

                $this->openWhatsAppFor($quoteRequest);

                return;
            }

            $this->validateAllSections();

            $quoteRequest = $this->persistLead(QuoteRequestSource::Whatsapp, whatsappInitiated: true);

            $this->savedReference = $quoteRequest->reference;

            app(DispatchQuoteRequestNotifications::class)->handle($quoteRequest);

            $this->js(Analytics::scriptCall(Analytics::QUOTE_COMPLETED, [
                'reference' => $quoteRequest->reference,
                'channel' => 'whatsapp',
            ]));

            $this->openWhatsAppFor($quoteRequest, trackLead: true);
        } catch (ValidationException $exception) {
            $this->toastFromValidation(
                $exception,
                submitTitle: 'Could not send request',
            );
            $this->dispatch('estimate-validation-failed');

            throw $exception;
        } catch (\Throwable $exception) {
            report($exception);

            $message = 'We could not save your request just now. Please try again, or message us on WhatsApp directly.';
            $this->toastError('Could not send request', $message);

            throw ValidationException::withMessages([
                'submit' => $message,
            ]);
        } finally {
            $this->submitting = false;
        }
    }

    protected function persistLead(QuoteRequestSource $source, bool $whatsappInitiated = false): QuoteRequest
    {
        $quoteRequest = app(QuoteRequestService::class)->createFromWizard(
            WizardSubmissionData::fromWizard($this),
            $source,
            $whatsappInitiated,
        );

        $photos = $this->resolvedPropertyPhotos();

        if ($photos !== []) {
            app(QuoteRequestService::class)->storePropertyPhotos($quoteRequest, $photos);
            $quoteRequest->refresh();

            $this->js(Analytics::scriptCall(Analytics::QUOTE_PHOTOS_ADDED, [
                'reference' => $quoteRequest->reference,
                'count' => count($quoteRequest->property_photo_paths ?? []),
            ]));
        }

        return $quoteRequest;
    }

    /**
     * @return list<TemporaryUploadedFile|UploadedFile>
     */
    protected function resolvedPropertyPhotos(): array
    {
        return array_values(array_filter(
            $this->propertyPhotos,
            fn ($file) => $file instanceof TemporaryUploadedFile || $file instanceof UploadedFile,
        ));
    }

    protected function isHoneypotTriggered(): bool
    {
        return filled($this->website);
    }

    protected function validateAllSections(): void
    {
        if (! $this->selectedService()?->isRegularClean()) {
            $this->frequency = null;
        } elseif (! CleaningFrequency::tryFrom($this->frequency ?? '')) {
            $this->frequency = CleaningFrequency::OneOff->value;
        }

        $rules = [];

        foreach ($this->visibleSections() as $sectionKey) {
            $rules = array_merge($rules, $this->rulesForSection($sectionKey));
        }

        $this->validate($rules, [
            'fullName.required' => 'Enter your full name.',
            'phone.required' => 'Enter your mobile number.',
        ]);

        $this->applyShortFormName();

        if (filled($this->phone)) {
            $this->phone = UkContactNormalizer::formatPhoneDisplay($this->phone);
        }

        if (filled($this->email)) {
            $this->email = UkContactNormalizer::normalizeEmail($this->email);
        }

        if (filled($this->postcode)) {
            $this->postcode = UkContactNormalizer::normalizePostcode($this->postcode);
        }
    }

    protected function openWhatsAppFor(QuoteRequest $quoteRequest, bool $trackLead = false): void
    {
        $url = app(QuoteRequestService::class)->whatsappUrl($quoteRequest);

        $this->whatsappFallbackUrl = $url;
        $this->flashWhatsAppToast();
        $this->dispatch(
            'open-whatsapp',
            url: $url,
            transactionId: $trackLead ? $quoteRequest->reference : null,
            phoneNumber: $trackLead ? UkContactNormalizer::toE164($quoteRequest->phone ?? '') : null,
        );
    }

    protected function applyShortFormName(): void
    {
        if ($this->detailed) {
            return;
        }

        $name = trim((string) preg_replace('/\s+/u', ' ', $this->fullName));

        if ($name === '') {
            $this->firstName = '';
            $this->lastName = '';

            return;
        }

        $parts = explode(' ', $name, 2);
        $this->firstName = $parts[0];
        $this->lastName = $parts[1] ?? '';
    }

    protected function flashWhatsAppToast(): void
    {
        $this->whatsappNotice = 'Thanks, we\'ve got your details.';
        $this->toastSuccess('Request saved', 'Thanks, we\'ve got your details.');
    }

    protected function ensureWithinQuoteRateLimit(): void
    {
        $key = 'quote-submit:'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $message = 'Too many estimate requests from this connection. Please wait a few minutes and try again.';
            $this->toastError('Could not send request', $message);

            throw ValidationException::withMessages([
                'submit' => $message,
            ]);
        }

        RateLimiter::hit($key, 60);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rulesForSection(string $sectionKey): array
    {
        return match ($sectionKey) {
            'clean' => [
                'serviceId' => [
                    'required',
                    'integer',
                    Rule::in($this->services->pluck('id')->all()),
                ],
                'frequency' => [
                    Rule::requiredIf(fn () => (bool) $this->selectedService()?->isRegularClean()),
                    'nullable',
                    Rule::in(array_column(CleaningFrequency::cases(), 'value')),
                ],
            ],
            'property' => [
                'propertyType' => ['required', Rule::in(array_column(PropertyType::cases(), 'value'))],
                'bedrooms' => ['required', 'integer', 'min:0', 'max:5'],
                'floors' => [
                    'required',
                    'integer',
                    'min:1',
                    'max:5',
                    Rule::when(
                        $this->propertyType === PropertyType::Flat->value && ! $this->splitLevelFlat,
                        ['in:1'],
                    ),
                    Rule::when(
                        $this->propertyType === PropertyType::Flat->value && $this->splitLevelFlat,
                        ['min:2'],
                    ),
                ],
                'splitLevelFlat' => ['boolean'],
            ],
            'rooms' => [
                'bathrooms' => ['required', 'integer', 'min:1', 'max:6'],
                'wcs' => ['required', 'integer', 'min:0', 'max:4'],
                'kitchens' => ['required', 'integer', 'min:1', 'max:3'],
                'receptionRooms' => ['required', 'integer', 'min:0', 'max:6'],
                'extraRooms' => ['array'],
                'extraRooms.*' => [Rule::in(array_column(ExtraRoomType::cases(), 'value'))],
            ],
            'condition' => [
                'propertyStatus' => [
                    Rule::requiredIf(fn () => $this->selectedService()?->appliesPropertyStatusMultipliers()),
                    'nullable',
                    Rule::in(array_column(PropertyStatus::cases(), 'value')),
                ],
                'conditionFlags' => ['array'],
                'conditionFlags.*' => [Rule::in(array_column(ConditionFlag::cases(), 'value'))],
                'conditionNotes' => ['nullable', 'string', 'max:2000'],
            ],
            'extras' => [
                'addonIds' => ['array'],
                'addonIds.*' => [
                    'integer',
                    Rule::in($this->availableAddons->pluck('id')->all()),
                ],
            ],
            'home' => [
                'bedrooms' => ['required', 'integer', 'min:0', 'max:5'],
                'bathrooms' => ['required', 'integer', 'min:1', 'max:6'],
            ],
            'lead' => [
                'fullName' => ['required', 'string', 'max:120'],
                'phone' => ['required', 'string', 'max:30', new UkPhoneNumber, new NotAnEmailAddress],
            ],
            'contact' => [
                'firstName' => ['required', 'string', 'max:120'],
                'phone' => ['nullable', 'string', 'max:30', new UkPhoneNumber, new NotAnEmailAddress],
                'postcode' => ['required', 'string', 'max:10', new UkNgPostcode],
            ],
            'when' => [
                'preferredDate' => ['required', 'date', 'after_or_equal:today'],
                'arrivalWindow' => ['required', Rule::in(array_column(ArrivalWindow::cases(), 'value'))],
            ],
            'details' => [
                'firstName' => ['required', 'string', 'max:100'],
                'lastName' => ['required', 'string', 'max:100'],
                'phone' => ['required', 'string', 'max:30', new UkPhoneNumber, new NotAnEmailAddress],
                'email' => ['required', 'email', 'max:255', new NotAPhoneNumber],
                'postcode' => ['required', 'string', 'max:10', new UkNgPostcode],
                'addressLine1' => ['required', 'string', 'max:255'],
                'addressLine2' => ['nullable', 'string', 'max:255'],
                'city' => ['required', 'string', 'max:100'],
                'parkingNotes' => ['nullable', 'string', 'max:500', Rule::in(['', ...ParkingOption::labels()])],
                'parkingOther' => ['nullable', 'string', 'max:400'],
                'accessNotes' => ['nullable', 'string', 'max:500', Rule::in(['', ...AccessOption::labels()])],
                'accessOther' => ['nullable', 'string', 'max:400'],
                'propertyPhotos' => ['nullable', 'array', 'max:8'],
                'propertyPhotos.*' => ['image', 'mimes:jpeg,jpg,png,webp', 'max:5120'],
            ],
            default => [],
        };
    }

    protected function applyPropertyDefaults(): void
    {
        $type = PropertyType::tryFrom($this->propertyType ?? '');

        if (! $type) {
            return;
        }

        $this->floors = $type->defaultFloors();
        $this->splitLevelFlat = false;
    }

    public function resolvedParkingNotes(): string
    {
        return $this->composeOptionalNote($this->parkingNotes, $this->parkingOther);
    }

    public function resolvedAccessNotes(): string
    {
        return $this->composeOptionalNote($this->accessNotes, $this->accessOther);
    }

    protected function composeOptionalNote(string $option, string $other): string
    {
        $option = trim($option);
        $other = trim($other);

        if ($option === ParkingOption::Other->label() || $option === AccessOption::Other->label()) {
            return $other !== '' ? 'Other: '.$other : $option;
        }

        return $option;
    }

    protected function forgetEstimateCaches(): void
    {
        unset($this->services);
        unset($this->selectedService);
        unset($this->visibleSections);
        unset($this->availableAddons);
        unset($this->estimateInput);
        unset($this->calculation);
        unset($this->inclusions);
        unset($this->quoteTestimonials);
        unset($this->quoteGalleryPhotos);
    }

    public function render()
    {
        $title = $this->detailed
            ? 'Get a free estimate'
            : app(SeoService::class)->forQuote()->title;

        return view('livewire.estimate-wizard')->title($title);
    }
}
