<?php

namespace Modules\Site\Widgets;

use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Support\Icons\Heroicon;
use Modules\Site\Models\Page;

class FeatureCardsWidget extends Widget
{
    private const array COLORS = [
        'teal' => 'سبزآبی',
        'amber' => 'کهربایی',
        'slate' => 'سرمه‌ای',
        'brand' => 'رنگ سایت',
    ];

    private const array ICONS = [
        'academic' => 'کلاه دانش‌آموختگی',
        'pin' => 'نشان مکان',
        'document' => 'سند',
        'book' => 'کتاب',
        'users' => 'افراد',
        'calendar' => 'تقویم',
        'check' => 'علامت تأیید',
    ];

    public static function type(): string
    {
        return 'feature-cards';
    }

    public static function label(): string
    {
        return 'کارت‌های معرفی';
    }

    public static function component(): string
    {
        return 'FeatureCards';
    }

    public static function icon(): Heroicon
    {
        return Heroicon::OutlinedRectangleGroup;
    }

    public static function schema(): array
    {
        return [
            TextInput::make('heading')->label('تیتر بخش')->required()->maxLength(180),
            Repeater::make('cards')
                ->label('کارت‌ها')
                ->schema([
                    TextInput::make('title')->label('عنوان کارت')->required()->maxLength(120)->columnSpanFull(),
                    Textarea::make('description')->label('توضیحات کارت')->rows(2)->maxLength(500)->columnSpanFull(),
                    self::linkField()->columnSpanFull(),
                    Select::make('icon')->label('آیکن کارت')->options(self::ICONS)->required()->default('book'),
                    Select::make('color')->label('رنگ کارت')->options(self::COLORS)->required()->default('teal'),
                ])
                ->columns(2)
                ->default([
                    ['icon' => 'academic', 'color' => 'teal'],
                    ['icon' => 'pin', 'color' => 'amber'],
                    ['icon' => 'document', 'color' => 'slate'],
                ])
                ->minItems(1)
                ->collapsible()
                ->itemLabel(fn (array $state): ?string => $state['title'] ?? null)
                ->addActionLabel('افزودن کارت'),
        ];
    }

    public static function props(array $data, Page $page): array
    {
        return [
            'heading' => $data['heading'] ?? '',
            'cards' => collect($data['cards'] ?? [])
                ->filter(fn (array $card): bool => filled($card['title'] ?? null))
                ->map(fn (array $card): array => [
                    'title' => $card['title'],
                    'description' => $card['description'] ?? '',
                    'href' => self::safeHref($card['href'] ?? null),
                    'icon' => isset(self::ICONS[$card['icon'] ?? '']) ? $card['icon'] : 'book',
                    'color' => isset(self::COLORS[$card['color'] ?? '']) ? $card['color'] : 'teal',
                ])
                ->values()
                ->all(),
        ];
    }
}
