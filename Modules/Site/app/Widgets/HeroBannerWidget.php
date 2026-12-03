<?php

namespace Modules\Site\Widgets;

use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Support\Icons\Heroicon;
use Modules\Site\Models\MenuItem;
use Modules\Site\Models\Page;

class HeroBannerWidget extends Widget
{
    public const IMAGE_NAME = '[a-zA-Z0-9_-]+\.(?:jpg|jpeg|png|webp|gif|avif)';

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
            Select::make('slider_side')
                ->label('سمت اسلایدر در دسکتاپ')
                ->options(['left' => 'چپ', 'right' => 'راست'])
                ->default('left')
                ->required(),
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
            Toggle::make('autoplay')->label('پخش خودکار اسلایدها')->default(true),
            Repeater::make('slides')
                ->label('تصاویر اسلایدر')
                ->schema([
                    FileUpload::make('image')
                        ->label('تصویر بنر')
                        ->image()
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif'])
                        ->disk('local')
                        ->directory(fn (Page $record): string => self::imageDirectory($record))
                        ->visibility('private')
                        ->preventFilePathTampering(allowFilePathUsing: fn (string $file, Page $record): bool => self::imageName($file, $record) !== null)
                        ->maxSize(12288)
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
        ];
    }

    public static function props(array $data, Page $page): array
    {
        $slides = collect($data['slides'] ?? [])
            ->map(function (array $slide) use ($page): ?array {
                $filename = self::imageName((string) ($slide['image'] ?? ''), $page);

                return $filename === null ? null : [
                    'image' => route('site.hero-banner-image', ['page' => $page->getKey(), 'filename' => $filename]),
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

    public static function imageDirectory(Page $page): string
    {
        return 'site/hero-banners/'.$page->getKey();
    }

    private static function imageName(string $path, Page $page): ?string
    {
        $filename = basename($path);

        return $path === self::imageDirectory($page).'/'.$filename && preg_match('~\A'.self::IMAGE_NAME.'\z~', $filename)
            ? $filename
            : null;
    }

    private static function safeHref(?string $href): ?string
    {
        return preg_match(MenuItem::URL_PATTERN, (string) $href) && ! str_contains((string) $href, '\\') ? $href : null;
    }

    private static function linkField(): TextInput
    {
        return TextInput::make('href')
            ->label('پیوند')
            ->helperText('مثال: /about-us یا https://example.com')
            ->maxLength(2048)
            ->rule(fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail): void {
                if (self::safeHref($value) === null) {
                    $fail('آدرس پیوند معتبر نیست.');
                }
            });
    }
}
