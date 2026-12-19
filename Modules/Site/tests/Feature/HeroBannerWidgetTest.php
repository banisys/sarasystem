<?php

namespace Modules\Site\Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Livewire\Livewire;
use Modules\Site\Filament\Resources\SitePages\Pages\PageBuilder;
use Modules\Site\Models\Page;
use Modules\Site\Widgets\HeroBannerWidget;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class HeroBannerWidgetTest extends TestCase
{
    use InteractsWithTenants, RefreshDatabase;

    public function test_editor_chooses_and_inserts_a_hero_with_reorderable_images(): void
    {
        Builder::fake();
        Repeater::fake();
        Storage::fake('local');
        $tenant = Tenant::factory()->create();
        $this->roleWithPermissions('site_editor', ['ViewAny:Page', 'View:Page', 'Update:Page']);
        $editor = User::factory()->create();
        $this->makeStaff($editor, $tenant);
        $this->grantRole($editor, $tenant, 'site_editor');
        $this->actingInPanel($editor, $tenant);
        $page = Page::factory()->for($tenant)->create([
            'content' => [
                ['type' => 'html', 'data' => ['title' => 'معرفی', 'html' => '<p>اول</p>']],
                ['type' => 'html', 'data' => ['title' => 'خبرها', 'html' => '<p>آخر</p>']],
            ],
        ]);

        Livewire::test(PageBuilder::class, ['record' => $page->id])
            ->call('mountAction', 'chooseWidget', ['afterItem' => '0'], ['schemaComponent' => 'form.content', 'recordKey' => (string) $page->id])
            ->assertSet('mountedActions.0.name', 'chooseWidget')
            ->call('replaceMountedAction', 'addBetween', ['block' => 'hero-banner', 'afterItem' => '0'], ['schemaComponent' => 'form.content'])
            ->assertMountedActionModalSee('محتوا')
            ->assertMountedActionModalSee('اسلایدر')
            ->assertMountedActionModalSee('نمایش')
            ->assertMountedActionModalSee('فاصله‌ها')
            ->fillForm([
                'title' => 'بنر صفحه',
                'heading' => 'به سایت خوش آمدید',
                'slider_side' => 'right',
                'padding_percentage' => '2.5',
                'description' => 'متن معرفی',
                'slides' => [
                    ['image' => [UploadedFile::fake()->image('first.png')], 'alt' => 'تصویر یک'],
                    ['image' => [UploadedFile::fake()->image('second.png')], 'alt' => 'تصویر دو', 'href' => '/about-us'],
                ],
            ])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->call('save')
            ->assertHasNoFormErrors();

        $content = $page->refresh()->content;
        $this->assertSame(['html', 'hero-banner', 'html'], array_column($content, 'type'));
        $this->assertSame('right', $content[1]['data']['slider_side']);
        $this->assertSame(2.5, $content[1]['data']['padding_percentage']);
        $this->assertSame(['تصویر یک', 'تصویر دو'], array_column($content[1]['data']['slides'], 'alt'));
        Storage::disk('local')->assertExists(array_column($content[1]['data']['slides'], 'image'));

        Livewire::test(PageBuilder::class, ['record' => $page->id])
            ->callAction(TestAction::make('edit')->schemaComponent('content')->arguments(['item' => '1']), [
                'description' => 'متن ویرایش‌شده',
                'padding_percentage' => '5.5',
            ])
            ->assertHasNoActionErrors()
            ->call('save')
            ->assertHasNoFormErrors();

        $content[1]['data']['description'] = 'متن ویرایش‌شده';
        $content[1]['data']['padding_percentage'] = 5.5;
        $this->assertSame($content, $page->refresh()->content);
    }

    public function test_public_hero_only_serves_images_referenced_by_its_own_visible_widget(): void
    {
        Storage::fake('local');
        $tenant = Tenant::factory()->create();
        $tenant->makePrimary();
        $page = Page::factory()->for($tenant)->create(['path' => '/introducing-us', 'is_published' => true]);
        $otherPage = Page::factory()->for(Tenant::factory()->create())->create();
        $image = UploadedFile::fake()->image('banner.png')->storeAs(HeroBannerWidget::imageDirectory($page), 'banner.png', 'local');
        $otherImage = UploadedFile::fake()->image('foreign.png')->storeAs(HeroBannerWidget::imageDirectory($otherPage), 'foreign.png', 'local');
        $data = [
            'heading' => 'بنر سایت',
            'slider_side' => 'right',
            'slides' => [
                ['image' => $image, 'alt' => 'بنر', 'href' => '/about-us'],
                ['image' => $otherImage, 'alt' => 'تصویر شعبهٔ دیگر'],
            ],
        ];
        $page->update(['content' => [['type' => 'hero-banner', 'data' => $data]]]);
        $imageUrl = route('site.page-image', [$page->id, 'banner.png']);
        $this->get('/introducing-us')->assertInertia(fn (AssertableInertia $props) => $props
            ->component('Site::Page')
            ->where('columns.main.0.component', 'HeroBanner')
            ->where('columns.main.0.props.heading', 'بنر سایت')
            ->where('columns.main.0.props.sliderSide', 'right')
            ->has('columns.main.0.props.slides', 1)
            ->where('columns.main.0.props.slides.0', ['image' => $imageUrl, 'alt' => 'بنر', 'href' => '/about-us']));
        $this->get($imageUrl)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get(route('site.page-image', [$page->id, 'foreign.png']))->assertNotFound();

        $page->update(['is_published' => false]);
        $this->get($imageUrl)->assertNotFound();
        $page->update(['is_published' => true, 'content' => [['type' => 'hero-banner', 'data' => [...$data, 'is_visible' => false]]]]);
        $this->get($imageUrl)->assertNotFound();
    }
}
