<?php

declare(strict_types=1);

namespace App\Filament\Resources\Roles;

use App\Filament\Concerns\OnlyInPrimaryTenant;
use App\Filament\Resources\Roles\Pages\CreateRole;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Filament\Resources\Roles\Pages\ListRoles;
use App\Filament\Resources\Roles\Pages\ViewRole;
use App\Filament\Support\FlatShieldPermissionSections;
use App\Filament\Support\TextFilter;
use App\Models\Role;
use BezhanSalleh\FilamentShield\FilamentShieldPlugin;
use BezhanSalleh\FilamentShield\Support\Utils;
use BezhanSalleh\FilamentShield\Traits\HasShieldFormComponents;
use BezhanSalleh\PluginEssentials\Concerns\Resource as Essentials;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Panel;
use Filament\Resources\Pages\Page;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rules\Unique;
use Livewire\Component as Livewire;
use Override;

/**
 * Roles are organization-wide, so they are managed in the head office's
 * panel only, like other organization-wide definitions.
 */
class RoleResource extends Resource
{
    use Essentials\BelongsToParent;
    use Essentials\BelongsToTenant;
    use Essentials\HasGlobalSearch;
    use Essentials\HasLabels;
    use Essentials\HasNavigation;
    use FlatShieldPermissionSections;
    use HasShieldFormComponents {
        getCheckboxListFormComponent as private shieldCheckboxListFormComponent;
        getResourceEntitiesSchema as private shieldResourceEntitiesSchema;
    }
    use OnlyInPrimaryTenant;

    protected static ?string $recordTitleAttribute = 'name';

    /**
     * @var array<string, Closure(): iterable<Action>>
     */
    protected static array $headerActionFactories = [];

    /**
     * Let a module add buttons to the roles list's header, e.g. the pyramid of
     * roles (ADR 0057). Registering a name again replaces it.
     *
     * @param  Closure(): iterable<Action>  $callback
     */
    public static function addHeaderActionsUsing(string $name, Closure $callback): void
    {
        static::$headerActionFactories[$name] = $callback;
    }

    /**
     * @return list<Action>
     */
    public static function moduleHeaderActions(): array
    {
        return collect(static::$headerActionFactories)->flatMap(fn (Closure $callback): iterable => $callback())->values()->all();
    }

    /**
     * Page titles and breadcrumbs show the role's Persian label, not its key.
     */
    public static function getRecordTitle(?Model $record): ?string
    {
        return $record instanceof Role ? $record->display_name : null;
    }

    #[Override]
    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('مشخصات نقش')
                    ->schema([
                        TextInput::make('name')
                            ->label(__('filament-shield::filament-shield.field.name'))
                            ->unique(
                                ignoreRecord: true, /** @phpstan-ignore-next-line */
                                modifyRuleUsing: fn (Unique $rule): Unique => $rule->whereNull(Utils::getTenantModelForeignKey())
                            )
                            ->required()
                            ->maxLength(255)
                            ->disabled(fn (?Role $record): bool => (bool) $record?->isSystemRole())
                            ->helperText('کلید فنی انگلیسی که در کد استفاده می‌شود؛ مثلاً teacher')
                            ->extraInputAttributes(['dir' => 'ltr']),

                        TextInput::make('label')
                            ->label('عنوان')
                            ->helperText('نامی که کاربران می‌بینند؛ مثلاً «معلم»')
                            ->maxLength(255),

                        Toggle::make('grants_admin_panel')
                            ->label('ورود به پنل مدیریت')
                            ->helperText(fn (?Role $record): string => $record?->isSuperAdminRole()
                                ? 'مدیر کل سیستم همیشه به پنل مدیریت همه‌ی '.config('madreseyeto.tenant_label').'‌ها وارد می‌شود.'
                                : 'دارندگان این نقش به پنل مدیریت '.config('madreseyeto.tenant_label').'‌هایی وارد می‌شوند که این نقش را در آن‌ها دارند. نقش‌های فراگیر و والد را خاموش بگذارید.')
                            ->afterStateHydrated(fn (Toggle $component, ?Role $record) => $record?->isSuperAdminRole() ? $component->state(true) : null)
                            ->disabled(fn (?Role $record): bool => (bool) $record?->isSuperAdminRole())
                            ->dehydrated(fn (?Role $record): bool => ! $record?->isSuperAdminRole())
                            ->columnSpanFull(),

                        // Always the panel's guard; kept out of sight.
                        Hidden::make('guard_name')
                            ->default(Utils::getFilamentAuthGuard()),
                    ])
                    ->columns(['sm' => 2])
                    ->columnSpanFull(),
                Section::make('دسترسی‌ها')
                    ->description(fn (Page $livewire): ?string => method_exists($livewire, 'activePermissionTenant')
                        ? 'دسترسی‌های این نقش در «'.CreateRole::permissionTenants()->get((int) $livewire->activePermissionTenant()).'». برای شعبه‌ی دیگر، تب آن را باز کنید.'
                        : null)
                    ->schema([
                        static::getPermissionTenantTabs(),
                        Grid::make(['default' => 1, 'sm' => 2])
                            ->schema([
                                static::getSelectAllFormComponent(),
                                Actions::make([static::copyPermissionsAction()])
                                    ->key('copyPermissionsActions')
                                    ->alignEnd(),
                            ]),
                        static::getShieldFormComponents(),
                    ])
                    ->columnSpanFull(),
            ]);
    }

    /**
     * The permissions without Shield's tabs (FlatShieldPermissionSections).
     */
    public static function getShieldFormComponents(): Component
    {
        return static::flatShieldPermissionSections();
    }

    /**
     * One tab per active tenant; the permissions below are the selected
     * tenant's (ADR 0202).
     */
    public static function getPermissionTenantTabs(): Component
    {
        return Tabs::make('permissionTenants')
            ->label('دسترسی‌های شعبه')
            ->key('permissionTenants')
            ->livewireProperty(function (Page $livewire): string {
                if ($livewire instanceof CreateRole || $livewire instanceof EditRole || $livewire instanceof ViewRole) {
                    $livewire->activePermissionTenant();
                }

                return 'permissionTenant';
            })
            ->tabPanels(false)
            ->tabs(fn (): array => CreateRole::permissionTenants()
                ->map(fn (string $name): Tab => Tab::make($name))
                ->all())
            ->columnSpanFull();
    }

    /**
     * Fills the open tenant tab with another tenant's permissions (ADR 0202).
     */
    public static function copyPermissionsAction(): Action
    {
        return Action::make('copyPermissions')
            ->label('کپی دسترسی‌ها از شعبه‌ی دیگر')
            ->icon(Heroicon::OutlinedDocumentDuplicate)
            ->color('gray')
            ->visible(fn (string $operation): bool => $operation !== 'view' && CreateRole::permissionTenants()->count() > 1)
            ->modalHeading(fn (Page $livewire): string => 'کپی دسترسی‌ها به «'.CreateRole::permissionTenants()->get((int) $livewire->activePermissionTenant()).'»')
            ->modalDescription('دسترسی‌های این تب با دسترسی‌های شعبه‌ی انتخاب‌شده جایگزین می‌شوند. برای ثبت، فرم را ذخیره کنید.')
            ->modalSubmitActionLabel('کپی')
            ->schema([
                Select::make('source')
                    ->label('شعبه‌ی مبدأ')
                    ->options(fn (Page $livewire): array => CreateRole::permissionTenants()->except((int) $livewire->activePermissionTenant())->all())
                    ->required(),
            ])
            ->action(fn (array $data, Page $livewire) => $livewire->copyPermissionsFrom((string) $data['source']));
    }

    /**
     * Shield's version, without the form's actions (the copy button).
     */
    public static function toggleSelectAllViaEntities(Livewire $livewire, Set $set): void
    {
        $set('select_all', static::permissionCheckboxLists($livewire)
            ->every(fn (CheckboxList $field): bool => count($field->getOptions()) === count(array_unique((array) $field->getState()))));
    }

    /**
     * Shield's version, without the form's actions (the copy button).
     */
    public static function toggleEntitiesViaSelectAll(Livewire $livewire, Set $set, bool $state): void
    {
        static::permissionCheckboxLists($livewire)->each(fn (CheckboxList $field) => $state
            ? $set($field->getName(), array_keys($field->getOptions()))
            : $field->state([]));
    }

    /**
     * @return Collection<int, CheckboxList>
     */
    private static function permissionCheckboxLists(Livewire $livewire): Collection
    {
        /** @phpstan-ignore-next-line */
        return collect($livewire->form->getFlatComponents(withActions: false))->whereInstanceOf(CheckboxList::class)->values();
    }

    /**
     * Shield's permission sections without the technical model path.
     *
     * @return array<int, Section>
     */
    public static function getResourceEntitiesSchema(): ?array
    {
        return array_map(fn (Section $section): Section => $section->description(null), static::shieldResourceEntitiesSchema() ?? []);
    }

    /**
     * Shield's checkbox list, sent with the next request instead of on every
     * click, so ticking a permission doesn't re-render the whole form.
     */
    public static function getCheckboxListFormComponent(string $name, array $options, bool $searchable = true, array|int|string|null $columns = null, array|int|string|null $columnSpan = null): Component
    {
        /** @var CheckboxList $field */
        $field = static::shieldCheckboxListFormComponent($name, $options, $searchable, $columns, $columnSpan);

        return $field->live(false);
    }

    /**
     * Ticks the permissions the role has in the tenant whose tab is open.
     */
    public static function setPermissionStateForRecordPermissions(Component $component, string $operation, array $permissions, ?Model $record): void
    {
        $page = $component->getLivewire();

        if (($page instanceof CreateRole || $page instanceof EditRole || $page instanceof ViewRole) && $component->isVisible()) {
            $component->state(array_values(array_intersect(array_keys($permissions), $page->permissionNamesFor($page->activePermissionTenant()))));
        }
    }

    #[Override]
    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('label')
                    ->weight(FontWeight::Medium)
                    ->label('عنوان')
                    ->state(fn (Role $record): string => $record->display_name),
                TextColumn::make('name')
                    ->label(__('filament-shield::filament-shield.column.name'))
                    ->fontFamily(FontFamily::Mono)
                    ->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('grants_admin_panel_entry')
                    ->label('ورود به پنل مدیریت')
                    ->headerTooltip('مجوز ورود با این نقش به‌تنهایی. نقش‌های دیگر و دسترسی مستقیم کاربر هم می‌توانند مجوز ورود بدهند.')
                    ->state(fn (Role $record): bool => $record->allowsAdminPanel())
                    ->boolean()
                    ->tooltip(fn (bool $state): string => $state ? 'دارد' : 'ندارد'),
                TextColumn::make('permissions_count')
                    ->badge()
                    ->label(__('filament-shield::filament-shield.column.permissions'))
                    ->counts('permissions')
                    ->color('primary'),
                TextColumn::make('updated_at')
                    ->label(__('filament-shield::filament-shield.column.updated_at'))
                    ->jalaliDateTime(),
            ])
            ->filters([
                TextFilter::make('label')->label('عنوان')->attributes(['label', 'name']),
            ])
            ->recordActions([
                EditAction::make()->label('دسترسی‌ها'),
                DeleteAction::make()
                    ->hidden(fn (Role $record): bool => $record->isSystemRole()),
            ]);
    }

    #[Override]
    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRoles::route('/'),
            'create' => CreateRole::route('/create'),
            'view' => ViewRole::route('/{record}'),
            'edit' => EditRole::route('/{record}/edit'),
        ];
    }

    #[Override]
    public static function getModel(): string
    {
        return Utils::getRoleModel();
    }

    public static function getSlug(?Panel $panel = null): string
    {
        return Utils::getResourceSlug();
    }

    public static function getCluster(): ?string
    {
        return Utils::getResourceCluster();
    }

    public static function getEssentialsPlugin(): ?FilamentShieldPlugin
    {
        return FilamentShieldPlugin::get();
    }
}
