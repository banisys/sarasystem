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
use Modules\Site\Widgets\Widget;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

/**
 * Text and image, link list, call to action and contact widgets (ADR 0243).
 */
class ContentWidgetsTest extends TestCase
{
    use InteractsWithTenants, RefreshDatabase;

    public function test_text_and_image_saves_an_uploaded_image_that_only_its_shown_page_serves(): void
    {
        Storage::fake('local');
        Builder::fake();
        $tenant = Tenant::factory()->create();
        $tenant->makePrimary();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);
        $page = Page::factory()->for($tenant)->create(['path' => '/about-us', 'is_published' => true]);

        Livewire::test(PageBuilder::class, ['record' => $page->id])
            ->mountAction(TestAction::make('add')->schemaComponent('content')->arguments(['block' => 'text-image']))
            ->fillForm(['title' => 'معرفی', 'heading' => 'درباره ما', 'text' => 'متن معرفی', 'button_label' => 'بیشتر', 'href' => ''])
            ->callMountedAction()
            ->assertHasActionErrors(['href' => 'required_with'])
            ->fillForm([
                'href' => '/contact',
                'image' => [UploadedFile::fake()->image('team.png')],
                'alt' => 'تیم ما',
                'image_side' => 'right',
            ])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->call('save')
            ->assertHasNoFormErrors();

        $data = $page->refresh()->content[0]['data'];
        Storage::disk('local')->assertExists($data['image']);
        $imageUrl = route('site.page-image', [$page->id, basename($data['image'])]);

        $this->get('/about-us')->assertInertia(fn (AssertableInertia $inertia) => $inertia
            ->where('columns.main.0.component', 'TextImage')
            ->where('columns.main.0.props', [
                'heading' => 'درباره ما',
                'text' => 'متن معرفی',
                'image' => $imageUrl,
                'alt' => 'تیم ما',
                'imageSide' => 'right',
                'button' => ['label' => 'بیشتر', 'href' => '/contact'],
            ]));
        $this->get($imageUrl)->assertOk();

        // A hidden widget's image is not served.
        $page->update(['content' => [['type' => 'text-image', 'data' => [...$data, 'is_visible' => false]]]]);
        $this->get($imageUrl)->assertNotFound();
    }

    public function test_import_copies_a_text_and_image_widget_image_for_the_destination(): void
    {
        $disk = Storage::fake('local');
        $tenant = Tenant::factory()->create();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);
        $source = Page::factory()->for($tenant)->create();
        $destination = Page::factory()->for($tenant)->create(['content' => []]);
        $image = UploadedFile::fake()->image('team.png')->storeAs(Widget::imageDirectory($source), 'team.png', 'local');
        $source->update(['content' => [
            ['type' => 'text-image', 'data' => ['title' => 'با تصویر', 'text' => 'متن', 'image' => $image, 'image_side' => 'left']],
            ['type' => 'text-image', 'data' => ['title' => 'بی‌تصویر', 'text' => 'متن', 'image_side' => 'left']],
        ]]);

        Livewire::test(PageBuilder::class, ['record' => $destination->id])
            ->callAction('importWidgets', ['source_url' => $source->url()])
            ->assertHasNoActionErrors()
            ->call('save')
            ->assertHasNoFormErrors();

        [$copied, $withoutImage] = array_column($destination->refresh()->content, 'data');
        $this->assertSame(Widget::imageDirectory($destination), dirname($copied['image']));
        $this->assertSame($disk->get($image), $disk->get($copied['image']));
        $this->assertEmpty($withoutImage['image'] ?? null);
    }

    public function test_link_list_and_call_to_action_show_only_safe_links(): void
    {
        $tenant = Tenant::factory()->create();
        $tenant->makePrimary();
        Page::factory()->for($tenant)->create(['path' => '/start', 'is_published' => true, 'content' => [
            ['type' => 'link-list', 'data' => ['title' => 'دسترسی', 'heading' => 'دسترسی سریع', 'links' => [
                ['label' => 'ثبت‌نام', 'href' => '/register', 'icon' => 'academic'],
                ['label' => 'خطرناک', 'href' => 'javascript:alert(1)', 'icon' => 'book'],
                ['label' => 'بی‌آیکن', 'href' => 'https://example.com', 'icon' => 'unknown'],
            ]]],
            ['type' => 'call-to-action', 'data' => ['title' => 'ثبت‌نام', 'heading' => 'همین حالا ثبت‌نام کنید', 'color' => 'unknown', 'buttons' => [
                ['label' => 'ثبت‌نام', 'href' => '/register'],
                ['label' => 'خطرناک', 'href' => 'javascript:alert(1)'],
            ]]],
        ]]);

        $this->get('/start')->assertInertia(fn (AssertableInertia $inertia) => $inertia
            ->where('columns.main.0.component', 'LinkList')
            ->where('columns.main.0.props', ['heading' => 'دسترسی سریع', 'links' => [
                ['label' => 'ثبت‌نام', 'href' => '/register', 'icon' => 'academic'],
                ['label' => 'بی‌آیکن', 'href' => 'https://example.com', 'icon' => 'link'],
            ]])
            ->where('columns.main.1.component', 'CallToAction')
            ->where('columns.main.1.props', [
                'heading' => 'همین حالا ثبت‌نام کنید',
                'description' => '',
                'color' => 'brand',
                'buttons' => [['label' => 'ثبت‌نام', 'href' => '/register']],
            ]));
    }

    public function test_call_to_action_needs_a_button_and_link_list_needs_valid_links(): void
    {
        Builder::fake();
        Repeater::fake();
        $tenant = Tenant::factory()->create();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);
        $page = Page::factory()->for($tenant)->create();

        Livewire::test(PageBuilder::class, ['record' => $page->id])
            ->callAction(
                TestAction::make('add')->schemaComponent('content')->arguments(['block' => 'call-to-action']),
                ['title' => 'دعوت', 'heading' => 'بیایید', 'buttons' => []],
            )
            ->assertHasActionErrors(['buttons' => 'min']);

        Livewire::test(PageBuilder::class, ['record' => $page->id])
            ->callAction(
                TestAction::make('add')->schemaComponent('content')->arguments(['block' => 'link-list']),
                ['title' => 'لینک‌ها', 'links' => [['label' => 'بد', 'href' => 'javascript:alert(1)', 'icon' => 'link']]],
            )
            ->assertHasActionErrors(['links.0.href']);
    }

    public function test_contact_falls_back_to_the_branch_details_and_shows_only_an_https_map(): void
    {
        $tenant = Tenant::factory()->create(['address' => 'تهران، خیابان آزادی', 'phone' => '۰۲۱-۱۲۳۴']);
        $tenant->makePrimary();
        Page::factory()->for($tenant)->create(['path' => '/contact', 'is_published' => true, 'content' => [
            ['type' => 'contact', 'data' => ['title' => 'تماس', 'heading' => 'تماس با ما', 'email' => 'info@example.com', 'hours' => 'شنبه تا چهارشنبه', 'map_url' => 'https://maps.example.com/embed?x=1']],
            ['type' => 'contact', 'data' => ['title' => 'شعبه دیگر', 'address' => 'اصفهان', 'phone' => '+98 31 5555', 'email' => 'not-an-email', 'map_url' => 'http://maps.example.com']],
        ]]);

        $this->get('/contact')->assertInertia(fn (AssertableInertia $inertia) => $inertia
            ->where('columns.main.0.component', 'Contact')
            ->where('columns.main.0.props', [
                'heading' => 'تماس با ما',
                'address' => 'تهران، خیابان آزادی',
                'phone' => '۰۲۱-۱۲۳۴',
                'phoneHref' => 'tel:0211234',
                'email' => 'info@example.com',
                'hours' => 'شنبه تا چهارشنبه',
                'mapUrl' => 'https://maps.example.com/embed?x=1',
            ])
            ->where('columns.main.1.props.address', 'اصفهان')
            ->where('columns.main.1.props.phoneHref', 'tel:+98315555')
            ->where('columns.main.1.props.email', null)
            ->where('columns.main.1.props.mapUrl', null));
    }
}
