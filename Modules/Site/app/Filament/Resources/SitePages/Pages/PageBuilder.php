<?php

namespace Modules\Site\Filament\Resources\SitePages\Pages;

use App\Models\Tenant;
use App\Models\User;
use App\PublicSite\PublicSite;
use Filament\Actions\Action;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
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
use Modules\Site\Widgets\HeroBannerWidget;
use Modules\Site\Widgets\Widget;
use Modules\Site\Widgets\Widgets;
use Throwable;

/**
 * «صفحه‌ساز»: a page's widgets, managed apart from its settings (ADR 0011);
 * only its layout and widget columns are edited here (ADR 0240). Reached from the list's row action.
 */
class PageBuilder extends EditRecord
{
    protected static string $resource = PageResource::class;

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
        $columnNames = ['ستون اول', 'ستون دوم', 'ستون سوم'];

        return $schema->components([
            Section::make('چیدمان صفحه')
                ->columnSpanFull()
                ->schema([
                    ToggleButtons::make('column_count')
                        ->label('تعداد ستون‌ها')
                        ->helperText('در موبایل ستون‌ها زیر هم نمایش داده می‌شوند. با کم کردن ستون‌ها، ویجت‌های ستون‌های حذف‌شده به انتهای ستون آخر منتقل می‌شوند.')
                        ->options([1 => 'یک ستونه', 2 => 'دو ستونه', 3 => 'سه ستونه'])
                        ->inline()
                        ->grouped()
                        ->default(1)
                        ->required()
                        ->live()
                        ->dehydrateStateUsing(fn (string|int|null $state): int => max(1, min(Page::MAX_COLUMNS, (int) $state)))
                        ->afterStateUpdated(function (self $livewire): void {
                            $livewire->save(shouldRedirect: false);
                            // Widgets of removed columns now sit in the last one.
                            $livewire->fillForm();
                        }),
                ]),
            Section::make('ویجت‌های صفحه')
                ->columnSpanFull()
                ->schema([
                    Grid::make(['default' => 1, 'lg' => fn (Get $get): int => self::columnCountOf($get)])
                        ->schema(array_map(
                            fn (string $attribute, int $index): Fieldset => Fieldset::make(fn (Get $get): ?string => self::columnCountOf($get) > 1 ? $columnNames[$index] : null)
                                ->columns(1)
                                // One column needs no frame or name.
                                ->contained(fn (Get $get): bool => self::columnCountOf($get) > 1)
                                ->visible(fn (Get $get): bool => $index < self::columnCountOf($get))
                                ->schema([self::widgetBuilder($attribute)]),
                            Page::COLUMN_ATTRIBUTES,
                            array_keys(Page::COLUMN_ATTRIBUTES),
                        )),
                ]),
        ]);
    }

    private static function columnCountOf(Get $get): int
    {
        return max(1, min(Page::MAX_COLUMNS, (int) $get('column_count')));
    }

    private static function widgetBuilder(string $attribute): WidgetBuilder
    {
        return WidgetBuilder::make($attribute)
            ->hiddenLabel()
            ->blocks(Widgets::blocks())
            ->addActionLabel('افزودن ویجت')
            ->addAction(fn (Action $action): Action => self::saveAfter($action))
            // Adding and editing a widget happen in a modal only: the
            // list shows each widget's header (title, actions) and no
            // body, so there is nothing to fold or expand.
            ->blockPreviews()
            ->extraAttributes(['class' => '[&_.fi-fo-builder-item-content]:hidden [&_.fi-fo-builder-item]:rounded-md'])
            ->addBetweenAction(fn (Action $action): Action => self::saveAfter($action->label('درج ویجت در اینجا')))
            ->editAction(fn (Action $action): Action => self::saveAfter($action->modalSubmitActionLabel('ذخیره تغییرات')))
            ->deleteAction(fn (Action $action): Action => self::saveAfter($action->requiresConfirmation()))
            ->reorderAction(fn (Action $action): Action => self::saveAfter($action))
            ->moveUpAction(fn (Action $action): Action => self::saveAfter($action))
            ->moveDownAction(fn (Action $action): Action => self::saveAfter($action))
            ->blockNumbers(false)
            ->extraItemActions([
                self::saveAfter(self::toggleVisibilityAction()),
            ])
            ->default([]);
    }

    private static function saveAfter(Action $action): Action
    {
        return $action->after(fn (self $livewire) => $livewire->save(shouldRedirect: false));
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
                ->modalDescription('نشانی صفحهٔ مبدأ را وارد کنید. ویجت‌ها به انتهای این صفحه اضافه می‌شوند.')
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
                ->successNotificationTitle('ویجت‌ها درون‌ریزی شدند.'),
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

        $sourceColumns = $source->columnWidgets();

        if (array_merge(...$sourceColumns) === []) {
            throw ValidationException::withMessages([$errorKey => 'صفحهٔ مبدأ ویجتی برای درون‌ریزی ندارد.']);
        }

        $disk = Storage::disk('local');
        $copies = [];

        try {
            $destinationColumns = $destination->columnWidgets();

            // Each source column goes to the same destination column, or to
            // the last one when the destination has fewer columns.
            foreach ($sourceColumns as $index => $widgets) {
                foreach ($widgets as &$widget) {
                    if (($widget['type'] ?? null) !== HeroBannerWidget::type()) {
                        continue;
                    }

                    $slides = $widget['data']['slides'] ?? [];

                    foreach ($slides as &$slide) {
                        $path = (string) ($slide['image'] ?? '');
                        $filename = HeroBannerWidget::imageName($path, $source);

                        if ($filename === null) {
                            throw ValidationException::withMessages([$errorKey => 'یکی از تصاویر بنر در صفحهٔ مبدأ در دسترس نیست.']);
                        }

                        if (! isset($copies[$path])) {
                            $copies[$path] = HeroBannerWidget::imageDirectory($destination).'/'.Str::uuid().'.'.pathinfo($filename, PATHINFO_EXTENSION);

                            if (! $disk->copy($path, $copies[$path])) {
                                throw ValidationException::withMessages([$errorKey => 'کپی یکی از تصاویر بنر انجام نشد. تصویر را در صفحهٔ مبدأ بررسی کنید.']);
                            }
                        }

                        $slide['image'] = $copies[$path];
                    }

                    unset($slide);
                    $widget['data']['slides'] = $slides;
                }

                unset($widget);
                $target = min($index, count($destinationColumns) - 1);
                $destinationColumns[$target] = [...$destinationColumns[$target], ...$widgets];
            }

            $this->handleRecordUpdate($destination, array_combine(
                array_slice(Page::COLUMN_ATTRIBUTES, 0, count($destinationColumns)),
                $destinationColumns,
            ));
        } catch (Throwable $exception) {
            $disk->delete(array_values($copies));

            throw $exception;
        }

        $this->fillForm();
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
        return [$this->getCancelFormAction()->label('بازگشت')];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $this->contentVersion = self::contentVersion($this->getRecord());
        $data['column_count'] = $this->getRecord()->columnCount();

        foreach (Page::COLUMN_ATTRIBUTES as $attribute) {
            $data[$attribute] = Widgets::withDefaults($data[$attribute] ?? []);
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        // Hidden columns are not in the form data; they keep their stored
        // widgets, which a narrower layout moves into its last column.
        $stored = $this->getRecord()->only(Page::COLUMN_ATTRIBUTES);

        return [...$data, ...Page::fitColumns([...$stored, ...$data], $data['column_count'])];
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
        return hash('sha256', serialize([$page->column_count, ...array_map(fn (string $attribute): mixed => $page->{$attribute}, Page::COLUMN_ATTRIBUTES)]));
    }

    protected function getRedirectUrl(): ?string
    {
        return null;
    }
}
