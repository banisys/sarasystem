<?php

namespace Modules\Class\Enums;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;
use Nwidart\Modules\Facades\Module;

/**
 * What the members of a class may do in its sessions. A class role grants
 * them per kind of session (ADR 0235).
 */
enum SessionActivity: string implements HasDescription, HasLabel
{
    case Attendance = 'attendance';

    case Content = 'content';

    case Homework = 'homework';

    case Exams = 'exams';

    case Seating = 'seating';

    case Gallery = 'gallery';

    case Reminders = 'reminders';

    case Online = 'online';

    public function getLabel(): string
    {
        return match ($this) {
            self::Attendance => 'حضور و غیاب',
            self::Content => 'مطالب و تکلیف',
            self::Homework => 'تصحیح تکلیف',
            self::Exams => 'آزمون‌ها',
            self::Seating => 'چیدمان صندلی',
            self::Gallery => 'گالری',
            self::Reminders => 'یادآوری‌ها',
            self::Online => 'میزبانی آنلاین',
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::Attendance => 'ثبت و ویرایش حضور شرکت‌کننده‌ها',
            self::Content => 'سرفصل‌ها، شرح جلسه، فایل‌ها، تکلیف و درس‌های اشتراکی',
            self::Homework => 'دیدن تکلیف‌های دریافتی، نمره و بازخورد',
            self::Exams => 'ساخت و مدیریت آزمون‌های جلسه و تصحیح پاسخ‌ها',
            self::Seating => 'تعیین جای افراد در جلسهٔ آزمون',
            self::Gallery => 'افزودن عکس و ویدیو به گالری جلسه',
            self::Reminders => 'دیدن و نوشتن یادآوری برای جلسه‌های بعد',
            self::Online => 'ورود با دسترسی میزبان؛ بدون آن، مثل شرکت‌کننده وارد می‌شود',
        };
    }

    /**
     * Whether sessions of the kind have this activity.
     */
    public function appliesTo(SessionKind $kind): bool
    {
        return in_array($kind, SessionKind::ofClasses(), true) && match ($this) {
            self::Content, self::Homework => $kind !== SessionKind::Exam,
            self::Seating => $kind === SessionKind::Exam,
            default => true,
        };
    }

    /**
     * Whether an attendee role (e.g. a class monitor) may have it too.
     */
    public function isForAttendees(): bool
    {
        return in_array($this, [self::Attendance, self::Content, self::Homework], true);
    }

    /**
     * Whether the module it needs is on (ADR 0041).
     */
    public function isAvailable(): bool
    {
        return $this !== self::Exams || Module::isEnabled('Exam');
    }

    /**
     * What a role can be given in sessions of the kind.
     *
     * @return list<self>
     */
    public static function grantable(SessionKind $kind, bool $isAttendee): array
    {
        return array_values(array_filter(
            self::cases(),
            fn (self $activity): bool => $activity->appliesTo($kind) && (! $isAttendee || $activity->isForAttendees()),
        ));
    }

    /**
     * What a new role starts with: nothing for attendees, and for staff
     * everything but seating, which is otherwise the invigilators' work.
     *
     * @return array<string, list<string>>
     */
    public static function defaults(bool $isAttendee): array
    {
        return self::normalize($isAttendee ? [] : array_fill_keys(
            array_column(SessionKind::ofClasses(), 'value'),
            array_column(array_filter(self::cases(), fn (self $activity): bool => $activity !== self::Seating), 'value'),
        ), $isAttendee);
    }

    /**
     * Every kind with the activities a role may really have there.
     *
     * @param  array<string, mixed>  $activities  kind => activity values
     * @return array<string, list<string>>
     */
    public static function normalize(array $activities, bool $isAttendee): array
    {
        $normalized = [];
        foreach (SessionKind::ofClasses() as $kind) {
            $normalized[$kind->value] = array_values(array_intersect(
                array_column(self::grantable($kind, $isAttendee), 'value'),
                (array) ($activities[$kind->value] ?? []),
            ));
        }

        return $normalized;
    }
}
