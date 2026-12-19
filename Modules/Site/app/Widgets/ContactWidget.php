<?php

namespace Modules\Site\Widgets;

use App\Support\Identifiers;
use Closure;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Support\Icons\Heroicon;
use Modules\Site\Models\Page;

/**
 * Address, phone, email, office hours and an optional map (ADR 0243). An
 * empty address or phone shows the branch's own, so a page follows changes
 * to the branch details.
 */
class ContactWidget extends Widget
{
    public static function type(): string
    {
        return 'contact';
    }

    public static function label(): string
    {
        return 'راه‌های تماس';
    }

    public static function component(): string
    {
        return 'Contact';
    }

    public static function icon(): Heroicon
    {
        return Heroicon::OutlinedPhone;
    }

    public static function schema(): array
    {
        return [
            TextInput::make('heading')->label('تیتر')->maxLength(180),
            Textarea::make('address')->label('نشانی')->rows(2)->maxLength(500)
                ->helperText('خالی بماند تا نشانی ثبت‌شده برای شعبه نمایش داده شود.'),
            TextInput::make('phone')->label('تلفن')->maxLength(100)
                ->helperText('خالی بماند تا تلفن ثبت‌شده برای شعبه نمایش داده شود.'),
            TextInput::make('email')->label('ایمیل')->email()->maxLength(255),
            Textarea::make('hours')->label('ساعات کاری')->rows(2)->maxLength(500),
            TextInput::make('map_url')
                ->label('نشانی جاسازی نقشه')
                ->helperText('نشانی https از گزینهٔ «جاسازی» (embed) نقشهٔ گوگل، نشان یا بلد')
                ->maxLength(2048)
                ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                    if (filled($value) && self::safeMapUrl($value) === null) {
                        $fail('نشانی نقشه باید با https:// شروع شود.');
                    }
                }),
        ];
    }

    public static function props(array $data, Page $page): array
    {
        $phone = filled($data['phone'] ?? null) ? $data['phone'] : (string) $page->tenant?->phone;
        $email = filter_var($data['email'] ?? null, FILTER_VALIDATE_EMAIL) ?: null;

        return [
            'heading' => $data['heading'] ?? '',
            'address' => filled($data['address'] ?? null) ? $data['address'] : (string) $page->tenant?->address,
            'phone' => $phone,
            'phoneHref' => $phone === '' ? null : 'tel:'.preg_replace('/[^0-9+]/', '', Identifiers::toLatinDigits($phone)),
            'email' => $email,
            'hours' => $data['hours'] ?? '',
            'mapUrl' => self::safeMapUrl($data['map_url'] ?? null),
        ];
    }

    private static function safeMapUrl(?string $url): ?string
    {
        return filter_var($url, FILTER_VALIDATE_URL) && str_starts_with((string) $url, 'https://') ? $url : null;
    }
}
