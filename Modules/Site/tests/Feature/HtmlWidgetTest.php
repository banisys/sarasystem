<?php

namespace Modules\Site\Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Livewire\Livewire;
use Modules\Site\Filament\Resources\SitePages\PageResource;
use Modules\Site\Filament\Resources\SitePages\Pages\EditPage;
use Modules\Site\Filament\Resources\SitePages\Pages\ListPages;
use Modules\Site\Filament\Resources\SitePages\Pages\PageBuilder;
use Modules\Site\Models\Page;
use Modules\Site\Widgets\HtmlWidget;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class HtmlWidgetTest extends TestCase
{
    use InteractsWithTenants, RefreshDatabase;

    public function test_unsafe_html_is_removed_and_safe_html_kept(): void
    {
        $clean = HtmlWidget::sanitize(
            '<h2 class="title">سلام</h2><p style="color:red">متن <a href="https://example.com">لینک</a></p>'
            .'<script>alert(1)</script><img src="https://example.com/a.png" onerror="alert(1)">'
            .'<a href="javascript:alert(1)">بد</a>'
            .'<iframe src="https://www.aparat.com/video/video/embed/x" allowfullscreen></iframe>'
            .'<iframe src="http://insecure.example/x"></iframe>',
        );

        $this->assertStringContainsString('<h2 class="title">سلام</h2>', $clean);
        $this->assertStringContainsString('style="color:red"', $clean);
        $this->assertStringContainsString('href="https://example.com"', $clean);
        $this->assertStringContainsString('src="https://www.aparat.com/video/video/embed/x"', $clean);
        $this->assertStringContainsString('src="https://example.com/a.png"', $clean);
        $this->assertStringNotContainsString('<script', $clean);
        $this->assertStringNotContainsString('alert', $clean);
        $this->assertStringNotContainsString('javascript:', $clean);
        $this->assertStringNotContainsString('http://insecure.example', $clean);
    }

    public function test_the_page_shows_its_widgets_in_order_and_sanitized(): void
    {
        $tenant = Tenant::factory()->create();
        $tenant->makePrimary();
        Page::factory()->for($tenant)->create([
            'path' => '/about-us',
            'content' => [
                ['type' => 'html', 'data' => ['title' => 'معرفی', 'show_title' => true, 'is_visible' => true, 'padding_left' => 72, 'padding_right' => 144, 'html' => '<p>اول</p><script>alert(1)</script>']],
                ['type' => 'removed-widget', 'data' => []],
                ['type' => 'html', 'data' => ['title' => 'پنهان', 'is_visible' => false, 'html' => '<p>مخفی</p>']],
                ['type' => 'html', 'data' => ['title' => 'بی‌عنوان در سایت', 'show_title' => false, 'html' => '<p>دوم</p>']],
            ],
        ]);

        $this->get('/about-us')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Site::Page')
                ->where('columns.main', [
                    ['component' => 'Html', 'title' => 'معرفی', 'paddingPercentage' => 7.5, 'paddingTopPercentage' => 0, 'paddingBottomPercentage' => 0, 'props' => ['html' => '<p>اول</p>']],
                    ['component' => 'Html', 'title' => null, 'paddingPercentage' => 0, 'paddingTopPercentage' => 0, 'paddingBottomPercentage' => 0, 'props' => ['html' => '<p>دوم</p>']],
                ]));
    }

    public function test_an_editor_adds_an_html_widget_and_it_is_saved_sanitized(): void
    {
        Builder::fake();
        $tenant = Tenant::factory()->create();
        $this->roleWithPermissions('site_editor', ['ViewAny:Page', 'View:Page', 'Update:Page']);
        $editor = User::factory()->create();
        $this->makeStaff($editor, $tenant);
        $this->grantRole($editor, $tenant, 'site_editor');
        $page = Page::factory()->for($tenant)->create();
        $this->actingInPanel($editor, $tenant);

        // Widgets are edited in the page builder only, reached from the list.
        $this->get(PageResource::getUrl('builder', ['record' => $page], tenant: $tenant))
            ->assertOk()
            ->assertSee('افزودن ویجت')
            ->assertSee('ذخیره تغییرات')
            // Widget headers only, edited in a modal: no bodies, nothing to expand.
            ->assertSee('[&_.fi-fo-builder-item-content]:hidden', false);
        $this->get(PageResource::getUrl('edit', ['record' => $page], tenant: $tenant))
            ->assertOk()
            ->assertDontSee('افزودن ویجت')
            ->assertDontSee(PageResource::getUrl('builder', ['record' => $page], tenant: $tenant));
        Livewire::test(ListPages::class)
            ->assertActionHasUrl(TestAction::make('builder')->table($page), PageResource::getUrl('builder', ['record' => $page], tenant: $tenant));

        Livewire::test(PageBuilder::class, ['record' => $page->getRouteKey()])
            ->callAction(
                TestAction::make('add')->schemaComponent('content')->arguments(['block' => 'html']),
                ['title' => 'خوش‌آمد', 'show_title' => true, 'is_visible' => true, 'padding_percentage' => '4.5', 'html' => '<p onclick="x()">خوش آمدید</p>'],
            )
            ->assertHasNoActionErrors()
            // Nothing is stored until «ذخیره تغییرات».
            ->tap(fn () => $this->assertSame([], $page->fresh()->content ?? []))
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEquals([['type' => 'html', 'data' => [
            'title' => 'خوش‌آمد', 'show_title' => true, 'is_visible' => true,
            'padding_percentage' => 4.5, 'padding_top_percentage' => 0, 'padding_bottom_percentage' => 0, 'html' => '<p>خوش آمدید</p>',
        ]]], $page->fresh()->content);
    }

    public function test_saving_the_page_settings_keeps_the_widgets(): void
    {
        $tenant = Tenant::factory()->create();
        $this->roleWithPermissions('site_editor', ['ViewAny:Page', 'View:Page', 'Update:Page']);
        $editor = User::factory()->create();
        $this->makeStaff($editor, $tenant);
        $this->grantRole($editor, $tenant, 'site_editor');
        $content = [['type' => 'html', 'data' => ['html' => '<p>بماند</p>']]];
        $page = Page::factory()->for($tenant)->create(['content' => $content]);
        $this->actingInPanel($editor, $tenant);

        Livewire::test(EditPage::class, ['record' => $page->getRouteKey()])
            ->fillForm(['title' => 'عنوان تازه'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('عنوان تازه', $page->fresh()->title);
        $this->assertEquals($content, $page->fresh()->content);
    }

    public function test_a_widget_needs_a_title_and_can_be_hidden_from_its_header(): void
    {
        Builder::fake();
        $tenant = Tenant::factory()->create();
        $this->roleWithPermissions('site_editor', ['ViewAny:Page', 'View:Page', 'Update:Page']);
        $editor = User::factory()->create();
        $this->makeStaff($editor, $tenant);
        $this->grantRole($editor, $tenant, 'site_editor');
        $page = Page::factory()->for($tenant)->create([
            'content' => [['type' => 'html', 'data' => ['title' => 'بنر', 'show_title' => false, 'is_visible' => true, 'html' => '<p>x</p>']]],
        ]);
        $this->actingInPanel($editor, $tenant);

        Livewire::test(PageBuilder::class, ['record' => $page->getRouteKey()])
            ->callAction(
                TestAction::make('add')->schemaComponent('content')->arguments(['block' => 'html']),
                ['title' => '', 'html' => '<p>y</p>'],
            )
            ->assertHasActionErrors(['title' => 'required']);

        $builder = Livewire::test(PageBuilder::class, ['record' => $page->getRouteKey()]);
        $itemKey = array_key_first($builder->get('data.content'));
        $builder->assertSeeHtml('<bdi>بنر</bdi>')
            ->assertDontSee('— مخفی')
            ->callAction(TestAction::make('toggleVisibility')->schemaComponent('content')->arguments(['item' => $itemKey]));

        // The browser only gets the re-rendered builder back (Filament
        // partials); it must show the new state at once, before saving.
        $this->assertStringContainsString('— مخفی', implode('', $builder->effects['partials'] ?? []));
        $builder->call('save')->assertHasNoFormErrors();

        $this->assertFalse($page->fresh()->content[0]['data']['is_visible']);
    }

    public function test_older_widgets_open_visible_and_titled_and_save_their_spacing_as_a_percentage(): void
    {
        Builder::fake();
        $tenant = Tenant::factory()->create();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);
        $page = Page::factory()->for($tenant)->create(['content' => [
            ['type' => 'html', 'data' => ['html' => '<p>قدیمی</p>']],
            ['type' => 'html', 'data' => ['html' => '<p>دومی</p>', 'padding_left' => 72, 'padding_right' => 144]],
        ]]);

        Livewire::test(PageBuilder::class, ['record' => $page->getRouteKey()])
            // Title first, then the type in parentheses; no «درج» between widgets.
            ->assertSeeHtmlInOrder(['<bdi>HTML</bdi>', '(<bdi>HTML</bdi>)'])
            ->assertDontSee('— مخفی')
            ->assertDontSee("mountAction('addBetween'", false)
            ->assertDontSee("mountAction('clone'", false)
            ->assertDontSee('fi-fo-builder-item-header-expand-action', false)
            ->callAction(TestAction::make('edit')->schemaComponent('content')->arguments(['item' => '0']), [
                'html' => '<p>ویرایش</p>',
            ])
            ->assertHasNoActionErrors()
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEquals([
            ['title' => 'HTML', 'show_title' => false, 'is_visible' => true, 'padding_percentage' => 0, 'padding_top_percentage' => 0, 'padding_bottom_percentage' => 0, 'html' => '<p>ویرایش</p>'],
            ['title' => 'HTML', 'show_title' => false, 'is_visible' => true, 'padding_percentage' => 7.5, 'padding_top_percentage' => 0, 'padding_bottom_percentage' => 0, 'html' => '<p>دومی</p>'],
        ], array_column($page->fresh()->content, 'data'));
    }

    public function test_reorder_and_confirmed_delete_are_saved_on_request_and_a_stale_builder_cannot_overwrite_them(): void
    {
        $tenant = Tenant::factory()->create();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);
        $page = Page::factory()->for($tenant)->create(['content' => [
            ['type' => 'html', 'data' => ['title' => 'اول', 'html' => '<p>اول</p>']],
            ['type' => 'html', 'data' => ['title' => 'دوم', 'html' => '<p>دوم</p>']],
        ]]);
        $builder = Livewire::test(PageBuilder::class, ['record' => $page->getRouteKey()]);
        $staleBuilder = Livewire::test(PageBuilder::class, ['record' => $page->getRouteKey()]);
        [$first, $second] = array_keys($builder->get('data.content'));

        $builder->callAction(TestAction::make('reorder')->schemaComponent('content')->arguments(['items' => [$second, $first]]))
            ->assertHasNoActionErrors();

        $this->assertSame(['اول', 'دوم'], array_column(array_column($page->fresh()->content, 'data'), 'title'));
        $builder->call('save')->assertHasNoFormErrors();

        $this->assertSame(['دوم', 'اول'], array_column(array_column($page->fresh()->content, 'data'), 'title'));

        $builder->mountAction(TestAction::make('delete')->schemaComponent('content')->arguments(['item' => $first]))
            ->assertActionMounted(TestAction::make('delete')->schemaComponent('content'))
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->call('save')
            ->assertHasNoFormErrors();

        $staleBuilder->callAction(TestAction::make('edit')->schemaComponent('content')->arguments([
            'item' => array_key_first($staleBuilder->get('data.content')),
        ]), ['title' => 'ویرایش هم‌زمان'])
            ->assertHasNoActionErrors()
            ->call('save')
            ->assertHasErrors(['data.content']);

        $this->assertSame(['دوم'], array_column(array_column($page->fresh()->content, 'data'), 'title'));
    }
}
