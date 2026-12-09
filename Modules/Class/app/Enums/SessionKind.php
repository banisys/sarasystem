<?php

namespace Modules\Class\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Regular sessions come from a teaching schedule; other kinds are added by
 * hand. Free sessions belong to no class (ADR 0216).
 */
enum SessionKind: string implements HasLabel
{
    case Regular = 'regular';

    case NonInstructional = 'non_instructional';

    case Exam = 'exam';

    case Free = 'free';

    public function getLabel(): string
    {
        return match ($this) {
            self::Regular => 'عادی',
            self::NonInstructional => 'جلسه‌ی غیر درسی',
            self::Exam => 'امتحانی',
            self::Free => 'جلسه‌ی آزاد',
        };
    }
}
