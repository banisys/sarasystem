<?php

namespace Modules\Site\Filament\Resources\SitePages\Pages;

use App\Models\Tenant;
use App\Models\User;
use App\PublicSite\PublicSite;
use Filament\Actions\Action;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Modules\Site\Filament\Forms\WidgetBuilder;
use Modules\Site\Filament\Resources\SitePages\PageResource;
use Modules\Site\Models\Page;
use Modules\Site\Widgets\Widget;
use Modules\Site\Widgets\Widgets;
use Throwable;

/**
 * «صفحه‌ساز»: a page's widgets, managed apart from its settings (ADR 0011);
 * only its main column and sidebars are edited here (ADR 0242). Reached from the list's row action.
 */
class PageBuilder extends EditRecord
{
    protected static string $resource = PageResource::class;

    /** Changes are kept only by «ذخیره تغییرات», so leaving with unsaved ones asks first. */
    protected ?bool $hasUnsavedDataChangesAlert = true;

    /** Three columns of widgets side by side need the whole width. */
    protected Width|string|null $maxContentWidth = Width::Full;

    #[Locked]
    public string $contentVersion;

    public function getTitle(): string|Htmlable
    {
        return "صفحه‌ساز «{$this->getRecord()->title}»";
    }

    public function getBreadcrumb(): string
    {
        return 'صفحه‌ساز';
    }

    public function form(Schema $schema): Schema
    {
        // In DOM order, which RTL lays out right to left: right sidebar, main, left sidebar.
        return $schema->components([
            Grid::make(['default' => 1, 'lg' => 4])
                ->columnSpanFull()
                ->schema(array_map(fn (string $attribute): Section => self::column($attribute), Page::COLUMN_ATTRIBUTES)),
        ]);
    }

    /**
     * The main column spans two of four grid columns, each sidebar one. A
     * sidebar always shows its widgets; its toggle only says whether the
     * site shows it (ADR 0242).
     */
    private static function column(string $attribute): Section
    {
        $toggle = Page::SIDEBAR_TOGGLES[$attribute] ?? null;

        if ($toggle === null) {
            return Section::make('محتوای اصلی')
                ->columnSpan(['default' => 1, 'lg' => 2])
                ->schema([self::widgetBuilder($attribute)]);
        }

        return Section::make($attribute === 'right_sidebar_content' ? 'سایدبار راست' : 'سایدبار چپ')
            ->description(fn (Get $get): string => $get($toggle) ? 'در سایت نمایش داده می‌شود.' : 'غیرفعال: در سایت نمایش داده نمی‌شود.')
            ->columnSpan(1)
            ->afterHeader([
                Toggle::make($toggle)
                    ->hiddenLabel()
                    ->live(),
            ])
            ->extraAttributes(fn (Get $get): array => $get($toggle) ? [] : ['class' => 'opacity-60'])
            ->schema([self::widgetBuilder($attribute)]);
    }

    private static function widgetBuilder(string $attribute): WidgetBuilder
    {
        return WidgetBuilder::make($attribute)
            ->hiddenLabel()
            ->blocks(Widgets::blocks())
            ->addActionLabel('افزودن ویجت')
            // Adding and editing a widget happen in a modal only: the
            // list shows each widget's header (title, actions) and no
            // body, so there is nothing to fold or expand.
            ->blockPreviews()
            ->extraAttributes(['class' => '[&_.fi-fo-builder-item-content]:hidden [&_.fi-fo-builder-item]:rounded-md'])
            ->addBetweenAction(fn (Action $action): Action => $action->label('درج ویجت در اینجا'))
            ->editAction(fn (Action $action): Action => $action->modalSubmitActionLabel('تأیید'))
            ->deleteAction(fn (Action $action): Action => $action->requiresConfirmation())
            ->blockNumbers(false)
            ->extraItemActions([self::toggleVisibilityAction()])
            ->default([]);
    }

    private static function toggleVisibilityAction(): Action
    {
        $isVisible = fn (array $arguments, Builder $component): bool => Widget::isVisible($component->getRawState()[$arguments['item']]['data'] ?? []);

        return Action::make('toggleVisibility')
            ->label(fn (array $arguments, Builder $component): string => $isVisible($arguments, $component) ? 'مخفی کردن' : 'نمایش')
            ->icon(fn (array $arguments, Builder $component): Heroicon => $isVisible($arguments, $component) ? Heroicon::OutlinedEye : Heroicon::OutlinedEyeSlash)
            ->color(fn (array $arguments, Builder $component): string => $isVisible($arguments, $component) ? 'gray' : 'warning')
            ->iconButton()
            ->action(function (array $arguments, Builder $component) use ($isVisible): void {
                $state = $component->getRawState();
                $state[$arguments['item']]['data']['is_visible'] = ! $isVisible($arguments, $component);
                $component->rawState($state);

                // As Builder's own item actions do: in the browser only the
                // re-rendered parts of the form are sent back.
                $component->callAfterStateUpdated();
                $component->shouldPartiallyRenderAfterActionsCalled() ? $component->partiallyRender() : null;
            });
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('importWidgets')
                ->label('درون‌ریزی ویجت‌ها')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->modalDescription('نشانی صفحهٔ مبدأ را وارد کنید. ویجت‌ها به انتهای این صفحه اضافه می‌شوند و با «ذخیره تغییرات» ذخیره می‌شوند.')
                ->modalSubmitActionLabel('درون‌ریزی')
                ->schema([
                    TextInput::make('source_url')
                        ->label('نشانی صفحهٔ مبدأ')
                        ->helperText('نشانی عمومی یا لینک صفحه‌ساز در همین سامانه')
                        ->extraInputAttributes(['dir' => 'ltr'])
                        ->required()
                        ->maxLength(2048),
                ])
                ->action(fn (array $data, Schema $schema) => $this->importWidgets($data['source_url'], $schema->getStatePath().'.source_url'))
                ->successNotificationTitle('ویجت‌ها درون‌ریزی شدند. برای ماندگاری، تغییرات را ذخیره کنید.'),
            Action::make('view')
                ->label('مشاهده در سایت')
                ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                ->color('gray')
                ->url(fn (): string => $this->getRecord()->url(), shouldOpenInNewTab: true)
                ->visible(fn (): bool => $this->getRecord()->is_published),
        ];
    }

    private function importWidgets(string $address, string $errorKey): void
    {
        $this->authorizeAccess();

        $destination = $this->getRecord();
        $source = $this->findImportSource(trim($address));

        if ($source === null) {
            throw ValidationException::withMessages([$errorKey => 'صفحه‌ای با این نشانی پیدا نشد یا به آن دسترسی ندارید.']);
        }

        if ($source->is($destination)) {
            throw ValidationException::withMessages([$errorKey => 'نشانی صفحه‌ای دیگر را وارد کنید.']);
        }

        // What the source page shows: its main column and switched-on sidebars.
        $sourceColumns = $source->shownColumnWidgets();

        if (array_merge(...array_values($sourceColumns)) === []) {
            throw ValidationException::withMessages([$errorKey => 'صفحهٔ مبدأ ویجتی برای درون‌ریزی ندارد.']);
        }

        $disk = Storage::disk('local');
        $copies = [];
        $widgetTypes = Widgets::all();

        // Widget images are copied for the destination page.
        $copyImage = function (string $path) use ($source, $destination, $disk, &$copies, $errorKey): string {
            $filename = Widget::imageName($path, $source);

            if ($filename === null) {
                throw ValidationException::withMessages([$errorKey => 'یکی از تصاویر ویجت‌ها در صفحهٔ مبدأ در دسترس نیست.']);
            }

            if (! isset($copies[$path])) {
                $copies[$path] = Widget::imageDirectory($destination).'/'.Str::uuid().'.'.pathinfo($filename, PATHINFO_EXTENSION);

                if (! $disk->copy($path, $copies[$path])) {
                    throw ValidationException::withMessages([$errorKey => 'کپی یکی از تصاویر ویجت‌ها انجام نشد. تصویر را در صفحهٔ مبدأ بررسی کنید.']);
                }
            }

            return $copies[$path];
        };

        try {
            $formState = $this->form->getRawState();

            // Each source column goes to the same destination column; a
            // sidebar that receives widgets is switched on.
            foreach ($sourceColumns as $attribute => $widgets) {
                if ($widgets === []) {
                    continue;
                }

                foreach ($widgets as &$widget) {
                    $class = $widgetTypes[$widget['type'] ?? ''] ?? null;

                    if ($class !== null) {
                        $widget['data'] = $class::mapImagePaths($widget['data'] ?? [], $copyImage);
                    }
                }

                unset($widget);
                $formState[$attribute] = [...array_values($formState[$attribute] ?? []), ...Widgets::withDefaults($widgets)];

                if (isset(Page::SIDEBAR_TOGGLES[$attribute])) {
                    $formState[Page::SIDEBAR_TOGGLES[$attribute]] = true;
                }
            }

            // Into the form only: like every other change here, the import
            // is stored by «ذخیره تغییرات».
            $this->form->fill($formState);
        } catch (Throwable $exception) {
            $disk->delete(array_values($copies));

            throw $exception;
        }
    }

    private function findImportSource(string $address): ?Page
    {
        $parts = parse_url($address);

        if ($parts === false || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        if (isset($parts['scheme']) || isset($parts['host'])) {
            if (! filter_var($address, FILTER_VALIDATE_URL)
                || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
                || Request::create($address)->getSchemeAndHttpHost() !== request()->getSchemeAndHttpHost()) {
                return null;
            }
        } elseif (! str_starts_with($address, '/')) {
            return null;
        }

        $path = '/'.trim($parts['path'] ?? '', '/');
        $routeRequest = Request::create($path);
        $tenant = null;
        $pagePath = null;
        $recordId = null;
        $routeBaseName = PageResource::getRouteBaseName();

        foreach (['builder', 'edit'] as $page) {
            $route = Route::getRoutes()->getByName($routeBaseName.'.'.$page);

            if ($route?->matches($routeRequest)) {
                $parameters = (clone $route)->bind($routeRequest)->parameters();
                $tenant = Tenant::query()->active()->where('slug', $parameters['tenant'])->first();
                $recordId = filter_var($parameters['record'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

                break;
            }
        }

        if ($recordId === null) {
            [$tenant, $pagePath] = PublicSite::locate($path);
        }

        /** @var User $user */
        $user = auth()->user();

        if ($tenant === null || $recordId === false || ! $user->canAccessTenant($tenant)) {
            return null;
        }

        try {
            return $tenant->execute(function () use ($recordId, $pagePath, $user): ?Page {
                $user->unsetRelation('roles')->unsetRelation('permissions');

                $source = $recordId === null
                    ? Page::query()->where('path', $pagePath)->first()
                    : Page::query()->find($recordId);

                return $source !== null && (PageResource::canView($source) || PageResource::canEdit($source)) ? $source : null;
            });
        } finally {
            $user->unsetRelation('roles')->unsetRelation('permissions');
        }
    }

    protected function getFormActions(): array
    {
        return [
            $this->getSaveFormAction()->label('ذخیره تغییرات'),
            $this->getCancelFormAction()->label('بازگشت'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $this->contentVersion = self::contentVersion($this->getRecord());

        foreach (Page::COLUMN_ATTRIBUTES as $attribute) {
            $data[$attribute] = Widgets::withDefaults($data[$attribute] ?? []);
        }

        return $data;
    }

    /** @param array<string, mixed> $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return DB::transaction(function () use ($record, $data): Model {
            $current = Page::query()->lockForUpdate()->findOrFail($record->getKey());

            if ($this->contentVersion !== self::contentVersion($current)) {
                $message = 'ویجت‌های صفحه تغییر کرده‌اند. صفحه‌ساز را دوباره بارگذاری کنید.';
                Notification::make()->warning()->title($message)->send();

                throw ValidationException::withMessages(['data.content' => $message]);
            }

            parent::handleRecordUpdate($record, $data);
            $this->contentVersion = self::contentVersion($record->refresh());

            return $record;
        });
    }

    private static function contentVersion(Page $page): string
    {
        return hash('sha256', serialize($page->only([...Page::COLUMN_ATTRIBUTES, ...array_values(Page::SIDEBAR_TOGGLES)])));
    }

    protected function getRedirectUrl(): ?string
    {
        return null;
    }
}
