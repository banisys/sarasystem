<?php

namespace Modules\Class\Filament\Resources\FreeSessions\Pages;

use App\Models\Tenant;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Model;
use Modules\Class\Filament\Actions\SessionActions;
use Modules\Class\Filament\Resources\FreeSessions\FreeSessionResource;
use Modules\Class\Models\FreeSession;
use Modules\Class\Services\FreeSessions;

class ListFreeSessions extends ListRecords
{
    protected static string $resource = FreeSessionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('جلسه‌ی آزاد جدید')
                ->modalWidth('3xl')
                ->using(function (array $data, FreeSessions $sessions): Model {
                    $session = null;
                    SessionActions::attempt(fn () => $session = $sessions->save(null, Tenant::current(), $data), 'جلسه ساخته شد.');

                    return $session ?? new FreeSession;
                })
                ->successNotification(null),
        ];
    }
}
