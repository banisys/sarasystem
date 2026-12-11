<?php

namespace Modules\Site\Filament\Pages;

use App\Models\Tenant;
use App\PublicSite\PublicSite;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Modules\Site\Models\SiteFooterSettings;
use UnitEnum;

class EditSiteFooter extends Page
{
    protected static ?string $slug = 'site-footer';

    protected static ?string $title = 'پاورقی سایت';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleGroup;

    protected static string|UnitEnum|null $navigationGroup = 'وب‌سایت';

    protected static ?int $navigationSort = 10;

    /** @var array<string, mixed> */
    public array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isSuperAdmin();
    }

    public function mount(): void
    {
        $this->form->fill(SiteFooterSettings::forTenant($this->tenant()));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('importFooter')
                ->label('درون‌ریزی پاورقی')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->modalDescription('تنظیمات مبدأ جایگزین مقادیر فعلی فرم می‌شود. برای انتشار، تغییرات را ذخیره کنید.')
                ->modalSubmitActionLabel('درون‌ریزی')
                ->schema([
                    Select::make('source_tenant_id')
                        ->label(config('madreseyeto.tenant_label').' مبدأ')
                        ->options(fn (): array => Tenant::query()->active()->whereKeyNot($this->tenant()->getKey())
                            ->orderBy('name')->pluck('name', 'id')->all())
                        ->searchable()
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $source = Tenant::query()->active()->whereKeyNot($this->tenant()->getKey())->findOrFail($data['source_tenant_id']);

                    $this->form->fill(SiteFooterSettings::forTenant($source));
                })
                ->successNotificationTitle('پاورقی در فرم بارگذاری شد.'),
            Action::make('viewSite')
                ->label('مشاهدهٔ سایت')
                ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                ->color('gray')
                ->url(fn (): string => PublicSite::url($this->tenant()), shouldOpenInNewTab: true),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->livewireSubmitHandler('save')
                ->extraAttributes(['novalidate' => true])
                ->footer([Action::make('save')->label('ذخیرهٔ تغییرات')->submit('save')]),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('چیدمان')
                ->description('این پاورقی در همهٔ صفحه‌های عمومی همین '.config('madreseyeto.tenant_label').' نمایش داده می‌شود.')
                ->columns(['md' => 2, 'xl' => 4])
                ->schema([
                    Select::make('columns')->label('تعداد ستون در دسکتاپ')
                        ->options([1 => '۱', 2 => '۲', 3 => '۳', 4 => '۴', 5 => '۵', 6 => '۶'])
                        ->dehydrateStateUsing(fn (string|int $state): int => (int) $state)
                        ->required(),
                    Select::make('width')->label('عرض محتوا')
                        ->options(['contained' => 'هم‌عرض محتوای سایت', 'full' => 'تمام عرض'])
                        ->required(),
                    Select::make('spacing')->label('فاصلهٔ بالا و پایین')
                        ->options(['compact' => 'کم', 'normal' => 'معمولی', 'spacious' => 'زیاد'])
                        ->required(),
                    Select::make('alignment')->label('تراز محتوا')
                        ->options(['start' => 'ابتدای سطر', 'center' => 'وسط'])
                        ->required(),
                    Toggle::make('enabled')->label('نمایش پاورقی')->rules(['required', 'boolean']),
                    Toggle::make('show_border')->label('خط بالای پاورقی')->rules(['required', 'boolean']),
                    Toggle::make('show_tenants')->label('فهرست شعبه‌های فعال')->rules(['required', 'boolean']),
                ]),
            Section::make('رنگ‌ها')
                ->columns(['md' => 2, 'xl' => 4])
                ->schema([
                    ColorPicker::make('background_color')->label('پس‌زمینه')->required()->hexColor(),
                    ColorPicker::make('heading_color')->label('عنوان‌ها')->required()->hexColor(),
                    ColorPicker::make('text_color')->label('متن')->required()->hexColor(),
                    ColorPicker::make('link_color')->label('پیوندها')->required()->hexColor(),
                ]),
            Section::make('محتوا')->schema([
                Repeater::make('sections')
                    ->label('بخش‌های پاورقی')
                    ->helperText('بخش‌ها به‌ترتیب در ستون‌ها چیده می‌شوند و در موبایل زیر هم می‌آیند.')
                    ->addActionLabel('افزودن بخش')
                    ->defaultItems(0)
                    ->maxItems(12)
                    ->collapsed()
                    ->reorderableWithButtons()
                    ->itemLabel(fn (array $state): ?string => $state['title'] ?? null)
                    ->schema([
                        TextInput::make('title')->label('عنوان بخش')->trim()->required()->string()->maxLength(100)->live(onBlur: true),
                        Textarea::make('text')->label('متن بخش')->trim()->string()->maxLength(1000)->rows(3),
                        Repeater::make('links')
                            ->label('پیوندها')
                            ->addActionLabel('افزودن پیوند')
                            ->defaultItems(0)
                            ->maxItems(15)
                            ->reorderableWithButtons()
                            ->columns(2)
                            ->schema([
                                TextInput::make('label')->label('عنوان پیوند')->trim()->required()->string()->maxLength(100),
                                TextInput::make('url')->label('نشانی پیوند')
                                    ->placeholder('/contact یا https://example.com')
                                    ->extraInputAttributes(['dir' => 'ltr'])
                                    ->trim()
                                    ->required()
                                    ->string()
                                    ->maxLength(2048)
                                    ->regex('~\A(?:https?://[^/\s\\\\][^\s\\\\]*|mailto:[^\s\\\\]+|tel:\+?[0-9][0-9-]*|/(?!/)[^\s\\\\]*)\z~i')
                                    ->validationMessages(['regex' => 'نشانی باید با /، https://، http://، mailto: یا tel: شروع شود.']),
                                Toggle::make('new_tab')->label('باز شدن در زبانهٔ جدید')->rules(['required', 'boolean']),
                            ]),
                    ]),
                TextInput::make('bottom_text')
                    ->label('متن پایانی')
                    ->helperText('برای نمونه، نام سازمان یا متن حق نشر.')
                    ->trim()
                    ->string()
                    ->maxLength(255),
            ]),
        ]);
    }

    public function save(): void
    {
        $tenant = $this->tenant();
        $configuration = $this->form->getState();

        $tenant->execute(fn () => SiteFooterSettings::query()->updateOrCreate(
            ['tenant_id' => $tenant->getKey()],
            ['configuration' => $configuration],
        ));

        Notification::make()->success()->title('پاورقی سایت ذخیره شد.')->send();
    }

    private function tenant(): Tenant
    {
        $tenant = Filament::getTenant();
        abort_unless($tenant instanceof Tenant && static::canAccess(), 403);

        return $tenant;
    }
}
