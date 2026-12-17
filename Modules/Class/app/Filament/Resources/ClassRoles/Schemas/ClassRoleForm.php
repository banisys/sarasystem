<?php

namespace Modules\Class\Filament\Resources\ClassRoles\Schemas;

use App\Models\Role;
use BezhanSalleh\FilamentShield\Support\Utils;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Modules\Class\Enums\SessionActivity;
use Modules\Class\Filament\Forms\Components\SessionActivityMatrix;

class ClassRoleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('title')
                    ->label('عنوان')
                    ->placeholder('مثلاً: '.config('madreseyeto.learner_label').'، مدرس، ناظر، پشتیبان، کمک‌مربی')
                    ->required()
                    ->maxLength(255),
                Select::make('allowed_role_ids')
                    ->label('فقط دارندگان این نقش‌ها')
                    ->helperText('نقش سیستمی در همان '.config('madreseyeto.tenant_label').'؛ خالی یعنی هر عضو آن.')
                    ->multiple()
                    ->options(fn (): array => self::roleOptions())
                    ->default([])
                    ->dehydrateStateUsing(fn (?array $state): array => array_values(array_map('intval', $state ?? []))),
                Toggle::make('is_attendee')
                    ->columnSpanFull()
                    ->label('شرکت‌کننده است')
                    ->live()
                    ->afterStateUpdated(fn (Set $set, bool $state) => $set('session_activities', SessionActivity::defaults($state)))
                    ->helperText('حضور و غیابش ثبت می‌شود و در ظرفیت کلاس حساب می‌شود. با تغییر این گزینه، فعالیت‌های زیر به حالت پیش‌فرض برمی‌گردد.'),
                SessionActivityMatrix::make('session_activities')
                    ->columnSpanFull()
                    ->label('فعالیت‌ها در جلسه‌های کلاس')
                    ->forAttendees(fn (Get $get): bool => (bool) $get('is_attendee'))
                    ->belowLabel(fn (Get $get): string => $get('is_attendee')
                        ? 'مثلاً برای نمایندهٔ کلاس. فقط از '.config('class.attendance.opens_minutes_before').' دقیقه پیش از شروع جلسه تا چند روز پس از آن (حضور و غیاب '.config('class.attendance.locks_after_days').' روز، مطالب '.config('class.content.locks_after_days').' روز).'
                        : 'در همهٔ کلاس‌ها و برای جلسه‌های گذشته، امروز و آینده. مدرس، مراقب یا جایگزینِ تعیین‌شده برای یک جلسه، همهٔ فعالیت‌های همان جلسه را دارد.'),
            ])
            ->columns(['default' => 1, 'sm' => 2]);
    }

    /**
     * @return array<int, string>
     */
    private static function roleOptions(): array
    {
        return Role::query()
            ->whereNull('tenant_id')
            ->whereNotIn('name', [Role::SUPER_ADMIN, Utils::getPanelUserRoleName()])
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (Role $role): array => [$role->getKey() => $role->display_name])
            ->all();
    }
}
