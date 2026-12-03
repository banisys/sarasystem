<?php

namespace Modules\Site\Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Livewire\Livewire;
use Modules\Site\Filament\Pages\EditSiteFooter;
use Modules\Site\Models\Page;
use Modules\Site\Models\SiteFooterSettings;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class SiteFooterTest extends TestCase
{
    use InteractsWithTenants, RefreshDatabase;

    public function test_a_super_admin_edits_the_same_public_footer_from_any_branch(): void
    {
        $headOffice = Tenant::factory()->create(['slug' => 'head-office', 'is_primary' => true]);
        $branch = Tenant::factory()->create(['slug' => 'west']);
        Page::factory()->for($branch)->create(['path' => '/about']);
        $admin = User::factory()->superAdmin()->create();
        $this->actingInPanel($admin, $branch);

        $this->get(EditSiteFooter::getUrl(tenant: $branch))->assertOk()->assertSee(['پاورقی سایت', 'مستقل از شعبه']);

        $undoRepeaterFake = Repeater::fake();
        $sections = [
            [
                'title' => 'ارتباط با ما',
                'text' => "شنبه تا چهارشنبه\nاز ساعت ۸ تا ۱۶",
                'links' => [
                    ['label' => 'تلفن', 'url' => 'tel:+982112345678', 'new_tab' => false],
                    ['label' => 'شبکهٔ اجتماعی', 'url' => 'https://example.com/social', 'new_tab' => true],
                ],
            ],
            [
                'title' => 'دسترسی سریع',
                'text' => null,
                'links' => [['label' => 'دربارهٔ شعبه غرب', 'url' => '/west/about', 'new_tab' => false]],
            ],
        ];

        Livewire::test(EditSiteFooter::class)
            ->fillForm([
                'background_color' => '#172634',
                'text_color' => '#e0edfb',
                'heading_color' => '#ffffff',
                'link_color' => '#a5dcff',
                'columns' => '2',
                'width' => 'full',
                'spacing' => 'spacious',
                'alignment' => 'center',
                'show_border' => false,
                'show_tenants' => false,
                'sections' => $sections,
                'bottom_text' => 'تمام حقوق برای سازمان محفوظ است.',
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified('پاورقی سایت ذخیره شد.');

        // The published page and the core fallback receive the same settings.
        Page::withoutTenantScope()->where('tenant_id', $branch->id)->where('path', '/')->update(['is_published' => false]);
        $footer = $this->get('/')->assertOk()->inertiaProps('site.footer');
        $this->assertSame('#172634', $footer['settings']['background_color']);
        $this->assertSame(2, $footer['settings']['columns']);
        $this->assertEquals($sections, $footer['settings']['sections']);
        $this->assertSame([], $footer['tenants']);

        foreach (['/west', '/west/about'] as $url) {
            $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('site.footer', $footer));
        }

        $this->actingInPanel($admin, $headOffice);

        Livewire::test(EditSiteFooter::class)
            ->assertFormSet(['bottom_text' => 'تمام حقوق برای سازمان محفوظ است.', 'background_color' => '#172634'])
            ->fillForm(['enabled' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseCount(SiteFooterSettings::class, 1);
        $this->get('/west')->assertInertia(fn (AssertableInertia $page) => $page->where('site.footer.settings.enabled', false));
        $undoRepeaterFake();
    }

    public function test_a_branch_site_editor_cannot_access_the_shared_footer_editor(): void
    {
        $branch = Tenant::factory()->create();
        $editor = User::factory()->create();
        $this->roleWithPermissions('site_editor', ['ViewAny:Page', 'Update:Page', 'Update:Menu']);
        $this->makeStaff($editor, $branch);
        $this->grantRole($editor, $branch, 'site_editor');
        $this->actingInPanel($editor, $branch);

        $this->get(EditSiteFooter::getUrl(tenant: $branch))->assertForbidden();
        Livewire::test(EditSiteFooter::class)->assertForbidden();
        $this->assertDatabaseEmpty(SiteFooterSettings::class);
    }

    public function test_footer_settings_reject_invalid_colors_column_counts_and_unsafe_links(): void
    {
        $headOffice = Tenant::factory()->create(['slug' => 'head-office', 'is_primary' => true]);
        $this->actingInPanel(User::factory()->superAdmin()->create(), $headOffice);
        $undoRepeaterFake = Repeater::fake();

        Livewire::test(EditSiteFooter::class)
            ->fillForm([
                'background_color' => 'url(https://example.com)',
                'columns' => '12',
                'sections' => [[
                    'title' => 'پیوندها',
                    'links' => [
                        ['label' => 'پیوند یک', 'url' => 'javascript:alert(1)', 'new_tab' => false],
                        ['label' => 'پیوند دو', 'url' => '//example.com', 'new_tab' => false],
                    ],
                ]],
            ])
            ->call('save')
            ->assertHasFormErrors([
                'background_color' => 'hex_color',
                'columns',
                'sections.0.links.0.url' => 'regex',
                'sections.0.links.1.url' => 'regex',
            ]);

        $this->assertDatabaseEmpty(SiteFooterSettings::class);
        $undoRepeaterFake();
    }
}
