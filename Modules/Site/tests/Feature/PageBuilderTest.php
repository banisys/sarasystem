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
            ->assertNotified('ویجت‌ها درون‌ریزی شدند.')
            ->assertSeeHtmlInOrder(['<bdi>ویجت موجود</bdi>', '<bdi>ویجت اول</bdi>', '<bdi>ویجت مخفی</bdi>']);

        $this->assertEquals([$existingWidget, ...$sourceWidgets], $destination->refresh()->content);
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
            'slides' => [['image' => $sourceImage, 'alt' => 'چشم‌انداز']],
        ]]]]);

        Livewire::test(PageBuilder::class, ['record' => $destination->id])
            ->callAction('importWidgets', ['source_url' => PageResource::getUrl('builder', ['record' => $source], tenant: $sourceTenant)])
            ->assertHasNoActionErrors()
            ->assertSee('بنر');

        $slide = $destination->refresh()->content[0]['data']['slides'][0];
        $disk = Storage::disk('local');
        $this->assertSame('چشم‌انداز', $slide['alt']);
        $this->assertSame(HeroBannerWidget::imageDirectory($destination), dirname($slide['image']));
        $this->assertSame($disk->get($sourceImage), $disk->get($slide['image']));
        $this->assertSame($sourceImage, $source->refresh()->content[0]['data']['slides'][0]['image']);
        $this->get(route('site.hero-banner-image', [$destination->id, basename($slide['image'])]))->assertOk();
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
            ->assertHasActionErrors(['source_url' => 'کپی یکی از تصاویر بنر انجام نشد. تصویر را در صفحهٔ مبدأ بررسی کنید.']);

        $this->assertSame([], $destination->refresh()->content);
        $this->assertSame([], $disk->allFiles(HeroBannerWidget::imageDirectory($destination)));
        $disk->assertExists($directory.'/available.png');
    }

    public function test_a_stale_builder_cannot_overwrite_widget_changes_by_importing(): void
    {
        $tenant = Tenant::factory()->create();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);
        $destination = Page::factory()->for($tenant)->create(['content' => []]);
        $source = Page::factory()->for($tenant)->create(['content' => [self::htmlWidget('ویجت مبدأ')]]);
        $builder = Livewire::test(PageBuilder::class, ['record' => $destination->id]);
        $newContent = [self::htmlWidget('ویجت تازه')];
        $destination->update(['content' => $newContent]);

        $builder->callAction('importWidgets', ['source_url' => $source->url()])
            ->assertHasErrors(['data.content']);

        $this->assertEquals($newContent, $destination->refresh()->content);
    }

    public function test_widgets_go_into_the_chosen_column_and_the_site_shows_the_columns(): void
    {
        Builder::fake();
        $tenant = Tenant::factory()->create();
        $tenant->makePrimary();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);
        $page = Page::factory()->for($tenant)->create(['path' => '/columns', 'content' => [self::htmlWidget('اول')]]);

        Livewire::test(PageBuilder::class, ['record' => $page->id])
            ->assertSet('data.column_count', 1)
            ->set('data.column_count', 2)
            ->assertHasNoErrors()
            ->callAction(
                TestAction::make('add')->schemaComponent('second_column_content')->arguments(['block' => 'html']),
                ['title' => 'دوم', 'html' => '<p>دوم</p>'],
            )
            ->assertHasNoActionErrors();

        $page->refresh();
        $this->assertSame(2, $page->column_count);
        $this->assertSame(['اول'], array_column(array_column($page->content, 'data'), 'title'));
        $this->assertSame(['دوم'], array_column(array_column($page->second_column_content, 'data'), 'title'));

        $this->get('/columns')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $inertia) => $inertia
                ->has('columns', 2)
                ->where('columns.0.0.props.html', '<p>محتوا</p>')
                ->where('columns.1.0.props.html', '<p>دوم</p>'));
    }

    public function test_narrowing_the_layout_moves_widgets_of_removed_columns_to_the_end_of_the_last_column(): void
    {
        $tenant = Tenant::factory()->create();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);
        $page = Page::factory()->for($tenant)->create([
            'column_count' => 3,
            'content' => [self::htmlWidget('اول')],
            'second_column_content' => [self::htmlWidget('دوم')],
            'third_column_content' => [self::htmlWidget('سوم')],
        ]);

        Livewire::test(PageBuilder::class, ['record' => $page->id])
            ->set('data.column_count', 2)
            ->assertHasNoErrors()
            ->assertSeeHtmlInOrder(['<bdi>دوم</bdi>', '<bdi>سوم</bdi>'])
            ->set('data.column_count', 1)
            ->assertHasNoErrors();

        $page->refresh();
        $this->assertSame(1, $page->column_count);
        $this->assertSame(['اول', 'دوم', 'سوم'], array_column(array_column($page->content, 'data'), 'title'));
        $this->assertSame([], $page->second_column_content);
        $this->assertSame([], $page->third_column_content);
    }

    public function test_import_keeps_source_columns_and_puts_extra_ones_into_the_last_destination_column(): void
    {
        $tenant = Tenant::factory()->create();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);
        $destination = Page::factory()->for($tenant)->create(['column_count' => 2, 'content' => [self::htmlWidget('مقصد')]]);
        $source = Page::factory()->for($tenant)->create([
            'column_count' => 3,
            'content' => [self::htmlWidget('اول')],
            'second_column_content' => [self::htmlWidget('دوم')],
            'third_column_content' => [self::htmlWidget('سوم')],
        ]);

        Livewire::test(PageBuilder::class, ['record' => $destination->id])
            ->callAction('importWidgets', ['source_url' => $source->url()])
            ->assertHasNoActionErrors();

        $destination->refresh();
        $this->assertSame(['مقصد', 'اول'], array_column(array_column($destination->content, 'data'), 'title'));
        $this->assertSame(['دوم', 'سوم'], array_column(array_column($destination->second_column_content, 'data'), 'title'));
    }

    /** @return array{type: string, data: array{title: string, is_visible: bool, html: string}} */
    private static function htmlWidget(string $title, bool $visible = true): array
    {
        return ['type' => 'html', 'data' => ['title' => $title, 'is_visible' => $visible, 'html' => '<p>محتوا</p>']];
    }
}
