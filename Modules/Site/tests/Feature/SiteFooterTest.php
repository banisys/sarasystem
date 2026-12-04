<?php

namespace Modules\Site\Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

    public function test_a_super_admin_can_publish_a_footer_for_one_branch_only(): void
    {
        $headOffice = Tenant::factory()->create(['slug' => 'head-office', 'is_primary' => true]);
        $branch = Tenant::factory()->create(['slug' => 'west']);
        Page::factory()->for($branch)->create(['path' => '/about']);
        $admin = User::factory()->superAdmin()->create();
        $this->actingInPanel($admin, $branch);

        DB::table('site_footer_settings')->insert([
            'id' => 1,
            'configuration' => json_encode(['bottom_text' => 'پاورقی قبلی سایت'], JSON_THROW_ON_ERROR),
        ]);
        $this->get(EditSiteFooter::getUrl(tenant: $branch))->assertOk()
            ->assertSee(['پاورقی سایت', 'درون‌ریزی پاورقی'])
            ->assertDontSee('مستقل از شعبه');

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
            ->assertFormSet(['bottom_text' => 'پاورقی قبلی سایت'])
            ->assertActionHasUrl('viewSite', url('/west'))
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

        // The branch uses its own settings on both the public page and the core fallback.
        Page::withoutTenantScope()->where('tenant_id', $branch->id)->where('path', '/')->update(['is_published' => false]);
        $footer = $this->get('/west')->assertOk()->inertiaProps('site.footer');
        $this->assertSame('#172634', $footer['settings']['background_color']);
        $this->assertSame(2, $footer['settings']['columns']);
        $this->assertEquals($sections, $footer['settings']['sections']);
        $this->assertSame([], $footer['tenants']);

        $this->get('/west/about')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('site.footer', $footer));
        $this->get('/')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('site.footer.settings.bottom_text', 'پاورقی قبلی سایت'));

        $this->actingInPanel($admin, $headOffice);

        Livewire::test(EditSiteFooter::class)
            ->assertFormSet(['bottom_text' => 'پاورقی قبلی سایت'])
            ->fillForm(['enabled' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseCount(SiteFooterSettings::class, 2);
        $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->where('site.footer.settings.enabled', false));
        $this->get('/west')->assertInertia(fn (AssertableInertia $page) => $page->where('site.footer', $footer));
        $undoRepeaterFake();
    }

    public function test_a_super_admin_can_import_and_edit_another_branch_footer_before_publishing(): void
    {
        $source = Tenant::factory()->create();
        $destination = Tenant::factory()->create();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $destination);
        $undoRepeaterFake = Repeater::fake();
        $sourceConfiguration = [
            'bottom_text' => 'پاورقی مبدأ',
            'background_color' => '#234567',
            'columns' => 2,
            'sections' => [[
                'title' => 'پیوندها',
                'text' => 'متن بخش',
                'links' => [['label' => 'تماس', 'url' => '/contact', 'new_tab' => false]],
            ]],
        ];
        $source->execute(fn () => SiteFooterSettings::query()->create(['configuration' => $sourceConfiguration]));
        SiteFooterSettings::query()->create(['configuration' => ['bottom_text' => 'پاورقی مقصد']]);

        $editor = Livewire::test(EditSiteFooter::class)
            ->callAction('importFooter', ['source_tenant_id' => $source->id])
            ->assertHasNoActionErrors()
            ->assertFormSet($sourceConfiguration);

        $this->assertSame('پاورقی مقصد', SiteFooterSettings::forTenant($destination)['bottom_text']);

        $editor->fillForm(['bottom_text' => 'نسخهٔ ویرایش‌شده'])
            ->call('save')
            ->assertHasNoFormErrors();

        $imported = SiteFooterSettings::forTenant($destination);
        $this->assertSame('نسخهٔ ویرایش‌شده', $imported['bottom_text']);
        $this->assertSame('#234567', $imported['background_color']);
        $this->assertEquals($sourceConfiguration['sections'], $imported['sections']);
        $this->assertSame('پاورقی مبدأ', SiteFooterSettings::forTenant($source)['bottom_text']);
        $undoRepeaterFake();
    }

    public function test_a_footer_cannot_be_imported_from_the_current_or_an_inactive_branch(): void
    {
        $destination = Tenant::factory()->create();
        $inactive = Tenant::factory()->create(['is_active' => false]);
        $this->actingInPanel(User::factory()->superAdmin()->create(), $destination);

        foreach ([$destination, $inactive] as $source) {
            Livewire::test(EditSiteFooter::class)
                ->callAction('importFooter', ['source_tenant_id' => $source->id])
                ->assertHasActionErrors(['source_tenant_id' => 'in']);
        }

        $this->assertDatabaseEmpty(SiteFooterSettings::class);
    }

    public function test_a_branch_site_editor_cannot_access_the_footer_editor(): void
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
