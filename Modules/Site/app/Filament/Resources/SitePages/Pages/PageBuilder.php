<?php

namespace Modules\Site\Filament\Resources\SitePages\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\Builder;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Modules\Site\Filament\Forms\WidgetBuilder;
use Modules\Site\Filament\Resources\SitePages\PageResource;
use Modules\Site\Models\Page;
use Modules\Site\Widgets\Widget;
use Modules\Site\Widgets\Widgets;

/**
 * «صفحه‌ساز»: a page's widgets, managed apart from its settings (ADR 0011);
 * only the `content` column is edited here. Reached from the list's row action.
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
        return $schema->components([
            Section::make('ویجت‌های صفحه')
                ->columnSpanFull()
                ->schema([
                    WidgetBuilder::make('content')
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
                        ->default([]),
                ]),
        ]);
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
            Action::make('view')
                ->label('مشاهده در سایت')
                ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                ->color('gray')
                ->url(fn (): string => $this->getRecord()->url(), shouldOpenInNewTab: true)
                ->visible(fn (): bool => $this->getRecord()->is_published),
        ];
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
        $data['content'] = Widgets::withDefaults($data['content'] ?? []);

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
        return hash('sha256', serialize($page->content));
    }

    protected function getRedirectUrl(): ?string
    {
        return null;
    }
}
