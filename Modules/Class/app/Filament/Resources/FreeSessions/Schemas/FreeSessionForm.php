<?php

namespace Modules\Class\Filament\Resources\FreeSessions\Schemas;

use App\Models\Tenant;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Modules\Class\Enums\ClassMode;
use Modules\Class\Enums\SessionParticipantRole;
use Modules\Class\Filament\Actions\SessionActions;
use Modules\Class\Models\FreeSession;
use Modules\Class\Services\FreeSessions;

/**
 * A free session's fields (ADR 0216): those of «جلسه‌ی غیر درسی» with a
 * title, a meeting link, and its hosts, guests and participants instead of
 * the class's teachers.
 */
class FreeSessionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('title')->label('عنوان جلسه')->required()->maxLength(255)->columnSpanFull(),
            DatePicker::make('date')->label('تاریخ')->jalali()->required()->columnSpanFull(),
            Grid::make(2)->columnSpanFull()->schema([
                TimePicker::make('start_time')->label('از ساعت')->seconds(false)->required(),
                TimePicker::make('end_time')->label('تا ساعت')->seconds(false)->after('start_time')->required(),
            ]),
            self::people(SessionParticipantRole::Host)->required()->columnSpanFull(),
            self::people(SessionParticipantRole::Guest),
            self::people(SessionParticipantRole::Participant),
            SessionActions::modeField(),
            TextInput::make('location')
                ->label('مکان')
                ->maxLength(255)
                ->visible(fn (Get $get): bool => ! in_array($get('mode'), [ClassMode::Online, ClassMode::Online->value], true))
                ->columnSpanFull(),
            TextInput::make('meeting_url')
                ->label('لینک جلسه‌ی آنلاین')
                ->url()
                ->maxLength(2048)
                ->extraInputAttributes(['dir' => 'ltr'])
                ->visible(fn (Get $get): bool => in_array($get('mode'), [ClassMode::Online, ClassMode::Online->value], true))
                ->columnSpanFull(),
            Textarea::make('note')->label('توضیح')->rows(2)->columnSpanFull(),
        ]);
    }

    /**
     * The form's values for a saved session.
     *
     * @return array<string, mixed>
     */
    public static function fill(FreeSession $session): array
    {
        $ids = fn (SessionParticipantRole $role): array => $session->participants()->wherePivot('role', $role->value)->pluck('users.id')->all();

        return [
            ...$session->only(['title', 'location', 'meeting_url', 'note']),
            'date' => $session->starts_at->toDateString(),
            'start_time' => $session->starts_at->format('H:i'),
            'end_time' => $session->ends_at->format('H:i'),
            'mode' => $session->deliveryMode()->value,
            ...collect(SessionParticipantRole::cases())->mapWithKeys(fn (SessionParticipantRole $role): array => [$role->value.'_ids' => $ids($role)])->all(),
        ];
    }

    private static function people(SessionParticipantRole $role): Select
    {
        return Select::make($role->value.'_ids')
            ->label(match ($role) {
                SessionParticipantRole::Host => 'میزبان‌ها',
                SessionParticipantRole::Guest => 'مهمان‌ها',
                SessionParticipantRole::Participant => 'شرکت‌کنندگان',
            })
            ->multiple()
            ->searchable()
            ->helperText(match ($role) {
                SessionParticipantRole::Host => 'میزبان‌ها حضور و غیاب مهمان‌ها و شرکت‌کنندگان را ثبت می‌کنند. با نام، موبایل یا کد ملی جست‌وجو کنید.',
                SessionParticipantRole::Guest => 'مهمان‌ها را فقط از میان کاربران سایر '.config('madreseyeto.tenant_plural_label').' انتخاب کنید.',
                SessionParticipantRole::Participant => null,
            })
            ->getSearchResultsUsing(fn (string $search, FreeSessions $sessions): array => $sessions->userOptions(Tenant::current(), $role, $search))
            ->getOptionLabelsUsing(fn (array $values, FreeSessions $sessions, ?FreeSession $record): array => $sessions->userOptions(Tenant::current(), $role, selected: $values, session: $record));
    }
}
