<?php

namespace Modules\Student\Filament\Resources\Students;

use App\Filament\Support\ModelRelationManagers;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Modules\Student\Filament\Resources\Students\Pages\ListStudents;
use Modules\Student\Filament\Resources\Students\Pages\ViewStudent;
use Modules\Student\Filament\Resources\Students\Pages\ViewStudentRelation;
use Modules\Student\Filament\Resources\Students\RelationManagers\GuardiansRelationManager;
use Modules\Student\Filament\Resources\Students\Schemas\StudentForm;
use Modules\Student\Filament\Resources\Students\Schemas\StudentInfolist;
use Modules\Student\Filament\Resources\Students\Tables\StudentsTable;
use Modules\Student\Models\Student;

/**
 * Learners of the current tenant (ADR 0018), called as the installation
 * says (`madreseyeto.learner_label`: دانش‌آموز، دانشجو، هنرآموز، …). They
 * are created by quick entry or admission workflows; membership is edited in a modal.
 * Row actions open their guardians (ADR 0027) and the related records other
 * modules register, such as contracts and documents.
 */
class StudentResource extends Resource
{
    protected static ?string $model = Student::class;

    // See ProgramResource.
    protected static bool $isScopedToTenant = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'students';

    public static function getNavigationGroup(): ?string
    {
        return config('madreseyeto.learner_plural_label');
    }

    public static function getModelLabel(): string
    {
        return config('madreseyeto.learner_label');
    }

    public static function getPluralModelLabel(): string
    {
        return config('madreseyeto.learner_plural_label');
    }

    public static function form(Schema $schema): Schema
    {
        return StudentForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return StudentInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return StudentsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            GuardiansRelationManager::class,
            ...ModelRelationManagers::for(Student::class),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStudents::route('/'),
            'view' => ViewStudent::route('/{record}'),
            'viewRelation' => ViewStudentRelation::route('/{record}/{relationship}'),
        ];
    }
}
