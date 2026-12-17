<?php

namespace Modules\Class\Filament\Resources\Classrooms;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Modules\Class\Filament\Resources\Classrooms\Pages\ClassExamSchedules;
use Modules\Class\Filament\Resources\Classrooms\Pages\ClassMemberReportCards;
use Modules\Class\Filament\Resources\Classrooms\Pages\ClassMembers;
use Modules\Class\Filament\Resources\Classrooms\Pages\ClassMemberScores;
use Modules\Class\Filament\Resources\Classrooms\Pages\ClassSchedules;
use Modules\Class\Filament\Resources\Classrooms\Pages\ClassScoreBook;
use Modules\Class\Filament\Resources\Classrooms\Pages\ClassSessions;
use Modules\Class\Filament\Resources\Classrooms\Pages\ListClassrooms;
use Modules\Class\Filament\Resources\Classrooms\Schemas\ClassroomForm;
use Modules\Class\Filament\Resources\Classrooms\Schemas\ClassroomInfolist;
use Modules\Class\Filament\Resources\Classrooms\Tables\ClassroomsTable;
use Modules\Class\Models\Classroom;
use UnitEnum;

/**
 * Classes of the current tenant (ADR 0022); created and edited in a modal.
 * Its details open in a modal; its members, schedules and sessions are
 * pages of their own, reached by row actions of the list.
 */
class ClassroomResource extends Resource
{
    protected static ?string $model = Classroom::class;

    // See TermResource.
    protected static bool $isScopedToTenant = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'کلاس‌ها';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'classes';

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $modelLabel = 'کلاس';

    protected static ?string $pluralModelLabel = 'کلاس‌ها';

    public static function form(Schema $schema): Schema
    {
        return ClassroomForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return ClassroomInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ClassroomsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListClassrooms::route('/'),
            'members' => ClassMembers::route('/{record}/members'),
            'member-report-cards' => ClassMemberReportCards::route('/{record}/members/{member}/report-cards'),
            'member-scores' => ClassMemberScores::route('/{record}/members/{member}/scores'),
            'score-book' => ClassScoreBook::route('/{record}/score-book'),
            'schedules' => ClassSchedules::route('/{record}/schedules'),
            'exam-schedules' => ClassExamSchedules::route('/{record}/exam-schedules'),
            'sessions' => ClassSessions::route('/{record}/sessions'),
        ];
    }
}
