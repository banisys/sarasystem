<?php

namespace App\Providers\Filament;

use App\Filament\Forms\ClockPicker;
use App\Filament\Forms\RichEditor\AdminRichEditorPlugin;
use App\Filament\Support\InitialsAvatarProvider;
use App\Filament\Support\PanelTable;
use App\Http\Controllers\SwitchPanelTenantController;
use App\Http\Middleware\MakeFilamentTenantCurrent;
use App\Models\Tenant;
use BezhanSalleh\FilamentShield\FilamentShieldPlugin;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\FontProviders\LocalFontProvider;
use Filament\Forms\Components\Builder as FormBuilder;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\View\FormsIconAlias;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Support\Colors\Color;
use Filament\Support\Facades\FilamentIcon;
use Filament\Support\Icons\Heroicon;
use Filament\Support\RawJs;
use Filament\Support\View\Components\ModalComponent;
use Filament\Tables\Columns\Column;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Table;
use Filament\Tables\View\TablesRenderHook;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Leandrocfe\FilamentApexCharts\FilamentApexChartsPlugin;
use Nwidart\Modules\Facades\Module;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        $this->configureComponentDefaults();

        // The id comes first: discovering module components needs it.
        return $this->discoverModules($panel->default()->id('admin'))
            ->path('cpadmin')
            ->navigationGroups(['کارتابل'])
            ->brandName(fn (): string => config('app.name'))
            ->tenant(Tenant::class, slugAttribute: 'slug')
            ->tenantMiddleware([
                MakeFilamentTenantCurrent::class,
            ], isPersistent: true)
            // Switching tenant from the tenant menu keeps the current page
            // (tenant-menu-same-page render hook).
            ->authenticatedTenantRoutes(fn () => Route::get('switch-tenant', SwitchPanelTenantController::class)->name('switch-tenant'))
            // No login page of its own: guests are sent to the shared /login (ADR 0004).
            // The account page is the shared Inertia one (/profile).
            ->userMenuItems([
                Action::make('account')
                    ->label('حساب کاربری')
                    ->icon(Heroicon::OutlinedUserCircle)
                    ->url(fn (): string => route('profile.edit')),
            ])
            ->colors([
                'primary' => Color::Violet,
                'danger' => Color::Rose,
                'success' => Color::Emerald,
                'warning' => Color::Amber,
            ])
            ->font('Shabnam', provider: LocalFontProvider::class)
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->defaultAvatarProvider(InitialsAvatarProvider::class)
            ->spa()
            // No global search box in the top bar; the sidebar has its own menu search.
            ->globalSearch(false)
            // The bell: e.g. a case reaching someone's cartable (ADR 0016).
            ->databaseNotifications()
            ->sidebarCollapsibleOnDesktop()
            ->renderHook(PanelsRenderHook::SIDEBAR_START, fn (): HtmlString => new HtmlString('<div id="sara-sidebar-filter-panels"></div>'))
            // Search box (with history and collapse-all) at the top of the sidebar menu.
            ->renderHook(PanelsRenderHook::SIDEBAR_NAV_START, fn (): View => view('filament.admin.sidebar-nav-search'))
            ->renderHook(PanelsRenderHook::SIDEBAR_NAV_START, fn (): View => view('filament.admin.sidebar-nav-pins'))
            // "Back to my account" bar while impersonating a user (ADR 0008).
            ->renderHook(PanelsRenderHook::BODY_START, fn (): View => view('filament.admin.impersonation-banner'))
            ->renderHook(PanelsRenderHook::BODY_START, fn (): View => view('filament.admin.disable-native-validation'))
            // Each user's full-screen choice for all modals (ADR 0060).
            ->renderHook(PanelsRenderHook::BODY_START, fn (): View => view('filament.admin.modal-size-preference'))
            // Alpine side of the clock field (ADR 0067).
            ->renderHook(PanelsRenderHook::BODY_START, fn (): View => view('filament.admin.clock-picker-script'))
            // Typing in the Jalali date fields (ADR 0233); a module runs before Alpine starts.
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): HtmlString => new HtmlString('<script type="module" src="'.e(Vite::asset('resources/js/filament/jalali-typing.js')).'"></script>'))
            // Collapsible table filters stay open across reloads when left open.
            ->renderHook(PanelsRenderHook::BODY_END, fn (): View => view('filament.admin.persist-filters-open'))
            ->renderHook(PanelsRenderHook::BODY_END, fn (): View => view('filament.admin.tenant-menu-same-page'))
            // Last touched row stays marked, including clicks on actions and text selection.
            ->renderHook(TablesRenderHook::TOOLBAR_AFTER, fn (): View => view('filament.admin.table-row-marker'))
            // Second horizontal scrollbar above every wide table.
            ->renderHook(TablesRenderHook::TOOLBAR_AFTER, fn (): View => view('filament.admin.table-top-scroll'))
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
                FilamentInfoWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ])
            ->plugins([
                // Roles are defined centrally (global, or for one tenant via the
                // team field) and assigned per tenant; the list is not tenant-scoped.
                FilamentShieldPlugin::make()
                    ->centralApp()
                    ->scopeToTenant(false)
                    // Permission sections side by side, so the long list stays short.
                    ->gridColumns(['default' => 1, 'lg' => 2, '2xl' => 3])
                    ->sectionColumnSpan(1)
                    ->resourceCheckboxListColumns(['default' => 1, 'sm' => 2]),
                FilamentApexChartsPlugin::make(),
            ]);
    }

    /**
     * Panel-wide defaults for tables and fields (ported from LMS); a
     * component's own calls run after these and can override them.
     */
    private function configureComponentDefaults(): void
    {
        // Filament draws «تراز ابتدا» / «تراز انتها» with left / right icons;
        // in a right-to-left panel start is the right side, so swap them.
        Filament::serving(function (): void {
            if (__('filament-panels::layout.direction') === 'rtl') {
                FilamentIcon::register([
                    FormsIconAlias::COMPONENTS_RICH_EDITOR_TOOLBAR_ALIGN_START => 'fi-o-align-end',
                    FormsIconAlias::COMPONENTS_RICH_EDITOR_TOOLBAR_ALIGN_END => 'fi-o-align-start',
                ]);
            }
        });

        // Configure groups as Filament discovers them, preserving their item-derived order.
        NavigationGroup::configureUsing(function (NavigationGroup $group): void {
            $label = $group->getLabel();

            if (blank($label) || Filament::getCurrentOrDefaultPanel()?->getId() !== 'admin') {
                return;
            }

            $group->icon(match ($label) {
                'آموزش سامانه' => Heroicon::OutlinedAcademicCap,
                'آزمون' => Heroicon::OutlinedClipboardDocument,
                'پیش‌ثبت‌نام' => Heroicon::OutlinedUserPlus,
                'دوره‌های خودآموز' => Heroicon::OutlinedPlayCircle,
                'قراردادها' => Heroicon::OutlinedDocumentDuplicate,
                'کارتابل' => Heroicon::OutlinedInboxStack,
                'کارکنان' => Heroicon::OutlinedIdentification,
                'کلاس‌ها' => Heroicon::OutlinedCalendarDays,
                'درس و طرح درس' => Heroicon::OutlinedBookOpen,
                'مدارک' => Heroicon::OutlinedDocumentText,
                'مدیریت سامانه' => Heroicon::OutlinedCog6Tooth,
                'مدرسه' => Heroicon::OutlinedBuildingLibrary,
                'همکاری با ما' => Heroicon::OutlinedBriefcase,
                'وب‌سایت' => Heroicon::OutlinedGlobeAlt,
                __('filament-shield::filament-shield.nav.group') => Heroicon::OutlinedUsers,
                config('madreseyeto.learner_plural_label') => Heroicon::OutlinedUserGroup,
                default => Heroicon::OutlinedFolder,
            });
        });

        NavigationItem::configureUsing(function (NavigationItem $item): void {
            $item->extraAttributes(fn (): array => Filament::getCurrentOrDefaultPanel()?->getId() === 'admin' && filled($item->getGroup())
                ? ['data-nav-pin-key' => hash('sha256', $item->getKey())]
                : [], merge: true);
        });

        // Collapsed repeater / builder items are only known to the browser;
        // without this, adding, deleting or moving an item (which re-renders
        // the list) opens every collapsed item again.
        RichEditor::configureUsing(fn (RichEditor $editor) => $editor->plugins([new AdminRichEditorPlugin]));
        Repeater::configureUsing(fn (Repeater $repeater) => $repeater->persistCollapsed());
        FormBuilder::configureUsing(fn (FormBuilder $builder) => $builder->persistCollapsed());

        Section::configureUsing(function (Section $section): void {
            if (Filament::getCurrentOrDefaultPanel()?->getId() !== 'admin') {
                return;
            }

            $isFormSection = fn (Section $section): bool => $section->isContained()
                && ! $section->isAside()
                && filled($section->getHeading())
                && filled($section->getChildSchema()?->getFlatFields(withHidden: true));

            $section->compact($isFormSection)->collapsible($isFormSection);
        });

        // Let server validation return the Persian errors instead of browser bubbles.
        Form::configureUsing(fn (Form $form) => $form->extraAttributes(['novalidate' => true], merge: true));
        Step::configureUsing(fn (Step $step) => $step->extraAttributes(['novalidate' => true], merge: true));
        Action::configureUsing(fn (Action $action) => $action->extraModalWindowAttributes(['novalidate' => true], merge: true));

        CreateAction::configureUsing(fn (CreateAction $action) => $action->icon(
            fn (CreateAction $action): ?Heroicon => $action->getLivewire() instanceof ListRecords && $action->getTable() === null
                ? Heroicon::OutlinedPlus
                : null,
        ));

        // Row actions in a dropdown in the first column, no row click (PanelTable).
        $this->app->bind(Table::class, PanelTable::class);

        // No search box (text lookups are filters, see TextFilter; a table
        // can opt back in with ->searchable()). Filters open over the sidebar.
        // Use 25 rows per page and highest record ID first for model-backed tables.
        Table::configureUsing(fn (Table $table) => $table
            ->searchable(false)
            ->filtersLayout(FiltersLayout::BeforeContentCollapsible)
            ->filtersTriggerAction(fn (Action $action): Action => $action->extraAttributes(fn (): array => $action->getTable()?->getFiltersLayout() === FiltersLayout::BeforeContentCollapsible ? [
                'x-bind:aria-expanded' => 'areFiltersOpen',
                'aria-controls' => 'sara-sidebar-filter-panels',
                'x-on:click.stop' => <<<'JS'
                    if (areFiltersOpen) {
                        areFiltersOpen = false
                        if ($store.sidebar.isOpenMobile) $store.sidebar.close()
                    } else {
                        $dispatch('sara-close-table-filters')
                        $store.sidebar.open($el)
                        areFiltersOpen = true
                    }
                    JS,
            ] : [], merge: true))
            ->defaultPaginationPageOption(25)
            ->paginationPageOptions([10, 25, 50, 100])
            ->defaultSort(fn (Builder $query): Builder => $query->orderByDesc($query->getModel()->getQualifiedKeyName()), 'desc'));

        // Modals (actions, slide-overs, confirmations) close only with the ×
        // button, not by clicking outside or pressing Escape. A modal can opt
        // back in with ->closeModalByClickingAway() / ->closeModalByEscaping().
        ModalComponent::closeButton();
        ModalComponent::closedByClickingAway(false);
        ModalComponent::closedByEscaping(false);

        // The modal view focuses its window itself, without scrolling: the
        // focus trap's own focus would scroll a tall modal's header out of view.
        ModalComponent::autofocus(false);

        // Every column can be hidden from the column manager; a column that
        // must stay visible opts out with ->toggleable(false).
        Column::configureUsing(fn (Column $column) => $column->toggleable());

        // Numeric inputs: left-to-right inside RTL forms, with thousands
        // separators. Closures, because ->numeric() is called after this runs.
        TextInput::configureUsing(function (TextInput $component): void {
            $component
                ->extraInputAttributes(
                    fn (TextInput $component): array => $component->isNumeric() ? ['dir' => 'ltr'] : [],
                    merge: true,
                )
                ->mask(fn (TextInput $component): ?RawJs => $component->isNumeric() ? RawJs::make('$money($input)') : null)
                ->stripCharacters(fn (TextInput $component): array => $component->isNumeric() ? [','] : []);
        });

        // Clocks show 24 hours (21:35), never AM / PM: the browser's native
        // time input follows the operating system, so date-time pickers use
        // Filament's own, which is 24-hour.
        DateTimePicker::configureUsing(fn (DateTimePicker $picker) => $picker->native(false));

        // Every TimePicker is our clock field: typed or picked from a panel of
        // hours and minutes (ADR 0067). Fields are made through the container.
        app()->bind(TimePicker::class, ClockPicker::class);

        // Searchable selects open with (and search within) 10 options, and
        // relationship selects preload them; non-searchable ones keep 50 so
        // no option becomes unreachable.
        Select::configureUsing(function (Select $component): void {
            $component
                ->preload(fn (Select $component): bool => $component->isSearchable())
                ->optionsLimit(fn (Select $component): int => $component->isSearchable() ? 10 : 50);
        });
    }

    /**
     * Each enabled module contributes its own resources, pages and widgets
     * from Modules/{Name}/app/Filament (docs/decisions/0005-modules.md).
     * A disabled module adds nothing; a missing directory is skipped.
     */
    private function discoverModules(Panel $panel): Panel
    {
        foreach (Module::allEnabled() as $module) {
            $name = $module->getStudlyName();

            $panel
                ->discoverResources(in: $module->getExtraPath('app/Filament/Resources'), for: "Modules\\{$name}\\Filament\\Resources")
                ->discoverPages(in: $module->getExtraPath('app/Filament/Pages'), for: "Modules\\{$name}\\Filament\\Pages")
                ->discoverWidgets(in: $module->getExtraPath('app/Filament/Widgets'), for: "Modules\\{$name}\\Filament\\Widgets");
        }

        return $panel;
    }
}
