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
            self::Exam => 'آزمون',
            self::Free => 'جلسه‌ی آزاد',
        };
    }

    /**
     * The kinds a class has, which class roles have activities in (ADR 0235).
     *
     * @return list<self>
     */
    public static function ofClasses(): array
    {
        return [self::Regular, self::NonInstructional, self::Exam];
    }

    /**
     * Its name beside the other kinds, where «عادی» alone says too little.
     */
    public function classLabel(): string
    {
        return match ($this) {
            self::Regular => 'جلسهٔ درسی',
            self::NonInstructional => 'جلسهٔ غیردرسی',
            self::Exam => 'جلسهٔ آزمون',
            self::Free => 'جلسهٔ آزاد',
        };
    }
}
