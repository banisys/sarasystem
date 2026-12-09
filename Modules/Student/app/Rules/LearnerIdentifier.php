<?php

namespace Modules\Student\Rules;

use App\Support\Identifiers;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class LearnerIdentifier implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::isValid((string) $value)) {
            $fail('کد ملی یا کد ۱۲ رقمی اتباع معتبر نیست.');
        }
    }

    public static function isValid(string $value): bool
    {
        $value = Identifiers::toLatinDigits(trim($value));

        return Identifiers::isValidNationalCode($value) || (strlen($value) === 12 && ctype_digit($value));
    }
}
