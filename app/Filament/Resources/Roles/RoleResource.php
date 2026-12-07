<?php

declare(strict_types=1);

namespace App\Filament\Resources\Roles;

use App\Filament\Resources\Roles\Pages\CreateRole;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Filament\Resources\Roles\Pages\ListRoles;
use App\Filament\Resources\Roles\Pages\ViewRole;
use App\Filament\Support\IndependentOfTenant;
use App\Filament\Support\TextFilter;
use App\Models\Role;
use BezhanSalleh\FilamentShield\FilamentShieldPlugin;
use BezhanSalleh\FilamentShield\Support\Utils;
use BezhanSalleh\FilamentShield\Traits\HasShieldFormComponents;
use BezhanSalleh\PluginEssentials\Concerns\Resource as Essentials;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Panel;
use Filament\Resources\Pages\Page;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rules\Unique;
use Override;

class RoleResource extends Resource implements IndependentOfTenant
{
    use Essentials\BelongsToParent;
    use Essentials\BelongsToTenant;
    use Essentials\HasGlobalSearch;
    use Essentials\HasLabels;
    use Essentials\HasNavigation;
    use HasShieldFormComponents {
        getResourceEntitiesSchema as private shieldResourceEntitiesSchema;
    }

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

    #[Override]
    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make()
                    ->schema([
                        Section::make()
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

                                TextInput::make('guard_name')
                                    ->label(__('filament-shield::filament-shield.field.guard_name'))
                                    ->default(Utils::getFilamentAuthGuard())
                                    ->nullable()
                                    ->maxLength(255)
                                    ->disabled(fn (?Role $record): bool => (bool) $record?->isSystemRole()),

                                static::getSelectAllFormComponent(),

                            ])
                            ->columns([
                                'sm' => 2,
                                'lg' => 3,
                            ])
                            ->columnSpanFull(),
                    ])
                    ->columnSpanFull(),
                static::getPermissionTenantTabs(),
                static::getShieldFormComponents(),
            ]);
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
                ->map(fn (string $name): Tab => Tab::make($name)->icon(Heroicon::OutlinedBuildingOffice2))
                ->all())
            ->columnSpanFull();
    }

    /**
     * Shield's permission sections, collapsed until opened.
     *
     * @return array<int, Section>
     */
    public static function getResourceEntitiesSchema(): ?array
    {
        return array_map(fn (Section $section): Section => $section->collapsed(), static::shieldResourceEntitiesSchema() ?? []);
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
                TextColumn::make('guard_name')
                    ->badge()
                    ->color('warning')
                    ->label(__('filament-shield::filament-shield.column.guard_name')),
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
                EditAction::make(),
                DeleteAction::make()
                    ->hidden(fn (Role $record): bool => $record->isSystemRole()),
            ])
            ->checkIfRecordIsSelectableUsing(fn (Role $record): bool => ! $record->isSystemRole())
            ->toolbarActions([
                DeleteBulkAction::make(),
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
