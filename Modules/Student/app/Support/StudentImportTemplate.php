<?php

namespace Modules\Student\Support;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Modules\Student\Filament\Imports\StudentImporter;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StudentImportTemplate
{
    public static function download(User $actor, Tenant $tenant): StreamedResponse
    {
        $spreadsheet = self::spreadsheet($actor, $tenant);

        return response()->streamDownload(
            fn () => (new Xlsx($spreadsheet))->save('php://output'),
            "students-{$tenant->slug}.xlsx",
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    public static function spreadsheet(User $actor, Tenant $tenant): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet()->setTitle('ثبت‌نام')->setRightToLeft(true);
        $sheet->freezePane('A2');
        $roles = LearnerRegistrationRoles::assignable($actor, $tenant);
        $columns = StudentImporter::getColumns();

        foreach ($columns as $index => $column) {
            $letter = Coordinate::stringFromColumnIndex($index + 1);
            $sheet->setCellValueExplicit($letter.'1', $column->getExampleHeader(), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit($letter.'2', $column->getExample(), DataType::TYPE_STRING);
            $sheet->getColumnDimension($letter)->setWidth(24);
            $sheet->getStyle($letter.':'.$letter)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);

            if ($column->getName() === 'roles' && $roles->isNotEmpty()) {
                self::addRoleList($spreadsheet, $sheet, $letter, $roles->map(fn (Role $role): string => $role->display_name)->unique()->values()->all());
            }
        }

        $lastColumn = Coordinate::stringFromColumnIndex(count($columns));
        $sheet->getStyle('A1:'.$lastColumn.'1')->getFont()->setBold(true);
        $sheet->getStyle('A2:'.$lastColumn.'2')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FEF3C7');

        $guide = $spreadsheet->createSheet()->setTitle('راهنما')->setRightToLeft(true);
        $guide->getColumnDimension('A')->setWidth(110);
        $guide->fromArray([
            ['عنوان ستون‌ها را تغییر ندهید. ردیف زرد را پاک کنید یا با اطلاعات واقعی جایگزین کنید.'],
            ['نام و نام خانوادگی، کد ملی یا کد اتباع و موبایل ورود را در هر ردیف وارد کنید.'],
            ['تاریخ را شمسی بنویسید، مانند ۱۴۰۴/۰۷/۰۱. تاریخ خالی یعنی امروز.'],
            ['نقش را از فهرست انتخاب کنید. چند نقش را با «،» جدا کنید. اگر نقش خالی باشد، نقش پیش‌فرض فراگیر در صورت مجاز بودن اعمال می‌شود.'],
        ]);

        return $spreadsheet;
    }

    /**
     * @param  list<string>  $roles
     */
    private static function addRoleList(Spreadsheet $spreadsheet, Worksheet $sheet, string $column, array $roles): void
    {
        $lists = $spreadsheet->createSheet()->setTitle('lists')->setSheetState(Worksheet::SHEETSTATE_HIDDEN);

        foreach ($roles as $index => $role) {
            $lists->setCellValueExplicit('A'.($index + 1), $role, DataType::TYPE_STRING);
        }

        $validation = (new DataValidation)
            ->setType(DataValidation::TYPE_LIST)
            ->setErrorStyle(DataValidation::STYLE_WARNING)
            ->setAllowBlank(true)
            ->setShowDropDown(true)
            ->setShowErrorMessage(true)
            ->setErrorTitle('نقش‌ها')
            ->setError('برای چند نقش، نام‌ها را با «،» جدا کنید.')
            ->setFormula1('lists!$A$1:$A$'.count($roles));

        $sheet->setDataValidation($column.'2:'.$column.'2000', $validation);
    }
}
