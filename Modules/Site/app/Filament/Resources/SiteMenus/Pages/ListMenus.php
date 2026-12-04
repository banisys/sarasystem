<?php

namespace Modules\Site\Filament\Resources\SiteMenus\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Modules\Site\Filament\Resources\SiteMenus\MenuResource;
use Modules\Site\Models\Menu;

class ListMenus extends ListRecords
{
    protected static string $resource = MenuResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->successRedirectUrl(fn (Menu $record): string => MenuResource::canView($record)
                    ? MenuResource::getUrl('items', ['record' => $record])
                    : MenuResource::getUrl()),
        ];
    }
}
