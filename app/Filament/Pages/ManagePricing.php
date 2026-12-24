<?php

namespace App\Filament\Pages;

use App\Enums\ConditionFlag;
use App\Enums\PropertyType;
use App\Enums\RoomModifierType;
use App\Filament\Support\MoneyInput;
use App\Models\PricingBedroomRule;
use App\Models\PricingCondition;
use App\Models\PricingExtraRoom;
use App\Models\PricingSetting;
use App\Models\PricingStartingPrice;
use App\Models\Service;
use App\Pricing\PricingConfiguration;
use Filament\Actions\Action;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\CanUseDatabaseTransactions;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

class ManagePricing extends Page
{
    use CanUseDatabaseTransactions;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedCurrencyPound;

    protected static string|\UnitEnum|null $navigationGroup = 'Pricing';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Pricing';

    protected static ?string $slug = 'pricing';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    /** @var Collection<int, Service> */
    public Collection $services;

    public function mount(): void
    {
        $this->services = Service::query()
            ->orderBy('sort_order')
            ->get();

        $this->form->fill($this->loadFormState());
    }

    public function save(): void
    {
        try {
            $this->beginDatabaseTransaction();

            $data = $this->form->getState();
            $this->persistFormState($data);
            PricingConfiguration::forget();
            $this->services = Service::query()->orderBy('sort_order')->get();

            $this->commitDatabaseTransaction();
        } catch (Halt) {
            $this->rollBackDatabaseTransaction();

            return;
        }

        Notification::make()
            ->title('Pricing saved')
            ->success()
            ->send();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Placeholder::make('addons_note')
                    ->label('')
                    ->content(new HtmlString(
                        'Optional extras (ovens, wardrobes, etc.) are managed under <strong>Website → Add-ons</strong>. Those prices feed the estimator directly.'
                    )),
                Tabs::make('Pricing')
                    ->tabs([
                        Tab::make('Starting prices')
                            ->schema([
                                Tabs::make('Starting price services')
                                    ->vertical()
                                    ->persistTabInQueryString('starting-service')
                                    ->tabs($this->startingPriceTabs()),
                            ]),
                        Tab::make('Bedrooms')
                            ->schema([
                                Tabs::make('Bedroom services')
                                    ->vertical()
                                    ->persistTabInQueryString('bedroom-service')
                                    ->tabs($this->bedroomTabs()),
                            ]),
                        Tab::make('Extra rooms')
                            ->schema([
                                Tabs::make('Extra room services')
                                    ->vertical()
                                    ->persistTabInQueryString('extra-service')
                                    ->tabs($this->extraRoomTabs()),
                            ]),
                        Tab::make('Conditions')
                            ->schema([
                                Tabs::make('Condition services')
                                    ->vertical()
                                    ->persistTabInQueryString('condition-service')
                                    ->tabs($this->conditionTabs()),
                            ]),
                        Tab::make('Frequency')
                            ->schema([
                                Section::make('Regular clean discounts')
                                    ->description('Shown on the public regular-clean quote form as percentage badges (for example “10% off”). The guide price always comes from the pricing engine.')
                                    ->columns(3)
                                    ->schema([
                                        TextInput::make('weekly_discount_percent')
                                            ->label('Weekly')
                                            ->numeric()
                                            ->required()
                                            ->suffix('%'),
                                        TextInput::make('fortnightly_discount_percent')
                                            ->label('Fortnightly')
                                            ->numeric()
                                            ->required()
                                            ->suffix('%'),
                                        TextInput::make('monthly_discount_percent')
                                            ->label('Monthly')
                                            ->numeric()
                                            ->required()
                                            ->suffix('%'),
                                    ]),
                            ]),
                        Tab::make('Advanced')
                            ->schema([
                                Section::make('Advanced')
                                    ->description('Secondary settings. Most owners can leave these as they are.')
                                    ->collapsed()
                                    ->columns(2)
                                    ->schema([
                                        TextInput::make('included_floors_baseline')
                                            ->label('Floors included in starting price')
                                            ->numeric()
                                            ->minValue(1)
                                            ->required(),
                                        MoneyInput::make('rounding_step_pence', 'Round guide estimates to'),
                                        MoneyInput::make('regular_min_pence', 'Regular clean minimum “from” price'),
                                        TextInput::make('empty_percent')
                                            ->label('Empty property adjustment')
                                            ->numeric()
                                            ->required()
                                            ->suffix('%')
                                            ->helperText('Use a negative number for a discount, e.g. −8.'),
                                        TextInput::make('furnished_percent')
                                            ->label('Fully furnished adjustment')
                                            ->numeric()
                                            ->required()
                                            ->suffix('%')
                                            ->helperText('e.g. 5 means +5%. Part furnished stays at 0%.'),
                                    ]),
                            ]),
                    ])
                    ->columnSpanFull(),
            ])
            ->statePath('data');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')
                            ->label('Save pricing')
                            ->icon(Heroicon::OutlinedCheck)
                            ->submit('save'),
                    ]),
                ]),
        ]);
    }

    public function getTitle(): string|Htmlable
    {
        return 'Pricing';
    }

    /**
     * @return list<Tab>
     */
    private function startingPriceTabs(): array
    {
        $tabs = [];

        foreach ($this->services as $service) {
            $fields = [$this->quotedOnWhatsAppToggle($service)];
            foreach ([PropertyType::Flat, PropertyType::House, PropertyType::Bungalow] as $type) {
                $key = $service->id.'_'.$type->value;
                $fields[] = $this->pricedMoneyInput("starting.{$key}", $type->label(), $service->id);
            }

            $tabs[] = Tab::make($service->name)
                ->schema([
                    Section::make()
                        ->columns(2)
                        ->schema($fields),
                ]);
        }

        return $tabs;
    }

    /**
     * @return list<Tab>
     */
    private function bedroomTabs(): array
    {
        $tabs = [];

        foreach ($this->services as $service) {
            $tabs[] = Tab::make($service->name)
                ->schema([
                    Section::make()
                        ->columns(3)
                        ->schema([
                            $this->quotedOnWhatsAppNotice($service),
                            TextInput::make("bedrooms.{$service->id}_included")
                                ->label('Bedrooms included in starting price')
                                ->numeric()
                                ->minValue(0)
                                ->maxValue(5)
                                ->required(fn (): bool => ! $this->serviceQuotedOnWhatsApp($service->id))
                                ->visible(fn (): bool => ! $this->serviceQuotedOnWhatsApp($service->id)),
                            $this->pricedMoneyInput("bedrooms.{$service->id}_extra", 'Each extra bedroom', $service->id),
                        ]),
                ]);
        }

        return $tabs;
    }

    /**
     * @return list<Tab>
     */
    private function extraRoomTabs(): array
    {
        $tabs = [];

        foreach ($this->services as $service) {
            $fields = [$this->quotedOnWhatsAppNotice($service)];
            foreach (RoomModifierType::cases() as $room) {
                $key = $service->id.'_'.$room->value;
                $fields[] = $this->pricedMoneyInput("rooms.{$key}", $room->label(), $service->id);
            }

            $tabs[] = Tab::make($service->name)
                ->schema([
                    Section::make()
                        ->columns(2)
                        ->schema($fields),
                ]);
        }

        return $tabs;
    }

    /**
     * @return list<Tab>
     */
    private function conditionTabs(): array
    {
        $tabs = [];

        foreach ($this->services as $service) {
            $fields = [$this->quotedOnWhatsAppNotice($service)];
            foreach (ConditionFlag::cases() as $flag) {
                $key = $service->id.'_'.$flag->value;
                $fields[] = $this->pricedMoneyInput("conditions.{$key}", $flag->label(), $service->id);
            }

            $tabs[] = Tab::make($service->name)
                ->schema([
                    Section::make()
                        ->columns(2)
                        ->schema($fields),
                ]);
        }

        return $tabs;
    }

    /**
     * @return array<string, mixed>
     */
    private function loadFormState(): array
    {
        $settings = PricingSetting::instance();
        $state = [
            'weekly_discount_percent' => $settings->weekly_discount_percent,
            'fortnightly_discount_percent' => $settings->fortnightly_discount_percent,
            'monthly_discount_percent' => $settings->monthly_discount_percent,
            'included_floors_baseline' => $settings->included_floors_baseline,
            'rounding_step_pence' => $settings->rounding_step_pence,
            'regular_min_pence' => $settings->regular_min_pence,
            'empty_percent' => (float) bcmul(bcsub((string) $settings->empty_multiplier, '1', 4), '100', 2),
            'furnished_percent' => (float) bcmul(bcsub((string) $settings->furnished_multiplier, '1', 4), '100', 2),
            'quoted' => [],
            'starting' => [],
            'bedrooms' => [],
            'rooms' => [],
            'conditions' => [],
        ];

        foreach ($this->services as $service) {
            $state['quoted'][$service->id] = (bool) $service->quoted_on_whatsapp || ! $service->hasStartingPrices();
        }

        foreach (PricingStartingPrice::query()->get() as $row) {
            $key = $row->service_id.'_'.$row->property_type->value;
            $state['starting'][$key] = $row->min_pence;
        }

        foreach (PricingBedroomRule::query()->get() as $row) {
            $state['bedrooms'][$row->service_id.'_included'] = $row->bedrooms_included;
            $state['bedrooms'][$row->service_id.'_extra'] = $row->extra_min_pence;
        }

        foreach (PricingExtraRoom::query()->get() as $row) {
            $key = $row->service_id.'_'.$row->room_type->value;
            $state['rooms'][$key] = $row->min_pence;
        }

        foreach (PricingCondition::query()->get() as $row) {
            $key = $row->service_id.'_'.$row->condition_flag->value;
            $state['conditions'][$key] = $row->min_pence;
        }

        return $state;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function persistFormState(array $data): void
    {
        $emptyPercent = (string) ($data['empty_percent'] ?? -8);
        $furnishedPercent = (string) ($data['furnished_percent'] ?? 5);

        PricingSetting::instance()->update([
            'weekly_discount_percent' => $data['weekly_discount_percent'],
            'fortnightly_discount_percent' => $data['fortnightly_discount_percent'],
            'monthly_discount_percent' => $data['monthly_discount_percent'],
            'included_floors_baseline' => $data['included_floors_baseline'],
            'rounding_step_pence' => $data['rounding_step_pence'],
            'regular_min_pence' => $data['regular_min_pence'],
            'empty_multiplier' => bcadd('1', bcdiv($emptyPercent, '100', 6), 3),
            'furnished_multiplier' => bcadd('1', bcdiv($furnishedPercent, '100', 6), 3),
        ]);

        foreach ($this->services as $service) {
            $quoted = (bool) ($data['quoted'][$service->id] ?? false);
            $service->update(['quoted_on_whatsapp' => $quoted]);

            if ($quoted) {
                continue;
            }

            foreach ([PropertyType::Flat, PropertyType::House, PropertyType::Bungalow] as $type) {
                $key = $service->id.'_'.$type->value;
                PricingStartingPrice::query()->updateOrCreate(
                    ['service_id' => $service->id, 'property_type' => $type],
                    [
                        'min_pence' => $data['starting'][$key],
                        'max_pence' => $data['starting'][$key],
                    ],
                );
            }

            PricingBedroomRule::query()->updateOrCreate(
                ['service_id' => $service->id],
                [
                    'bedrooms_included' => $data['bedrooms'][$service->id.'_included'],
                    'extra_min_pence' => $data['bedrooms'][$service->id.'_extra'],
                    'extra_max_pence' => $data['bedrooms'][$service->id.'_extra'],
                ],
            );

            foreach (RoomModifierType::cases() as $room) {
                $key = $service->id.'_'.$room->value;
                PricingExtraRoom::query()->updateOrCreate(
                    ['service_id' => $service->id, 'room_type' => $room],
                    [
                        'label' => $room->label(),
                        'min_pence' => $data['rooms'][$key],
                        'max_pence' => $data['rooms'][$key],
                        'sort_order' => array_search($room, RoomModifierType::cases(), true) + 1,
                    ],
                );
            }

            foreach (ConditionFlag::cases() as $flag) {
                $key = $service->id.'_'.$flag->value;
                PricingCondition::query()->updateOrCreate(
                    ['service_id' => $service->id, 'condition_flag' => $flag],
                    [
                        'min_pence' => $data['conditions'][$key],
                        'max_pence' => $data['conditions'][$key],
                    ],
                );
            }
        }
    }

    private function quotedOnWhatsAppToggle(Service $service): Toggle
    {
        return Toggle::make("quoted.{$service->id}")
            ->label('Quoted on WhatsApp')
            ->helperText('Turn on to hide prices. The quote form will show Quoted on WhatsApp for this service.')
            ->live()
            ->inline(false)
            ->columnSpanFull();
    }

    private function quotedOnWhatsAppNotice(Service $service): Placeholder
    {
        return Placeholder::make("quoted_notice.{$service->id}")
            ->label('')
            ->content('This service is quoted on WhatsApp. Turn that off under Starting prices to set amounts.')
            ->visible(fn (): bool => $this->serviceQuotedOnWhatsApp($service->id))
            ->columnSpanFull();
    }

    private function pricedMoneyInput(string $name, string $label, int $serviceId): TextInput
    {
        return MoneyInput::make($name, $label)
            ->required(fn (): bool => ! $this->serviceQuotedOnWhatsApp($serviceId))
            ->visible(fn (): bool => ! $this->serviceQuotedOnWhatsApp($serviceId));
    }

    private function serviceQuotedOnWhatsApp(int $serviceId): bool
    {
        return (bool) data_get($this->data, "quoted.{$serviceId}");
    }
}
