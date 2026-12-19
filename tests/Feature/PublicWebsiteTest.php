<?php

namespace Tests\Feature;

use App\Livewire\EstimateWizard;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\ServiceFaq;
use App\Models\SiteSetting;
use App\Services\SiteSettingsService;
use Database\Seeders\CmsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicWebsiteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CmsSeeder::class);
    }

    public function test_all_public_routes_return_successful_response(): void
    {
        $routes = [
            '/',
            '/services',
            '/areas',
            '/about',
            '/contact',
            '/get-a-quote',
            '/privacy',
            '/terms',
            '/cookies',
        ];

        foreach ($routes as $route) {
            $this->get($route)->assertOk();
        }
    }

    public function test_service_and_area_show_pages_resolve_by_slug(): void
    {
        $service = Service::query()->where('slug', 'regular-clean')->firstOrFail();
        $area = ServiceArea::query()->where('slug', 'city-centre')->firstOrFail();

        $this->get(route('services.show', $service))->assertOk()->assertSee($service->name, false);
        $this->get(route('areas.show', $area))->assertOk()->assertSee($area->name, false);
    }

    public function test_inactive_service_returns_not_found(): void
    {
        $service = Service::query()->where('slug', 'regular-clean')->firstOrFail();
        $service->update(['is_active' => false]);

        $this->get(route('services.show', $service->slug))->assertNotFound();
    }

    public function test_inactive_area_returns_not_found(): void
    {
        $area = ServiceArea::query()->where('slug', 'city-centre')->firstOrFail();
        $area->update(['is_active' => false]);

        $this->get(route('areas.show', $area->slug))->assertNotFound();
    }

    public function test_homepage_shows_cms_services_and_hero_content(): void
    {
        $settings = SiteSetting::instance();

        $this->get('/')
            ->assertOk()
            ->assertSee($settings->home_hero_title, false)
            ->assertSee('Regular clean', false)
            ->assertSee('Deep clean', false);
    }

    public function test_service_page_shows_inclusions_and_exclusions(): void
    {
        $service = Service::query()->where('slug', 'deep-clean')->firstOrFail();

        $this->get(route('services.show', $service))
            ->assertOk()
            ->assertSee('What is included', false)
            ->assertSee('Not happy? Tell us within 48 hours and we\'ll re-clean free', false)
            ->assertSee('What is not included', false)
            ->assertSee('<details', false)
            ->assertSee('01', false)
            ->assertSee('ng-exclusion-list', false)
            ->assertSee('break-inside-avoid', false)
            ->assertSee('md:columns-2', false)
            ->assertDontSee('md:hidden', false);

        $regular = Service::query()->where('slug', 'regular-clean')->firstOrFail();

        $this->get(route('services.show', $regular))
            ->assertOk()
            ->assertDontSee('Not happy? Tell us within 48 hours and we\'ll re-clean free', false);
    }

    public function test_service_page_shows_reviews_trust_and_fixed_price_cta(): void
    {
        SiteSetting::query()->first()->update([
            'google_business_url' => 'https://g.page/ng-home-cleaners',
        ]);
        app(SiteSettingsService::class)->forget();

        $service = Service::query()->where('slug', 'deep-clean')->firstOrFail();
        ServiceFaq::query()->create([
            'service_id' => $service->id,
            'question' => 'How soon can you start a deep clean?',
            'answer' => 'Tell us the date on the quote form.',
            'sort_order' => 1,
        ]);

        $html = $this->get(route('services.show', $service))
            ->assertOk()
            ->assertSee('5 star reviews', false)
            ->assertSee('https://g.page/ng-home-cleaners', false)
            ->assertSee('Every cleaner is DBS-checked and referenced before their first job.', false)
            ->assertSee('£1m insured', false)
            ->assertSee('If anything is missed, tell us within 48 hours and we come back and finish it at our cost.', false)
            ->assertSee('Demo customer A', false)
            ->assertSee('Tell us about your home', false)
            ->assertSee('Get your fixed price in writing', false)
            ->assertSee('Tell us about your home and we\'ll send you a fixed price. Nothing is booked until you say yes.')
            ->assertSee('Before &amp; after.', false)
            ->getContent();

        $this->assertLessThan(
            strpos($html, 'How soon can you start a deep clean?'),
            strpos($html, 'Before &amp; after.'),
        );
        $this->assertLessThan(
            strpos($html, 'What is not included'),
            strpos($html, 'Demo customer A'),
        );
    }

    public function test_inner_pages_use_faint_text_hero_band(): void
    {
        foreach (['/services', '/about', '/contact', '/areas'] as $route) {
            $this->get($route)
                ->assertOk()
                ->assertSee('from-brand-50', false)
                ->assertSee('via-surface-page', false);
        }
    }

    public function test_contact_page_shows_settings_contact_details(): void
    {
        $settings = SiteSetting::instance();

        $this->get('/contact')
            ->assertOk()
            ->assertSee($settings->phoneDisplay(), false)
            ->assertSee($settings->email, false);
    }

    public function test_areas_page_lists_all_districts(): void
    {
        $this->get('/areas')
            ->assertOk()
            ->assertSee('District by district', false)
            ->assertSee('NG6', false)
            ->assertSee('Bulwell', false)
            ->assertSee('NG16', false)
            ->assertSee('Just outside the line?', false);
    }

    public function test_quote_page_is_livewire_estimator(): void
    {
        $this->get('/get-a-quote')
            ->assertOk()
            ->assertSee('Your price in seconds, then book on WhatsApp.', false)
            ->assertSeeLivewire(EstimateWizard::class);
    }
}
