<?php

namespace Modules\Class\Filament\Resources\FreeSessions;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Modules\Class\Filament\Resources\FreeSessions\Pages\ListFreeSessions;
use Modules\Class\Filament\Resources\FreeSessions\Schemas\FreeSessionForm;
use Modules\Class\Filament\Resources\FreeSessions\Tables\FreeSessionsTable;
use Modules\Class\Models\FreeSession;

/**
 * «جلسات آزاد» (ADR 0216): sessions without a class, hosted in the current
 * branch with guests from other branches (ADR 0217). Each person sees their sessions in «تقویم جلسات».
 */
class FreeSessionResource extends Resource
{
    protected static ?string $model = FreeSession::class;

    // See TermResource.
    protected static bool $isScopedToTenant = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?int $navigationSort = 20;

    protected static ?string $slug = 'free-sessions';

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $modelLabel = 'جلسه‌ی آزاد';

    protected static ?string $pluralModelLabel = 'جلسات آزاد';

    public static function getNavigationGroup(): string
    {
        return __('filament-shield::filament-shield.nav.group');
    }

    public static function form(Schema $schema): Schema
    {
        return FreeSessionForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return FreeSessionsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFreeSessions::route('/'),
        ];
    }
}
