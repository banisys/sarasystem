<?php

namespace App\Filament\Resources\Tenants;

use App\Filament\Resources\Tenants\Pages\CreateTenant;
use App\Filament\Resources\Tenants\Pages\EditTenant;
use App\Filament\Resources\Tenants\Pages\ManageTenants;
use App\Filament\Support\IndependentOfTenant;
use App\Filament\Support\TextFilter;
use App\Models\Tenant;
use App\PublicSite\TenantPalette;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Enums\GridDirection;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ColorColumn;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\QueryException;
use Illuminate\Support\HtmlString;
use UnitEnum;

/**
 * Installation-level list of tenants; super admin only (TenantPolicy).
 * Not scoped to the panel's current tenant.
 */
class TenantResource extends Resource implements IndependentOfTenant
{
    protected static ?string $model = Tenant::class;

    protected static bool $isScopedToTenant = false;

    protected static string|UnitEnum|null $navigationGroup = 'مدیریت سامانه';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 90;

    /**
     * @var array<string, Closure(): iterable<Action>>
     */
    protected static array $recordActionFactories = [];

    /**
     * @var array<string, Closure(): iterable<Action>>
     */
    protected static array $headerActionFactories = [];

    /**
     * Let a module add row actions to the tenants list, e.g. choosing the
     * tenant's site menu (ADR 0012). The core never depends on a module.
     * Registering a name again replaces it (the app boots once per test).
     *
     * @param  Closure(): iterable<Action>  $callback
     */
    public static function addRecordActionsUsing(string $name, Closure $callback): void
    {
        static::$recordActionFactories[$name] = $callback;
    }

    /**
     * Let a module add buttons to the tenants list's header, e.g. the map of
     * tenants (ADR 0056). Registering a name again replaces it.
     *
     * @param  Closure(): iterable<Action>  $callback
     */
    public static function addHeaderActionsUsing(string $name, Closure $callback): void
    {
        static::$headerActionFactories[$name] = $callback;
    }

    /**
     * @return list<Action>
     */
    public static function moduleHeaderActions(): array
    {
        return collect(static::$headerActionFactories)->flatMap(fn (Closure $callback): iterable => $callback())->values()->all();
    }

    public static function getModelLabel(): string
    {
        return config('sarasystem.tenant_label');
    }

    public static function getPluralModelLabel(): string
    {
        return config('sarasystem.tenant_plural_label');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make('tenant-details')
                    ->columnSpanFull()
                    ->tabs([
                        Tab::make('مشخصات')
                            ->icon(Heroicon::OutlinedBuildingOffice2)
                            ->columns(2)
                            ->schema([
                                TextInput::make('name')
                                    ->label('نام')
                                    ->required()
                                    ->maxLength(255),
                                TextInput::make('display_name')
                                    ->label('نام نمایشی')
                                    ->maxLength(255),
                                TextInput::make('slug')
                                    ->label('شناسه در آدرس')
                                    ->helperText('فقط حروف کوچک انگلیسی، عدد و خط تیره؛ مثلاً marzdaran-1')
                                    ->required()
                                    ->maxLength(100)
                                    ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                                    ->unique(ignoreRecord: true)
                                    // /{slug} is the tenant's home page and must not hide another route.
                                    ->notIn(fn (): array => Tenant::reservedSlugs())
                                    ->validationMessages(['not_in' => 'این شناسه برای بخش دیگری از سامانه رزرو است.'])
                                    ->extraInputAttributes(['dir' => 'ltr']),
                                Toggle::make('is_active')
                                    ->label('فعال')
                                    ->helperText(fn (?Tenant $record): string => $record?->is_primary
                                        ? 'اصلی را نمی‌توان غیرفعال کرد؛ اول یکی دیگر را اصلی کنید.'
                                        : 'غیرفعال کردن جای حذف: دسترسی همه به آن بسته می‌شود ولی داده‌ها می‌مانند.')
                                    ->disabled(fn (?Tenant $record): bool => (bool) $record?->is_primary)
                                    ->default(true),
                            ]),
                        Tab::make('ظاهر')
                            ->icon(Heroicon::OutlinedPhoto)
                            ->columns(['lg' => 2])
                            ->schema([
                                Radio::make('primary_color')
                                    ->label('پالت رنگ')
                                    ->helperText('رنگ‌بندی سایت و پنل کاربری این شعبه')
                                    ->columns(['sm' => 2])
                                    ->gridDirection(GridDirection::Row)
                                    ->default('default')
                                    ->formatStateUsing(fn (?string $state): string => $state ?? 'default')
                                    ->dehydrateStateUsing(fn (?string $state): ?string => $state === 'default' ? null : $state)
                                    ->options(function (?Tenant $record): array {
                                        $options = ['default' => 'پیش‌فرض سامانه'];

                                        foreach (TenantPalette::cases() as $palette) {
                                            $shades = $palette->shades();
                                            $label = $palette->label();
                                            $options[$palette->value] = new HtmlString('<span style="display:inline-flex;align-items:center;gap:.5rem">'
                                                .'<span aria-hidden="true" style="display:inline-flex;border-radius:.3rem;overflow:hidden">'
                                                ."<span style=\"width:.65rem;height:1rem;background:{$shades[200]}\"></span>"
                                                ."<span style=\"width:.65rem;height:1rem;background:{$palette->value}\"></span>"
                                                ."<span style=\"width:.65rem;height:1rem;background:{$shades[900]}\"></span>"
                                                ."</span>{$label}</span>");
                                        }

                                        if (filled($record?->primary_color) && ! isset($options[$record->primary_color])) {
                                            $options[$record->primary_color] = 'رنگ قبلی شعبه';
                                        }

                                        return $options;
                                    }),
                            ]),
                        Tab::make('لوگوها')
                            ->icon(Heroicon::OutlinedPhoto)
                            ->columns(['sm' => 2, 'xl' => 3])
                            ->schema([
                                Text::make('فرمت‌های مجاز PNG، JPEG و WebP هستند. حداکثر حجم هر فایل ۲ مگابایت است.')
                                    ->columnSpanFull(),
                                ...array_map(
                                    static fn (string $attribute, string $label): FileUpload => FileUpload::make($attribute)
                                        ->label($label)
                                        ->image()
                                        ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])
                                        ->maxSize(2048)
                                        ->disk('local')
                                        ->directory('tenant-logos')
                                        ->visibility('private')
                                        ->preventFilePathTampering(),
                                    Tenant::LOGO_ATTRIBUTES,
                                    ['لوگوی اصلی', 'لوگوی ۲', 'لوگوی ۳', 'لوگوی ۴', 'لوگوی ۵', 'لوگوی ۶'],
                                ),
                            ]),
                        Tab::make('اطلاعات تماس')
                            ->icon(Heroicon::OutlinedPhone)
                            ->schema([
                                TextInput::make('phone')
                                    ->label('شماره تماس')
                                    ->type('tel')
                                    ->maxLength(40)
                                    ->extraInputAttributes(['dir' => 'ltr']),
                                Textarea::make('address')
                                    ->label('آدرس')
                                    ->rows(3)
                                    ->maxLength(1000),
                            ]),
                        Tab::make('شبکه‌های اجتماعی')
                            ->icon(Heroicon::OutlinedShare)
                            ->schema([
                                Repeater::make('social_links')
                                    ->hiddenLabel()
                                    ->defaultItems(0)
                                    ->addActionLabel('افزودن لینک')
                                    ->columns(2)
                                    ->schema([
                                        TextInput::make('label')
                                            ->label('نام شبکه')
                                            ->required()
                                            ->maxLength(80),
                                        TextInput::make('url')
                                            ->label('لینک')
                                            ->type('url')
                                            ->rule('url:http,https')
                                            ->required()
                                            ->maxLength(2048)
                                            ->extraInputAttributes(['dir' => 'ltr']),
                                    ]),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('name')
                    ->label('نام')
                    ->sortable(),
                TextColumn::make('slug')
                    ->label('شناسه در آدرس'),
                ColorColumn::make('primary_color')
                    ->label('پالت رنگ')
                    ->tooltip(fn (Tenant $record): string => TenantPalette::tryFrom($record->primary_color ?? '')?->label()
                        ?? (filled($record->primary_color) ? 'رنگ قبلی شعبه' : 'پیش‌فرض سامانه')),
                IconColumn::make('is_primary')
                    ->label('اصلی')
                    ->tooltip('صفحه‌ی خانه‌ی اصلی، آدرس اصلی سایت (/) است.')
                    ->icon(fn (bool $state): ?Heroicon => $state ? Heroicon::Star : null)
                    ->color('warning'),
                IconColumn::make('is_active')
                    ->label('فعال')
                    ->boolean(),
                TextColumn::make('created_at')
                    ->label('ایجاد')
                    ->jalaliDateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TextFilter::make('name')->label('نام'),
                TextFilter::make('slug')->label('شناسه در آدرس'),
                TernaryFilter::make('is_active')->label('فعال'),
            ])
            ->recordActions([
                Action::make('edit')
                    ->label(__('filament-actions::edit.single.label'))
                    ->icon(Heroicon::PencilSquare)
                    ->authorize('update')
                    ->url(fn (Tenant $record): string => static::getUrl('edit', ['record' => $record])),
                Action::make('home')
                    ->label('صفحه‌ی خانه')
                    ->icon(Heroicon::OutlinedHome)
                    ->url(fn (Tenant $record): string => $record->homeUrl(), shouldOpenInNewTab: true)
                    ->visible(fn (Tenant $record): bool => $record->is_active),
                Action::make('makePrimary')
                    ->label('تعیین به‌عنوان اصلی')
                    ->icon(Heroicon::OutlinedStar)
                    ->requiresConfirmation()
                    ->modalDescription('صفحه‌ی خانه‌ی این مورد در آدرس اصلی سایت (/) نمایش داده می‌شود.')
                    ->visible(fn (Tenant $record): bool => $record->is_active && ! $record->is_primary)
                    ->action(function (Tenant $record): void {
                        $record->makePrimary();

                        Notification::make()->title("«{$record->name}» اصلی شد.")->success()->send();
                    }),
                DeleteAction::make()
                    ->modalDescription('نقش‌ها و دسترسی‌های این مورد هم پاک می‌شود. اگر داده‌ای (کارمند، کلاس، …) به آن وصل باشد حذف نمی‌شود و باید غیرفعالش کنید.')
                    ->visible(fn (Tenant $record): bool => ! $record->is_primary)
                    ->action(function (Tenant $record, DeleteAction $action): void {
                        if (($blocker = $record->deletionBlocker()) !== null) {
                            Notification::make()->title($blocker)->danger()->send();
                            $action->halt();
                        }

                        try {
                            $record->deleteWithAccess();
                        } catch (QueryException) {
                            Notification::make()
                                ->title("«{$record->name}» داده دارد و حذف نمی‌شود؛ به‌جای حذف، غیرفعالش کنید.")
                                ->danger()
                                ->send();
                            $action->halt();
                        }

                        $action->success();
                    }),
                ...collect(static::$recordActionFactories)->flatMap(fn (Closure $callback): iterable => $callback())->all(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageTenants::route('/'),
            'create' => CreateTenant::route('/create'),
            'edit' => EditTenant::route('/{record}/edit'),
        ];
    }
}
