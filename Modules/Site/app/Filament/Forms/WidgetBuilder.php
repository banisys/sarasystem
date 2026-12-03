<?php

namespace Modules\Site\Filament\Forms;

use Filament\Actions\Action;
use Filament\Forms\Components\Builder;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\View\View;

class WidgetBuilder extends Builder
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->registerActions([
            Action::make('chooseWidget')
                ->label('افزودن ویجت')
                ->color('gray')
                ->icon('heroicon-o-plus')
                ->size('sm')
                ->modalHeading('افزودن ویجت')
                ->modalWidth(Width::TwoExtraLarge)
                ->modalSubmitAction(false)
                ->modalContent(fn (array $arguments): View => view('site::filament.widget-picker', [
                    'blocks' => $this->getBlockPickerBlocks(),
                    'builderKey' => $this->getKey(),
                    'afterItem' => $arguments['afterItem'] ?? null,
                ])),
        ]);
    }

    /**
     * Use the same picker for appending widgets and inserting between them.
     * Filament's original add actions still handle configuration and insertion.
     */
    protected function generateBlockPickerHtml(
        Action $action,
        array $blocks,
        string $key,
        string $triggerHtml,
        Alignment|string|null $actionAlignment = null,
        ?string $afterItem = null,
        array|int|null $columns = null,
        Width|string|null $width = null,
    ): string {
        $picker = clone $this->getAction('chooseWidget');

        return view('site::filament.widget-picker-trigger', [
            'picker' => $picker
                ->label($action->getLabel())
                ->arguments(['afterItem' => $afterItem]),
        ])->render();
    }
}
