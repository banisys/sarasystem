<?php

namespace Tests\Feature;

use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class TenantHomeTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_site_root_is_the_primary_tenants_home_page(): void
    {
        $primary = Tenant::factory()->create(['name' => 'ستاد']);
        $primary->makePrimary();
        Tenant::factory()->create(['name' => 'شعبه غرب', 'slug' => 'west']);
        Tenant::factory()->inactive()->create(['name' => 'بسته']);

        $this->get('/')
            ->assertOk()
            // The component depends on the modules (a Site home page or the default one).
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('site.tenant.name', 'ستاد')
                ->where('site.tenant.display_name', 'ستاد')
                ->where('site.tenant.logo_url', null)
                ->where('site.footer.tenants', [
                    ['name' => 'ستاد', 'url' => url('/')],
                    ['name' => 'شعبه غرب', 'url' => url('/west')],
                ]));
    }

    public function test_each_tenant_has_a_home_page_at_its_slug(): void
    {
        Tenant::factory()->create()->makePrimary();
        Tenant::factory()->create(['name' => 'شعبه غرب', 'slug' => 'west']);

        $this->get('/west')
            ->assertOk()
            // The component depends on the modules (a Site home page or the default one).
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('site.tenant.name', 'شعبه غرب')
                ->where('site.tenant.url', url('/west')));
    }

    public function test_each_tenants_site_gets_its_own_color(): void
    {
        Tenant::factory()->create()->makePrimary();
        Tenant::factory()->create(['slug' => 'girls', 'primary_color' => '#ec4899']);
        Tenant::factory()->create(['slug' => 'boys', 'primary_color' => '#2563eb']);
        Tenant::factory()->create(['slug' => 'light', 'primary_color' => '#fde047']);
        Tenant::factory()->create(['slug' => 'plain']);

        $this->get('/girls')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('site.tenant.color', ['primary' => '#ec4899', 'contrast' => '#000000']));
        $this->get('/boys')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('site.tenant.palette', 11)
            ->where('site.tenant.palette.500', 'oklch(0.623 0.214 259.815)')
            ->where('site.tenant.color', ['primary' => '#2563eb', 'contrast' => '#ffffff']));
        $this->get('/light')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('site.tenant.palette', null)
            ->where('site.tenant.color', ['primary' => '#fde047', 'contrast' => '#000000']));
        $this->get('/plain')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('site.tenant.color', null));
    }

    public function test_public_header_resolves_each_branding_field_with_a_primary_fallback(): void
    {
        $this->freezeTime();
        Storage::fake('local');
        $primaryLogo = UploadedFile::fake()->image('primary.png')->store('tenant-logos', 'local');
        $branchLogo = UploadedFile::fake()->image('branch.png')->store('tenant-logos', 'local');
        Tenant::factory()->create([
            'display_name' => 'نام نمایشی ستاد',
            'logo_path' => $primaryLogo,
        ])->makePrimary();
        Tenant::factory()->create([
            'slug' => 'branded',
            'display_name' => 'نام نمایشی شعبه',
            'logo_path' => $branchLogo,
        ]);
        Tenant::factory()->create([
            'slug' => 'title-only',
            'display_name' => 'عنوان مستقل',
            'logo_path' => 'tenant-logos/missing.png',
        ]);
        Tenant::factory()->create(['slug' => 'logo-only', 'logo_path' => $branchLogo]);
        Tenant::factory()->create(['slug' => 'unbranded']);

        $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('site.tenant.display_name', 'نام نمایشی ستاد')
            ->where('site.tenant.logo_url', url($primaryLogo.'?expiration='.now()->addHour()->timestamp)));
        $this->get('/branded')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('site.tenant.display_name', 'نام نمایشی شعبه')
            ->where('site.tenant.logo_url', url($branchLogo.'?expiration='.now()->addHour()->timestamp)));
        $this->get('/title-only')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('site.tenant.display_name', 'عنوان مستقل')
            ->where('site.tenant.logo_url', url($primaryLogo.'?expiration='.now()->addHour()->timestamp)));
        $this->get('/logo-only')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('site.tenant.display_name', 'نام نمایشی ستاد')
            ->where('site.tenant.logo_url', url($branchLogo.'?expiration='.now()->addHour()->timestamp)));
        $this->get('/unbranded')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('site.tenant.display_name', 'نام نمایشی ستاد')
            ->where('site.tenant.logo_url', url($primaryLogo.'?expiration='.now()->addHour()->timestamp))
            ->where('site.tenant.url', url('/unbranded')));
    }

    public function test_the_primary_tenants_slug_redirects_to_the_site_root(): void
    {
        Tenant::factory()->create(['slug' => 'head-office'])->makePrimary();

        $this->get('/head-office')->assertRedirect(route('home'));
    }

    public function test_inactive_and_unknown_tenants_have_no_home_page(): void
    {
        Tenant::factory()->inactive()->create(['slug' => 'closed']);

        $this->get('/closed')->assertNotFound();
        $this->get('/no-such-tenant')->assertNotFound();
    }

    public function test_without_a_primary_tenant_the_root_shows_the_welcome_page(): void
    {
        Tenant::factory()->create();

        $this->get('/')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('Welcome'));
    }

    public function test_only_one_tenant_is_primary(): void
    {
        [$first, $second] = Tenant::factory()->count(2)->create();

        $first->makePrimary();
        $second->makePrimary();

        $this->assertFalse($first->fresh()->is_primary);
        $this->assertTrue($second->fresh()->is_primary);
        $this->assertTrue(Tenant::primary()->is($second));
    }

    public function test_route_segments_and_public_directories_are_reserved_slugs(): void
    {
        $reserved = Tenant::reservedSlugs();

        foreach (['cpadmin', 'login', 'profile', 'build', 'up'] as $slug) {
            $this->assertContains($slug, $reserved);
        }
        $this->assertNotContains('west', $reserved);
    }
}
