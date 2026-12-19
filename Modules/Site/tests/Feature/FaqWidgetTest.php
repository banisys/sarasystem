<?php

namespace Modules\Site\Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Livewire\Livewire;
use Modules\Site\Filament\Resources\SitePages\PageResource;
use Modules\Site\Filament\Resources\SitePages\Pages\PageBuilder;
use Modules\Site\Models\Page;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class FaqWidgetTest extends TestCase
{
    use InteractsWithTenants, RefreshDatabase;

    public function test_an_editor_publishes_an_ordered_faq_for_their_own_branch_from_the_widget_modal(): void
    {
        Builder::fake();
        Repeater::fake();
        $tenant = Tenant::factory()->create();
        $tenant->makePrimary();
        $page = Page::factory()->for($tenant)->create(['path' => '/faq', 'is_published' => true]);
        $otherPage = Page::factory()->for(Tenant::factory()->create())->create();
        $this->roleWithPermissions('site_editor', ['ViewAny:Page', 'View:Page', 'Update:Page']);
        $editor = User::factory()->create();
        $this->makeStaff($editor, $tenant);
        $this->grantRole($editor, $tenant, 'site_editor');
        $this->actingInPanel($editor, $tenant);

        $this->get(PageResource::getUrl('builder', ['record' => $otherPage], tenant: $tenant))->assertNotFound();

        $items = [
            ['question' => 'دوره‌ها چه زمانی شروع می‌شوند؟', 'answer' => 'ابتدای هر ماه.'],
            ['question' => 'چطور ثبت‌نام کنم؟', 'answer' => 'از طریق فرم ثبت‌نام.'],
        ];

        Livewire::test(PageBuilder::class, ['record' => $page->id])
            ->mountAction(TestAction::make('add')->schemaComponent('content')->arguments(['block' => 'faq']))
            ->fillForm(['title' => 'راهنما', 'heading' => 'پرسش‌های دوره‌ها', 'items' => [['question' => $items[0]['question'], 'answer' => '']]])
            ->callMountedAction()
            ->assertHasActionErrors(['items.0.answer' => 'required'])
            ->fillForm(['items' => $items, 'padding_percentage' => '8'])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->call('save')
            ->assertHasNoFormErrors();

        $this->get('/faq')->assertInertia(fn (AssertableInertia $props) => $props
            ->component('Site::Page')
            ->where('columns.main.0.component', 'Faq')
            ->where('columns.main.0.paddingPercentage', 8)
            ->where('columns.main.0.props', ['heading' => 'پرسش‌های دوره‌ها', 'items' => $items]));
    }
}
