<?php

namespace App\Filament\Support;

use BezhanSalleh\FilamentShield\Facades\FilamentShield;
use BezhanSalleh\FilamentShield\Support\Utils;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;

/**
 * Shield's permissions without its tabs: the pages and custom permissions are
 * sections in the same grid as the resources. For classes using Shield's
 * HasShieldFormComponents; their getShieldFormComponents() returns this.
 */
trait FlatShieldPermissionSections
{
    public static function flatShieldPermissionSections(): Component
    {
        $pages = static::getPageOptions();
        $custom = FilamentShield::getCustomPermissions(static::shield()->hasLocalizedPermissionLabels());

        return Grid::make()
            ->schema([
                ...(Utils::isResourceTabEnabled() ? static::getResourceEntitiesSchema() ?? [] : []),
                static::extraPermissionSection('pages_tab', 'صفحات', $pages, Utils::isPageTabEnabled()),
                static::extraPermissionSection('custom_permissions_tab', 'دسترسی‌های سفارشی', $custom, Utils::isCustomPermissionTabEnabled()),
            ])
            ->columns(static::shield()->getGridColumns())
            ->columnSpanFull();
    }

    /**
     * @param  array<string, string>  $options
     */
    private static function extraPermissionSection(string $name, string $label, array $options, bool $enabled): Section
    {
        return Section::make($label)
            ->compact()
            ->collapsible()
            ->visible($enabled && $options !== [])
            ->schema([
                static::getCheckboxListFormComponent(
                    name: $name,
                    options: $options,
                    searchable: false,
                    columns: static::shield()->getResourceCheckboxListColumns(),
                    columnSpan: 'full',
                ),
            ])
            ->columnSpan(static::shield()->getSectionColumnSpan());
    }
}
