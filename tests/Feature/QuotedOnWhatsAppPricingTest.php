<?php

namespace Tests\Feature;

use App\Enums\PropertyType;
use App\Livewire\EstimateWizard;
use App\Models\Service;
use App\Models\User;
use App\Pricing\Data\EstimateInput;
use App\Pricing\PricingConfiguration;
use App\Pricing\PricingEngine;
use Database\Seeders\CmsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class QuotedOnWhatsAppPricingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CmsSeeder::class);
        PricingConfiguration::forget();
    }

    public function test_new_service_without_prices_is_quoted_on_whatsapp(): void
    {
        $service = Service::factory()->create([
            'name' => 'After builders clean',
            'slug' => 'after-builders-clean',
            'card_title' => 'After builders',
            'estimate_description' => 'Quoted on WhatsApp',
            'is_active' => true,
            'quoted_on_whatsapp' => true,
        ]);

        $this->assertTrue($service->fresh()->requiresManualQuote());

        $result = app(PricingEngine::class)->calculate(new EstimateInput(
            service: $service->fresh(),
            propertyType: PropertyType::House,
            bedrooms: 2,
        ));

        $this->assertFalse($result->isNumericEstimate);
        $this->assertSame('Quoted on WhatsApp', $result->displayHeadline);

        Livewire::test(EstimateWizard::class)
            ->set('serviceId', $service->id)
            ->assertSee('Quoted on WhatsApp', false)
            ->assertDontSee('No starting price', false);
    }

    public function test_priced_service_can_be_switched_to_quoted_on_whatsapp(): void
    {
        $regular = Service::query()->where('slug', 'regular-clean')->firstOrFail();
        $regular->update(['quoted_on_whatsapp' => true]);
        PricingConfiguration::forget();

        $this->assertTrue($regular->fresh()->requiresManualQuote());

        Livewire::test(EstimateWizard::class)
            ->set('serviceId', $regular->id)
            ->assertSee('Quoted on WhatsApp', false);
    }

    public function test_pricing_page_lists_every_service_and_the_whatsapp_toggle(): void
    {
        $user = User::factory()->create();
        $service = Service::factory()->create([
            'name' => 'After builders clean',
            'slug' => 'after-builders-clean',
            'card_title' => 'After builders',
            'is_active' => true,
            'quoted_on_whatsapp' => true,
        ]);

        $this->actingAs($user)
            ->get('/admin/pricing')
            ->assertOk()
            ->assertSee('Regular clean')
            ->assertSee('Office & commercial')
            ->assertSee('After builders clean')
            ->assertSee('Quoted on WhatsApp');

        $this->assertTrue($service->fresh()->quoted_on_whatsapp);
    }
}
