<?php

namespace Modules\Site\Filament\Resources\SitePages\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Modules\Site\Filament\Resources\SitePages\PageResource;
use Modules\Site\Models\Page;

class ListPages extends ListRecords
{
    protected static string $resource = PageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->successRedirectUrl(fn (Page $record): string => PageResource::getUrl('edit', ['record' => $record], tenant: $record->tenant)),
        ];
    }
}
