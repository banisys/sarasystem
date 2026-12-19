<?php

namespace Modules\Site\Widgets;

use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Support\Icons\Heroicon;
use Modules\Site\Models\Page;

/**
 * A colored band with a heading, a short text and one or two buttons, such
 * as «ثبت‌نام کنید» (ADR 0243).
 */
class CallToActionWidget extends Widget
{
    private const array COLORS = [
        'brand' => 'رنگ سایت',
        'teal' => 'سبزآبی',
        'amber' => 'کهربایی',
        'slate' => 'سرمه‌ای',
    ];

    public static function type(): string
    {
        return 'call-to-action';
    }

    public static function label(): string
    {
        return 'دعوت به اقدام';
    }

    public static function component(): string
    {
        return 'CallToAction';
    }

    public static function icon(): Heroicon
    {
        return Heroicon::OutlinedMegaphone;
    }

    public static function schema(): array
    {
        return [
            TextInput::make('heading')->label('تیتر')->required()->maxLength(180),
            Textarea::make('description')->label('توضیحات')->rows(3)->maxLength(1000),
            Select::make('color')->label('رنگ زمینه')->options(self::COLORS)->default('brand')->required(),
            Repeater::make('buttons')
                ->label('دکمه‌ها')
                ->schema([
                    TextInput::make('label')->label('متن دکمه')->required()->maxLength(80),
                    self::linkField()->required(),
                ])
                ->columns(2)
                ->minItems(1)
                ->maxItems(2)
                ->defaultItems(1)
                ->addActionLabel('افزودن دکمه'),
        ];
    }

    public static function props(array $data, Page $page): array
    {
        return [
            'heading' => $data['heading'] ?? '',
            'description' => $data['description'] ?? '',
            'color' => isset(self::COLORS[$data['color'] ?? '']) ? $data['color'] : 'brand',
            'buttons' => collect($data['buttons'] ?? [])
                ->filter(fn (array $button): bool => filled($button['label'] ?? null) && self::safeHref($button['href'] ?? null) !== null)
                ->map(fn (array $button): array => ['label' => $button['label'], 'href' => $button['href']])
                ->take(2)
                ->values()
                ->all(),
        ];
    }
}
