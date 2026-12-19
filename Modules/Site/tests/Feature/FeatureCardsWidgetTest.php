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

class FeatureCardsWidgetTest extends TestCase
{
    use InteractsWithTenants, RefreshDatabase;

    public function test_editor_saves_cards_in_order_and_the_public_page_renders_them(): void
    {
        Builder::fake();
        Repeater::fake();
        $tenant = Tenant::factory()->create();
        $tenant->makePrimary();
        $page = Page::factory()->for($tenant)->create(['path' => '/about-us', 'is_published' => true]);
        $otherPage = Page::factory()->for(Tenant::factory()->create())->create();
        $this->roleWithPermissions('site_editor', ['ViewAny:Page', 'View:Page', 'Update:Page']);
        $editor = User::factory()->create();
        $this->makeStaff($editor, $tenant);
        $this->grantRole($editor, $tenant, 'site_editor');
        $this->actingInPanel($editor, $tenant);

        $this->get(PageResource::getUrl('builder', ['record' => $otherPage], tenant: $tenant))
            ->assertNotFound();

        $cards = [
            ['title' => 'شروع یادگیری', 'description' => 'دوره‌ها را ببینید.', 'href' => '/courses', 'icon' => 'academic', 'color' => 'teal'],
            ['title' => 'منابع', 'description' => 'منابع آموزشی', 'href' => null, 'icon' => 'document', 'color' => 'amber'],
        ];
        $form = Livewire::test(PageBuilder::class, ['record' => $page->id])
            ->mountAction(TestAction::make('add')->schemaComponent('content')->arguments(['block' => 'feature-cards']))
            ->fillForm([
                'title' => 'معرفی سایت',
                'heading' => 'آموزش، رشد و موفقیت',
                'padding_percentage' => -1,
                'padding_top_percentage' => -0.5,
                'padding_bottom_percentage' => 25.5,
                'cards' => [[...$cards[0], 'href' => 'javascript:alert(1)'], $cards[1]],
            ])
            ->callMountedAction()
            ->assertHasActionErrors([
                'cards.0.href',
                'padding_percentage' => 'min',
                'padding_top_percentage' => 'min',
                'padding_bottom_percentage' => 'max',
            ]);

        $form->fillForm([
            'cards' => $cards,
            'padding_percentage' => '25.5',
            'padding_top_percentage' => '2.5',
            'padding_bottom_percentage' => '5.5',
        ])
            ->callMountedAction()
            ->assertHasActionErrors(['padding_percentage' => 'max']);

        $form->fillForm(['padding_percentage' => '12.5'])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEquals($cards, $page->fresh()->content[0]['data']['cards']);
        $this->get('/about-us')->assertInertia(fn (AssertableInertia $props) => $props
            ->component('Site::Page')
            ->where('columns.main', [
                [
                    'component' => 'FeatureCards',
                    'title' => null,
                    'paddingPercentage' => 12.5,
                    'paddingTopPercentage' => 2.5,
                    'paddingBottomPercentage' => 5.5,
                    'props' => ['heading' => 'آموزش، رشد و موفقیت', 'cards' => $cards],
                ],
            ]));
    }
}
