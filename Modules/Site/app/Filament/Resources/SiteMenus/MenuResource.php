<?php

namespace Modules\Site\Filament\Resources\SiteMenus;

use App\Filament\Support\IndependentOfTenant;
use App\Models\Scopes\TenantScope;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Modules\Site\Filament\Resources\SiteMenus\Pages\ListMenus;
use Modules\Site\Filament\Resources\SiteMenus\Pages\MenuItems;
use Modules\Site\Filament\Resources\SiteMenus\Schemas\MenuForm;
use Modules\Site\Filament\Resources\SiteMenus\Tables\MenusTable;
use Modules\Site\Models\Menu;
use Modules\Site\Policies\MenuPolicy;
use UnitEnum;

/**
 * Menus across the branches the editor can manage (ADR 0191).
 */
class MenuResource extends Resource implements IndependentOfTenant
{
    protected static ?string $model = Menu::class;

    protected static bool $isScopedToTenant = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBars3;

    protected static string|UnitEnum|null $navigationGroup = 'وب‌سایت';

    protected static ?string $slug = 'menus';

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $modelLabel = 'منو';

    protected static ?string $pluralModelLabel = 'منوها';

    /** @return Builder<Menu> */
    public static function getEloquentQuery(): Builder
    {
        /** @var User|null $user */
        $user = auth()->user();
        $query = parent::getEloquentQuery()->withoutGlobalScope(TenantScope::class)->with('tenant');

        if ($user?->isSuperAdmin()) {
            return $query;
        }

        $tenantIds = $user ? array_keys(MenuPolicy::tenantOptions($user, 'ViewAny:Menu')) : [];

        return $query->whereIn('site_menus.tenant_id', $tenantIds);
    }

    public static function form(Schema $schema): Schema
    {
        return MenuForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return MenusTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMenus::route('/'),
            'items' => MenuItems::route('/{record}/items'),
        ];
    }
}
