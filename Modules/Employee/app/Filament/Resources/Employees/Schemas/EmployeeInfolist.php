<?php

namespace Modules\Employee\Filament\Resources\Employees\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class EmployeeInfolist
{
    public static function configure(Schema $schema, bool $grouped = false): Schema
    {
        $identity = [
            TextEntry::make('user.national_code')->label('کد ملی')->copyable(),
            TextEntry::make('user.mobile')->label('موبایل')->copyable()->placeholder('—'),
        ];
        $personnelCode = TextEntry::make('personnel_code')->label('کد پرسنلی')->placeholder('—');
        $employment = [
            TextEntry::make('job_title')->label('سمت'),
            TextEntry::make('employment_type')->label('نوع همکاری'),
            TextEntry::make('status')->label('وضعیت')->badge(),
            TextEntry::make('hired_at')->label('شروع به کار')->jalaliDate(),
            TextEntry::make('left_at')->label('پایان همکاری')->jalaliDate()->placeholder('—'),
        ];

        return $schema
            ->components($grouped ? [
                Section::make('اطلاعات هویتی و تماس')
                    ->compact()
                    ->extraAttributes(['class' => 'employee-details-section'])
                    ->columns(['sm' => 2])
                    ->schema($identity),
                Section::make('اطلاعات شغلی')
                    ->compact()
                    ->extraAttributes(['class' => 'employee-details-section'])
                    ->columns(['sm' => 2, 'lg' => 3])
                    ->schema([$personnelCode, ...$employment]),
            ] : [
                Section::make('کارمند')
                    ->extraAttributes(['class' => 'employee-details-section'])
                    ->columns(3)
                    ->schema([
                        TextEntry::make('user.name')->label('نام'),
                        ...$identity,
                        $personnelCode,
                        ...$employment,
                    ]),
            ])
            ->columns(1);
    }
}
