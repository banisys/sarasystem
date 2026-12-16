<?php

namespace Modules\Class\Filament\Resources\Classrooms\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Modules\Class\Models\Classroom;
use Modules\Class\Models\Term;
use Modules\Class\Support\ClassroomExtensions;

/**
 * A class's details (ADR 0022). A sub-class's parent is a top-level
 * class of the same tenant.
 */
class ClassroomForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('مشخصات کلاس')
                ->compact()
                ->collapsible()
                ->schema([self::details()]),
        ]);
    }

    public static function resolveDateRange(array $data): array
    {
        $useCustomDates = $data['use_custom_dates'];
        unset($data['use_custom_dates']);

        if (! $useCustomDates) {
            $term = Term::definedTerms()->find($data['term_id']);
            $data['starts_on'] = $term?->starts_on?->toDateString();
            $data['ends_on'] = $term?->ends_on?->toDateString();
        }

        return $data;
    }

    private static function details(): Grid
    {
        $showDates = fn (Get $get): bool => (bool) $get('use_custom_dates');

        return Grid::make(['@3xs' => 2, '@lg' => 3])
            ->gridContainer()
            ->dense()
            ->schema([
                TextInput::make('title')
                    ->label('عنوان کلاس')
                    ->placeholder('مثلاً زبان انگلیسی، مقدماتی ۲')
                    ->required()
                    ->maxLength(255)
                    ->columnSpan(['@3xs' => 2]),
                TextInput::make('code')
                    ->label('کد')
                    ->maxLength(30)
                    ->unique(ignoreRecord: true, modifyRuleUsing: fn ($rule) => $rule->where('tenant_id', filament()->getTenant()?->getKey())),
                Select::make('term_id')
                    ->label('ترم آموزشی')
                    ->options(fn (?Classroom $record): array => Term::options() + ($record?->term ? [$record->term->getKey() => $record->term->title] : []))
                    ->default(fn (): ?int => array_key_first(Term::options()))
                    ->live(),
                Toggle::make('use_custom_dates')
                    ->label('بازهٔ اختصاصی کلاس')
                    ->columnSpan(['@lg' => 2])
                    ->live()
                    ->afterStateUpdated(function (bool $state, Get $get, Set $set): void {
                        if (! $state) {
                            return;
                        }

                        $term = Term::definedTerms()->find($get('term_id'));
                        $set('starts_on', $term?->starts_on?->toDateString());
                        $set('ends_on', $term?->ends_on?->toDateString());
                    }),
                DatePicker::make('starts_on')
                    ->label('تاریخ شروع')
                    ->visible($showDates)
                    ->jalali()
                    ->prefixIcon(Heroicon::OutlinedCalendarDays),
                DatePicker::make('ends_on')
                    ->label('تاریخ پایان')
                    ->visible($showDates)
                    ->jalali()
                    ->prefixIcon(Heroicon::OutlinedCalendarDays)
                    ->afterOrEqual('starts_on'),
                Select::make('parent_id')
                    ->label('کلاس اصلی')
                    ->placeholder('کلاس مستقل')
                    ->helperText('برای زیرکلاس انتخاب کنید.')
                    ->relationship('parent', 'title', fn (Builder $query, ?Classroom $record) => $query->topLevel()->when($record, fn (Builder $query) => $query->whereKeyNot($record->getKey())))
                    ->searchable()
                    ->preload()
                    ->disabled(fn (?Classroom $record): bool => $record !== null && $record->children()->exists()),
                TextInput::make('location')
                    ->label('مکان پیش‌فرض')
                    ->placeholder('مثلاً: ساختمان ۲، کلاس ۱۰۴')
                    ->maxLength(255),
                TextInput::make('capacity')
                    ->label('ظرفیت شرکت‌کنندگان')
                    ->helperText('خالی یعنی بدون محدودیت.')
                    ->numeric()
                    ->minValue(1)
                    ->maxValue(10000),
                // Fields other modules add, e.g. the School module's grade (ADR 0031).
                ...ClassroomExtensions::components('form'),
                Textarea::make('description')
                    ->label('توضیحات')
                    ->rows(2)
                    ->columnSpanFull(),
                Grid::make(['@md' => 2])
                    ->columnSpanFull()
                    ->schema([
                        Toggle::make('is_active')
                            ->label('کلاس فعال')
                            ->default(true),
                        ...ClassroomExtensions::components('formToggles'),
                    ]),
            ]);
    }
}
