<?php

namespace Modules\Site\Widgets;

use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Support\Icons\Heroicon;
use Modules\Site\Models\Page;

class FaqWidget extends Widget
{
    public static function type(): string
    {
        return 'faq';
    }

    public static function label(): string
    {
        return 'پرسش‌های متداول';
    }

    public static function component(): string
    {
        return 'Faq';
    }

    public static function icon(): Heroicon
    {
        return Heroicon::OutlinedQuestionMarkCircle;
    }

    public static function schema(): array
    {
        return [
            TextInput::make('heading')->label('تیتر بخش')->default(self::label())->required()->maxLength(180),
            Repeater::make('items')
                ->label('پرسش‌ها و پاسخ‌ها')
                ->schema([
                    TextInput::make('question')->label('پرسش')->required()->maxLength(240),
                    Textarea::make('answer')->label('پاسخ')->required()->rows(3)->maxLength(5000),
                ])
                ->defaultItems(1)
                ->minItems(1)
                ->collapsible()
                ->itemLabel(fn (array $state): ?string => $state['question'] ?? null)
                ->addActionLabel('افزودن پرسش'),
        ];
    }

    public static function props(array $data, Page $page): array
    {
        return [
            'heading' => $data['heading'] ?? self::label(),
            'items' => collect($data['items'] ?? [])
                ->filter(fn (array $item): bool => filled($item['question'] ?? null) && filled($item['answer'] ?? null))
                ->map(fn (array $item): array => ['question' => $item['question'], 'answer' => $item['answer']])
                ->values()
                ->all(),
        ];
    }
}
