<?php

namespace Modules\Site\Widgets;

use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Support\Icons\Heroicon;
use Modules\Site\Models\Page;

/**
 * A heading over a list of links with icons, made for a sidebar such as
 * «دسترسی سریع» (ADR 0243).
 */
class LinkListWidget extends Widget
{
    public static function type(): string
    {
        return 'link-list';
    }

    public static function label(): string
    {
        return 'فهرست لینک‌ها';
    }

    public static function component(): string
    {
        return 'LinkList';
    }

    public static function icon(): Heroicon
    {
        return Heroicon::OutlinedLink;
    }

    public static function schema(): array
    {
        return [
            TextInput::make('heading')->label('تیتر')->maxLength(180),
            Repeater::make('links')
                ->label('لینک‌ها')
                ->schema([
                    TextInput::make('label')->label('متن لینک')->required()->maxLength(120),
                    self::linkField()->required(),
                    Select::make('icon')->label('آیکن')->options(['link' => 'پیوند', ...self::ICON_OPTIONS])->default('link')->required(),
                ])
                ->columns(3)
                ->minItems(1)
                ->defaultItems(1)
                ->collapsible()
                ->itemLabel(fn (array $state): ?string => $state['label'] ?? null)
                ->addActionLabel('افزودن لینک'),
        ];
    }

    public static function props(array $data, Page $page): array
    {
        return [
            'heading' => $data['heading'] ?? '',
            'links' => collect($data['links'] ?? [])
                ->filter(fn (array $link): bool => filled($link['label'] ?? null) && self::safeHref($link['href'] ?? null) !== null)
                ->map(fn (array $link): array => [
                    'label' => $link['label'],
                    'href' => $link['href'],
                    'icon' => isset(self::ICON_OPTIONS[$link['icon'] ?? '']) ? $link['icon'] : 'link',
                ])
                ->values()
                ->all(),
        ];
    }
}
