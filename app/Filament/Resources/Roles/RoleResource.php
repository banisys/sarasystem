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
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Panel;
use Filament\Resources\Pages\Page;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rules\Unique;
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
                    ->description('این دسترسی‌ها در هر '.config('madreseyeto.tenant_label').' به کسانی داده می‌شوند که این نقش را در همان '.config('madreseyeto.tenant_label').' دارند.')
                    ->schema([
                        static::getSelectAllFormComponent(),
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
     * Ticks the permissions the role has; they are the same in every tenant (ADR 0238).
     */
    public static function setPermissionStateForRecordPermissions(Component $component, string $operation, array $permissions, ?Model $record): void
    {
        if ($record instanceof Role && $record->exists && $component->isVisible()) {
            $component->state(array_values(array_intersect(array_keys($permissions), $record->permissions->pluck('name')->all())));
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
