<?php

namespace Modules\Site\Widgets;

use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Modules\Site\Models\Page;

/**
 * A heading and plain text beside an optional image, with an optional
 * button (ADR 0243). Text and image sit side by side when the column is
 * wide enough and stack in a narrow one.
 */
class TextImageWidget extends Widget
{
    public static function type(): string
    {
        return 'text-image';
    }

    public static function label(): string
    {
        return 'متن و تصویر';
    }

    public static function component(): string
    {
        return 'TextImage';
    }

    public static function icon(): Heroicon
    {
        return Heroicon::OutlinedNewspaper;
    }

    public static function schema(): array
    {
        return [
            TextInput::make('heading')->label('تیتر')->maxLength(180),
            Textarea::make('text')->label('متن')->rows(6)->maxLength(5000)->required(),
            TextInput::make('button_label')->label('متن دکمه')->maxLength(80)->requiredWith('href'),
            self::linkField()->requiredWith('button_label'),
        ];
    }

    protected static function additionalTabs(): array
    {
        return [Tab::make('تصویر')->schema([
            self::imageUpload('image')->label('تصویر'),
            TextInput::make('alt')->label('متن جایگزین تصویر')->maxLength(255),
            Select::make('image_side')
                ->label('سمت تصویر')
                ->options(['right' => 'راست', 'left' => 'چپ'])
                ->default('left')
                ->required(),
        ])];
    }

    public static function props(array $data, Page $page): array
    {
        $href = self::safeHref($data['href'] ?? null);

        return [
            'heading' => $data['heading'] ?? '',
            'text' => $data['text'] ?? '',
            'image' => self::imageUrl($data['image'] ?? null, $page),
            'alt' => $data['alt'] ?? '',
            'imageSide' => ($data['image_side'] ?? '') === 'right' ? 'right' : 'left',
            'button' => $href !== null && filled($data['button_label'] ?? null) ? ['label' => $data['button_label'], 'href' => $href] : null,
        ];
    }

    public static function imagePaths(array $data): array
    {
        return filled($data['image'] ?? null) ? [(string) $data['image']] : [];
    }

    public static function mapImagePaths(array $data, Closure $map): array
    {
        if (filled($data['image'] ?? null)) {
            $data['image'] = $map((string) $data['image']);
        }

        return $data;
    }
}
