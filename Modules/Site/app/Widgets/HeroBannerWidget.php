<?php

namespace Modules\Site\Widgets;

use Closure;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Modules\Site\Models\Page;

class HeroBannerWidget extends Widget
{
    public static function type(): string
    {
        return 'hero-banner';
    }

    public static function label(): string
    {
        return 'Hero Banner';
    }

    public static function component(): string
    {
        return 'HeroBanner';
    }

    public static function icon(): Heroicon
    {
        return Heroicon::OutlinedPhoto;
    }

    public static function schema(): array
    {
        return [
            TextInput::make('eyebrow')->label('برچسب بالای عنوان')->maxLength(100),
            TextInput::make('heading')->label('عنوان بنر')->required()->maxLength(180),
            Textarea::make('description')->label('توضیحات بنر')->rows(3)->maxLength(1500),
            Repeater::make('buttons')
                ->label('دکمه‌های بنر')
                ->schema([
                    TextInput::make('label')->label('متن دکمه')->required()->maxLength(80),
                    self::linkField()->required(),
                ])
                ->columns(2)
                ->defaultItems(0)
                ->maxItems(2)
                ->addActionLabel('افزودن دکمه'),
        ];
    }

    protected static function additionalTabs(): array
    {
        return [Tab::make('اسلایدر')->schema([
            Select::make('slider_side')
                ->label('سمت اسلایدر در دسکتاپ')
                ->options(['left' => 'چپ', 'right' => 'راست'])
                ->default('left')
                ->required(),
            Toggle::make('autoplay')->label('پخش خودکار اسلایدها')->default(true),
            Repeater::make('slides')
                ->label('تصاویر اسلایدر')
                ->schema([
                    self::imageUpload('image')
                        ->label('تصویر بنر')
                        ->required()
                        ->columnSpanFull(),
                    TextInput::make('alt')->label('متن جایگزین تصویر')->maxLength(255),
                    self::linkField(),
                ])
                ->columns(2)
                ->minItems(1)
                ->defaultItems(1)
                ->collapsible()
                ->itemLabel(fn (array $state): ?string => $state['alt'] ?? null)
                ->addActionLabel('افزودن تصویر'),
        ])];
    }

    public static function props(array $data, Page $page): array
    {
        $slides = collect($data['slides'] ?? [])
            ->map(function (array $slide) use ($page): ?array {
                $image = self::imageUrl($slide['image'] ?? null, $page);

                return $image === null ? null : [
                    'image' => $image,
                    'alt' => $slide['alt'] ?? '',
                    'href' => self::safeHref($slide['href'] ?? null),
                ];
            })
            ->filter()
            ->values()
            ->all();

        return [
            'heading' => $data['heading'] ?? '',
            'eyebrow' => $data['eyebrow'] ?? '',
            'description' => $data['description'] ?? '',
            'sliderSide' => ($data['slider_side'] ?? '') === 'right' ? 'right' : 'left',
            'autoplay' => (bool) ($data['autoplay'] ?? true),
            'slides' => $slides,
            'buttons' => collect($data['buttons'] ?? [])
                ->filter(fn (array $button): bool => filled($button['label'] ?? null) && self::safeHref($button['href'] ?? null) !== null)
                ->map(fn (array $button): array => ['label' => $button['label'], 'href' => $button['href']])
                ->values()
                ->all(),
        ];
    }

    public static function imagePaths(array $data): array
    {
        return array_values(array_filter(array_map(fn (array $slide): string => (string) ($slide['image'] ?? ''), $data['slides'] ?? [])));
    }

    public static function mapImagePaths(array $data, Closure $map): array
    {
        $data['slides'] = array_map(fn (array $slide): array => [...$slide, 'image' => $map((string) ($slide['image'] ?? ''))], $data['slides'] ?? []);

        return $data;
    }
}
