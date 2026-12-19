<?php

namespace Modules\Site\Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Livewire\Livewire;
use Modules\Site\Filament\Resources\SitePages\PageResource;
use Modules\Site\Filament\Resources\SitePages\Pages\PageBuilder;
use Modules\Site\Models\Page;
use Modules\Site\Widgets\HeroBannerWidget;
use Modules\Site\Widgets\Widgets;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class PageBuilderTest extends TestCase
{
    use InteractsWithTenants, RefreshDatabase;

    public function test_import_appends_widgets_in_order_and_keeps_the_source_unchanged(): void
    {
        $tenant = Tenant::factory()->create();
        $editor = User::factory()->create();
        $this->makeStaff($editor, $tenant);
        $this->roleWithPermissions('widget_editor', ['ViewAny:Page', 'View:Page', 'Update:Page']);
        $this->grantRole($editor, $tenant, 'widget_editor');
        $this->actingInPanel($editor, $tenant);

        $existingWidget = self::htmlWidget('ویجت موجود');
        $sourceWidgets = [
            self::htmlWidget('ویجت اول'),
            self::htmlWidget('ویجت مخفی', false),
        ];
        $destination = Page::factory()->for($tenant)->draft()->create(['content' => [$existingWidget]]);
        $source = Page::factory()->for($tenant)->create(['content' => $sourceWidgets]);

        $this->get(PageResource::getUrl('builder', ['record' => $destination], tenant: $tenant))
            ->assertOk()
            ->assertSee('درون‌ریزی ویجت‌ها');

        Livewire::test(PageBuilder::class, ['record' => $destination->id])
            ->callAction('importWidgets', ['source_url' => $source->url().'?ref=test#top'])
            ->assertHasNoActionErrors()
            ->assertNotified('ویجت‌ها درون‌ریزی شدند. برای ماندگاری، تغییرات را ذخیره کنید.')
            ->assertSeeHtmlInOrder(['<bdi>ویجت موجود</bdi>', '<bdi>ویجت اول</bdi>', '<bdi>ویجت مخفی</bdi>'])
            // Imported widgets wait in the form for «ذخیره تغییرات».
            ->tap(fn () => $this->assertEquals([$existingWidget], $destination->refresh()->content))
            ->call('save')
            ->assertHasNoFormErrors();

        // Saved through the form, so each widget also gets its default fields.
        $saved = array_column($destination->refresh()->content, 'data');
        $this->assertSame(['ویجت موجود', 'ویجت اول', 'ویجت مخفی'], array_column($saved, 'title'));
        $this->assertSame([true, true, false], array_column($saved, 'is_visible'));
        $this->assertFalse($destination->is_published);
        $this->assertEquals($sourceWidgets, $source->refresh()->content);
    }

    public function test_import_from_an_accessible_branch_builder_copies_hero_images_for_the_destination(): void
    {
        Storage::fake('local');
        $tenant = Tenant::factory()->create();
        $sourceTenant = Tenant::factory()->create();
        $editor = User::factory()->create();
        $this->makeStaff($editor, $tenant);
        $this->makeStaff($editor, $sourceTenant);
        $this->roleWithPermissions('widget_editor', ['ViewAny:Page', 'Update:Page']);
        $this->roleWithPermissions('widget_reader', ['View:Page']);
        $this->grantRole($editor, $tenant, 'widget_editor');
        $this->grantRole($editor, $sourceTenant, 'widget_reader');
        $this->actingInPanel($editor, $tenant);

        $destination = Page::factory()->for($tenant)->create();
        $source = Page::factory()->for($sourceTenant)->draft()->create();
        $sourceImage = UploadedFile::fake()->image('banner.png')->storeAs(HeroBannerWidget::imageDirectory($source), 'banner.png', 'local');
        $source->update(['content' => [['type' => 'hero-banner', 'data' => [
            'title' => 'بنر',
            'heading' => 'عنوان',
            'slider_side' => 'left',
            'slides' => [['image' => $sourceImage, 'alt' => 'چشم‌انداز']],
        ]]]]);

        Livewire::test(PageBuilder::class, ['record' => $destination->id])
            ->callAction('importWidgets', ['source_url' => PageResource::getUrl('builder', ['record' => $source], tenant: $sourceTenant)])
            ->assertHasNoActionErrors()
            ->assertSee('بنر')
            ->call('save')
            ->assertHasNoFormErrors();

        $slide = $destination->refresh()->content[0]['data']['slides'][0];
        $disk = Storage::disk('local');
        $this->assertSame('چشم‌انداز', $slide['alt']);
        $this->assertSame(HeroBannerWidget::imageDirectory($destination), dirname($slide['image']));
        $this->assertSame($disk->get($sourceImage), $disk->get($slide['image']));
        $this->assertSame($sourceImage, $source->refresh()->content[0]['data']['slides'][0]['image']);
        $this->get(route('site.page-image', [$destination->id, basename($slide['image'])]))->assertOk();
    }

    public function test_public_and_builder_urls_cannot_import_another_branch_without_its_page_permission(): void
    {
        $tenant = Tenant::factory()->create();
        $sourceTenant = Tenant::factory()->create();
        $editor = User::factory()->create();
        $this->makeStaff($editor, $tenant);
        $this->makeStaff($editor, $sourceTenant);
        $this->roleWithPermissions('widget_editor', ['ViewAny:Page', 'View:Page', 'Update:Page']);
        $this->grantRole($editor, $tenant, 'widget_editor');
        $this->actingInPanel($editor, $tenant);
        $destination = Page::factory()->for($tenant)->create(['content' => []]);
        $source = Page::factory()->for($sourceTenant)->create(['content' => [self::htmlWidget('ویجت مبدأ')]]);

        foreach ([$source->url(), PageResource::getUrl('builder', ['record' => $source], tenant: $sourceTenant)] as $url) {
            Livewire::test(PageBuilder::class, ['record' => $destination->id])
                ->callAction('importWidgets', ['source_url' => $url])
                ->assertHasActionErrors(['source_url' => 'صفحه‌ای با این نشانی پیدا نشد یا به آن دسترسی ندارید.']);
        }

        $this->assertSame([], $destination->refresh()->content);
    }

    #[TestWith(['https://elsewhere.example/source', 'صفحه‌ای با این نشانی پیدا نشد یا به آن دسترسی ندارید.'])]
    #[TestWith(['/missing', 'صفحه‌ای با این نشانی پیدا نشد یا به آن دسترسی ندارید.'])]
    #[TestWith(['/destination', 'نشانی صفحه‌ای دیگر را وارد کنید.'])]
    #[TestWith(['/source', 'صفحهٔ مبدأ ویجتی برای درون‌ریزی ندارد.'])]
    public function test_unusable_source_addresses_leave_the_destination_unchanged(string $url, string $message): void
    {
        $tenant = Tenant::factory()->create();
        $tenant->makePrimary();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);
        $content = [self::htmlWidget('ویجت موجود')];
        $destination = Page::factory()->for($tenant)->create(['path' => '/destination', 'content' => $content]);
        Page::factory()->for($tenant)->create(['path' => '/source']);

        Livewire::test(PageBuilder::class, ['record' => $destination->id])
            ->callAction('importWidgets', ['source_url' => $url])
            ->assertHasActionErrors(['source_url' => $message]);

        $this->assertEquals($content, $destination->refresh()->content);
    }

    public function test_a_missing_banner_image_leaves_neither_widgets_nor_partial_image_copies(): void
    {
        $disk = Storage::fake('local');
        $tenant = Tenant::factory()->create();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);
        $destination = Page::factory()->for($tenant)->create(['content' => []]);
        $source = Page::factory()->for($tenant)->create();
        $directory = HeroBannerWidget::imageDirectory($source);
        $disk->put($directory.'/available.png', 'test image');
        $source->update(['content' => [['type' => 'hero-banner', 'data' => [
            'slides' => [
                ['image' => $directory.'/available.png'],
                ['image' => $directory.'/missing.png'],
            ],
        ]]]]);

        Livewire::test(PageBuilder::class, ['record' => $destination->id])
            ->callAction('importWidgets', ['source_url' => $source->url()])
            ->assertHasActionErrors(['source_url' => 'کپی یکی از تصاویر ویجت‌ها انجام نشد. تصویر را در صفحهٔ مبدأ بررسی کنید.']);

        $this->assertSame([], $destination->refresh()->content);
        $this->assertSame([], $disk->allFiles(HeroBannerWidget::imageDirectory($destination)));
        $disk->assertExists($directory.'/available.png');
    }

    public function test_a_stale_builder_cannot_save_over_widget_changes_after_importing(): void
    {
        $tenant = Tenant::factory()->create();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);
        $destination = Page::factory()->for($tenant)->create(['content' => []]);
        $source = Page::factory()->for($tenant)->create(['content' => [self::htmlWidget('ویجت مبدأ')]]);
        $builder = Livewire::test(PageBuilder::class, ['record' => $destination->id]);
        $newContent = [self::htmlWidget('ویجت تازه')];
        $destination->update(['content' => $newContent]);

        $builder->callAction('importWidgets', ['source_url' => $source->url()])
            ->assertHasNoActionErrors()
            ->call('save')
            ->assertHasErrors(['data.content']);

        $this->assertEquals($newContent, $destination->refresh()->content);
    }

    public function test_widgets_go_into_their_column_and_only_switched_on_sidebars_show_on_the_site(): void
    {
        Builder::fake();
        $tenant = Tenant::factory()->create();
        $tenant->makePrimary();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);
        $page = Page::factory()->for($tenant)->create([
            'path' => '/columns',
            'content' => [self::htmlWidget('اصلی')],
            'left_sidebar_content' => [self::htmlWidget('چپ')],
        ]);

        // Both sidebars are always in the builder, even when switched off.
        $this->get(PageResource::getUrl('builder', ['record' => $page], tenant: $tenant))
            ->assertOk()
            ->assertSeeInOrder(['سایدبار راست', 'محتوای اصلی', 'سایدبار چپ']);

        $rendered = Widgets::render($page);
        $this->assertNull($rendered['rightSidebar']);
        $this->assertNull($rendered['leftSidebar']);
        $this->assertSame('<p>محتوا</p>', $rendered['main'][0]['props']['html']);

        Livewire::test(PageBuilder::class, ['record' => $page->id])
            ->set('data.has_right_sidebar', true)
            ->callAction(
                TestAction::make('add')->schemaComponent('right_sidebar_content')->arguments(['block' => 'html']),
                ['title' => 'راست', 'html' => '<p>راست</p>'],
            )
            ->assertHasNoActionErrors()
            ->call('save')
            ->assertHasNoFormErrors();

        $page->refresh();
        $this->assertTrue($page->has_right_sidebar);
        $this->assertFalse($page->has_left_sidebar);
        $this->assertSame(['راست'], array_column(array_column($page->right_sidebar_content, 'data'), 'title'));
        // A switched-off sidebar keeps its widgets.
        $this->assertSame(['چپ'], array_column(array_column($page->left_sidebar_content, 'data'), 'title'));

        $this->get('/columns')->assertInertia(fn (AssertableInertia $inertia) => $inertia
            ->where('columns.rightSidebar.0.props.html', '<p>راست</p>')
            ->where('columns.leftSidebar', null)
            ->has('columns.main', 1));
    }

    public function test_import_copies_the_shown_columns_and_switches_on_the_sidebars_it_fills(): void
    {
        $tenant = Tenant::factory()->create();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);
        $destination = Page::factory()->for($tenant)->create(['content' => [self::htmlWidget('مقصد')]]);
        $source = Page::factory()->for($tenant)->create([
            'content' => [self::htmlWidget('اصلی')],
            'has_right_sidebar' => true,
            'right_sidebar_content' => [self::htmlWidget('راست')],
            'has_left_sidebar' => false,
            'left_sidebar_content' => [self::htmlWidget('چپ خاموش')],
        ]);

        Livewire::test(PageBuilder::class, ['record' => $destination->id])
            ->callAction('importWidgets', ['source_url' => $source->url()])
            ->assertHasNoActionErrors()
            ->call('save')
            ->assertHasNoFormErrors();

        $destination->refresh();
        $this->assertSame(['مقصد', 'اصلی'], array_column(array_column($destination->content, 'data'), 'title'));
        $this->assertTrue($destination->has_right_sidebar);
        $this->assertSame(['راست'], array_column(array_column($destination->right_sidebar_content, 'data'), 'title'));
        $this->assertFalse($destination->has_left_sidebar);
        $this->assertSame([], $destination->left_sidebar_content);
    }

    /** @return array{type: string, data: array{title: string, is_visible: bool, html: string}} */
    private static function htmlWidget(string $title, bool $visible = true): array
    {
        return ['type' => 'html', 'data' => ['title' => $title, 'is_visible' => $visible, 'html' => '<p>محتوا</p>']];
    }
}
