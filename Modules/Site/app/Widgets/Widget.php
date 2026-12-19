<?php

namespace Modules\Site\Widgets;

use Closure;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;
use Modules\Site\Models\MenuItem;
use Modules\Site\Models\Page;

/**
 * One kind of building block for a page's content (ADR 0011). A page stores
 * its widgets in order as [{type, data}, ...]; each type has a form (the
 * admin side) and a Vue component Widgets/{Component}.vue (the public side).
 * Common settings cover the title, visibility and padding.
 */
abstract class Widget
{
    /** File names of uploaded widget images, as stored and as served. */
    public const IMAGE_NAME = '[a-zA-Z0-9_-]+\.(?:jpg|jpeg|png|webp|gif|avif)';

    /** Icons a widget can pick, by PanelIcon name. */
    protected const array ICON_OPTIONS = [
        'academic' => 'کلاه دانش‌آموختگی',
        'pin' => 'نشان مکان',
        'document' => 'سند',
        'book' => 'کتاب',
        'users' => 'افراد',
        'calendar' => 'تقویم',
        'check' => 'علامت تأیید',
        'video' => 'ویدئو',
        'building' => 'ساختمان',
        'clipboard' => 'یادداشت',
        'user' => 'شخص',
        'home' => 'خانه',
        'paperclip' => 'پیوست',
    ];

    private const int MAX_PADDING_PERCENTAGE = 25;

    private const int LEGACY_REFERENCE_WIDTH = 1440;

    /**
     * Stored in the page content; never change it once pages use it.
     */
    abstract public static function type(): string;

    abstract public static function label(): string;

    /**
     * Name of the Vue component in Modules/Site/resources/js/Widgets.
     */
    abstract public static function component(): string;

    /**
     * The widget's fields in the content tab.
     *
     * @return array<Component>
     */
    abstract public static function schema(): array;

    /** @return array<Tab> */
    protected static function additionalTabs(): array
    {
        return [];
    }

    public static function icon(): Heroicon
    {
        return Heroicon::OutlinedSquare2Stack;
    }

    /**
     * Props for the Vue component, from the stored data. Runs on every page
     * view, so it is the place to make stored data safe to show.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function props(array $data, Page $page): array
    {
        return $data;
    }

    public static function block(): Block
    {
        return Block::make(static::type())
            // In the picker (no state) the type; on an item its title.
            ->label(fn (?array $state): string|HtmlString => $state === null ? static::label() : static::itemLabel($state))
            ->icon(static::icon())
            ->schema([
                Tabs::make('widget-settings')
                    ->tabs([
                        Tab::make('محتوا')->schema([
                            TextInput::make('title')
                                ->label('عنوان ویجت')
                                ->required()
                                ->maxLength(255),
                            ...static::schema(),
                        ]),
                        ...static::additionalTabs(),
                        Tab::make('نمایش')->schema([
                            Toggle::make('show_title')
                                ->label('نمایش عنوان در سایت')
                                ->default(false),
                            Toggle::make('is_visible')
                                ->label('نمایش در سایت')
                                ->default(true),
                        ]),
                        Tab::make('فاصله‌ها')->schema([
                            self::paddingField('padding_percentage', 'فاصله از لبه‌های صفحه')
                                ->helperText('درصدی از عرض صفحه برای هر طرف'),
                            self::paddingField('padding_top_percentage', 'فاصله از بالا')
                                ->helperText('درصدی از عرض صفحه'),
                            self::paddingField('padding_bottom_percentage', 'فاصله از پایین')
                                ->helperText('درصدی از عرض صفحه'),
                        ]),
                    ]),
            ])
            // Filament edits blocks in a modal only when they have a preview;
            // the page builder hides it (headers only).
            ->preview('site::filament.widget-preview');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function paddingPercentage(array $data): float
    {
        if (array_key_exists('padding_percentage', $data)) {
            return self::validatedPaddingPercentage($data['padding_percentage']);
        }

        $maxPixels = self::LEGACY_REFERENCE_WIDTH * self::MAX_PADDING_PERCENTAGE / 100;
        $left = min($maxPixels, self::legacyPaddingInPixels($data['padding_left'] ?? null));
        $right = min($maxPixels, self::legacyPaddingInPixels($data['padding_right'] ?? null));

        return round(($left + $right) / 2 / self::LEGACY_REFERENCE_WIDTH * 100, 2);
    }

    private static function paddingField(string $name, string $label): TextInput
    {
        return TextInput::make($name)
            ->label($label)
            ->numeric()
            ->minValue(0)
            ->maxValue(self::MAX_PADDING_PERCENTAGE)
            ->default(0)
            ->suffix('٪')
            ->dehydrateStateUsing(self::validatedPaddingPercentage(...));
    }

    public static function validatedPaddingPercentage(mixed $state): float
    {
        return filter_var($state, FILTER_VALIDATE_FLOAT, [
            'options' => ['min_range' => 0, 'max_range' => self::MAX_PADDING_PERCENTAGE],
        ]) ?: 0.0;
    }

    private static function legacyPaddingInPixels(mixed $state): int
    {
        return filter_var($state, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 0],
        ]) ?: 0;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function isVisible(array $data): bool
    {
        return (bool) ($data['is_visible'] ?? true);
    }

    /**
     * Label of a widget in the page builder: its title, then its type.
     *
     * @param  array<string, mixed>  $data
     */
    public static function itemLabel(array $data): HtmlString
    {
        return new HtmlString(view('site::filament.widget-label', [
            'title' => filled($data['title'] ?? null) ? $data['title'] : static::label(),
            'type' => static::label(),
            'isVisible' => static::isVisible($data),
        ])->render());
    }

    /**
     * Stored paths of the images the widget's data refers to; the public
     * image route serves only these, for visible widgets of shown columns.
     *
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    public static function imagePaths(array $data): array
    {
        return [];
    }

    /**
     * The data with each image path replaced by $map($path), for copying a
     * widget to another page.
     *
     * @param  array<string, mixed>  $data
     * @param  Closure(string): string  $map
     * @return array<string, mixed>
     */
    public static function mapImagePaths(array $data, Closure $map): array
    {
        return $data;
    }

    /**
     * Where a page's widget images are stored. The name predates other
     * widgets with images; stored paths depend on it.
     */
    public static function imageDirectory(Page $page): string
    {
        return 'site/hero-banners/'.$page->getKey();
    }

    /**
     * The file name of an image path, if it is in the page's image directory.
     */
    public static function imageName(string $path, Page $page): ?string
    {
        $filename = basename($path);

        return $path === self::imageDirectory($page).'/'.$filename && preg_match('~\A'.self::IMAGE_NAME.'\z~', $filename)
            ? $filename
            : null;
    }

    /**
     * The public URL of a stored image of the page, or null if the path is
     * not one of its images.
     */
    protected static function imageUrl(?string $path, Page $page): ?string
    {
        $filename = self::imageName((string) $path, $page);

        return $filename === null ? null : route('site.page-image', ['page' => $page->getKey(), 'filename' => $filename]);
    }

    /**
     * An image upload kept privately in the page's image directory.
     */
    protected static function imageUpload(string $name): FileUpload
    {
        return FileUpload::make($name)
            ->image()
            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif'])
            ->disk('local')
            ->directory(fn (Page $record): string => self::imageDirectory($record))
            ->visibility('private')
            ->preventFilePathTampering(allowFilePathUsing: fn (string $file, Page $record): bool => self::imageName($file, $record) !== null)
            ->maxSize(12288);
    }

    protected static function safeHref(?string $href): ?string
    {
        return preg_match(MenuItem::URL_PATTERN, (string) $href) && ! str_contains((string) $href, '\\') ? $href : null;
    }

    protected static function linkField(): TextInput
    {
        return TextInput::make('href')
            ->label('پیوند')
            ->helperText('مثال: /about-us یا https://example.com')
            ->maxLength(2048)
            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                if (self::safeHref($value) === null) {
                    $fail('آدرس پیوند معتبر نیست.');
                }
            });
    }
}
