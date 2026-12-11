<?php

namespace Modules\Student\Filament\Resources\Students\Pages;

use App\Filament\Actions\SpreadsheetImportAction;
use App\Models\Tenant;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;
use Modules\Student\Filament\Actions\QuickCreateStudentAction;
use Modules\Student\Filament\Imports\StudentImporter;
use Modules\Student\Filament\Resources\Students\StudentResource;
use Modules\Student\Support\StudentImportTemplate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListStudents extends ListRecords
{
    protected static string $resource = StudentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            SpreadsheetImportAction::make('importStudents')
                ->label('ورود از فایل')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->color('gray')
                ->modalHeading('ورود '.config('madreseyeto.learner_plural_label').' از فایل')
                ->authorize(fn (): bool => StudentResource::canCreate())
                ->registerModalActions([
                    Action::make('downloadTemplate')
                        ->label('دریافت فایل نمونه‌ی Excel')
                        ->icon(Heroicon::OutlinedArrowDownTray)
                        ->link()
                        ->authorize(fn (): bool => StudentResource::canCreate())
                        ->action(fn (): StreamedResponse => StudentImportTemplate::download(auth()->user(), Tenant::current())),
                ])
                ->modalDescription(fn (SpreadsheetImportAction $action): HtmlString => new HtmlString(
                    e('فایل نمونه را دریافت کنید، ردیف نمونه را با اطلاعات فراگیران جایگزین کنید و فایل را بارگذاری کنید. هر ردیف در '.config('madreseyeto.tenant_label').' فعلی ثبت می‌شود.')
                    .'<div class="mt-2">'.$action->getModalAction('downloadTemplate')->toHtml().'</div>'
                ))
                ->importer(StudentImporter::class)
                ->options(fn (): array => ['tenant_id' => Tenant::current()->getKey()]),
            QuickCreateStudentAction::make(),
        ];
    }
}
