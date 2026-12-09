<?php

namespace Modules\Student\Tests\Feature;

use App\Authorization\DefaultRoles;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use BezhanSalleh\FilamentShield\Support\Utils;
use Filament\Actions\Imports\Models\Import;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Modules\Student\Enums\StudentStatus;
use Modules\Student\Filament\Imports\StudentImporter;
use Modules\Student\Filament\Resources\Students\Pages\ListStudents;
use Modules\Student\Models\Student;
use Modules\Student\Support\StudentImportTemplate;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class StudentImportTest extends TestCase
{
    use InteractsWithTenants, RefreshDatabase;

    public function test_the_import_modal_downloads_an_excel_template_with_assignable_roles(): void
    {
        $branch = Tenant::factory()->create();
        $registrar = $this->registrar($branch);
        $role = Role::findOrCreate(DefaultRoles::LEARNER, 'web');
        $this->actingInPanel($registrar, $branch);

        Livewire::test(ListStudents::class)
            ->callAction([TestAction::make('importStudents'), TestAction::make('downloadTemplate')])
            ->assertFileDownloaded("students-{$branch->slug}.xlsx");

        $template = StudentImportTemplate::spreadsheet($registrar, $branch);
        $roles = array_column($template->getSheetByName('lists')->toArray(), 0);
        $this->assertContains($role->display_name, $roles);
        $this->assertNotContains(Role::findByName(Utils::getPanelUserRoleName(), 'web')->display_name, $roles);
        $this->assertSame('list', $template->getSheet(0)->getDataValidationCollection()['F2:F2000']->getType());
    }

    public function test_upload_registers_learners_in_the_current_branch_and_reports_rejected_rows(): void
    {
        $branch = Tenant::factory()->create(['name' => 'مرکز']);
        $otherBranch = Tenant::factory()->create();
        $learnerRole = Role::findOrCreate(DefaultRoles::LEARNER, 'web');
        $attendeeRole = Role::findOrCreate('attendee', 'web');
        $existing = User::factory()->create(['name' => 'نام قبلی', 'national_code' => '0499370899']);
        Student::factory()->for($otherBranch)->for($existing)->create();
        $registrar = $this->registrar($branch);
        $this->actingInPanel($registrar, $branch);
        $template = StudentImportTemplate::spreadsheet($registrar, $branch);
        $rows = [
            ['مریم نوری', '۰۰۱۳۵۴۲۴۱۹', '۰۹۱۲۱۱۱۲۲۳۳', 'L-101', '۱۴۰۴/۰۷/۰۱', ''],
            ['نام دیگر', '0499370899', '09121112234', '', '', $attendeeRole->display_name],
            ['تکراری', '0499370899', '09121112234', '', '', ''],
            ['نقش غیرمجاز', '123456789012', '09121112235', '', '', Utils::getPanelUserRoleName()],
        ];

        foreach ($rows as $offset => $row) {
            foreach ($row as $index => $value) {
                $cell = Coordinate::stringFromColumnIndex($index + 1).($offset + 3);
                $template->getSheet(0)->setCellValueExplicit($cell, $value, DataType::TYPE_STRING);
            }
        }

        Livewire::test(ListStudents::class)
            ->mountAction('importStudents')
            ->fillForm(['file' => $this->upload($template)])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $import = Import::query()->sole();
        $errors = $import->failedRows()->pluck('validation_error')->implode(' ');
        $this->assertSame([5, 2, 3], [$import->total_rows, $import->successful_rows, $import->getFailedRowsCount()], $errors);
        $this->assertStringContainsString('ردیف نمونه', $errors);
        $this->assertStringContainsString('از قبل', $errors);
        $this->assertStringContainsString('اجازه‌ی دادنش را ندارید', $errors);

        $student = Student::query()->where('student_code', 'L-101')->sole();
        $this->assertSame($branch->id, $student->tenant_id);
        $this->assertSame(StudentStatus::Active, $student->status);
        $this->assertSame('0013542419', $student->user->national_code);
        $this->assertSame('09121112233', $student->user->mobile);
        $this->assertSame('2025-09-23', $student->enrolled_at->toDateString());
        $this->assertSame([$learnerRole->id], $student->user->roleIdsIn($branch));
        $this->assertSame([], $student->user->roleIdsIn($otherBranch));

        $this->assertSame(2, Student::query()->count());
        $this->assertSame('نام قبلی', $existing->refresh()->name);
        $this->assertSame([$attendeeRole->id], $existing->roleIdsIn($branch));
        $this->assertDatabaseMissing(User::class, ['national_code' => '123456789012']);
    }

    public function test_the_import_action_rejects_a_template_missing_the_identifier_column(): void
    {
        $branch = Tenant::factory()->create();
        $registrar = $this->registrar($branch);
        $this->actingInPanel($registrar, $branch);
        $template = StudentImportTemplate::spreadsheet($registrar, $branch);
        $template->getSheet(0)->setCellValue('B1', 'ستون دیگر');

        Livewire::test(ListStudents::class)
            ->mountAction('importStudents')
            ->fillForm(['file' => $this->upload($template)])
            ->callMountedAction()
            ->assertHasFormErrors(['file']);

        $this->assertDatabaseCount(Import::class, 0);
    }

    public function test_list_access_does_not_authorize_an_import_in_another_branch(): void
    {
        $branch = Tenant::factory()->create();
        $otherBranch = Tenant::factory()->create();
        $registrar = $this->registrar($branch);
        $this->makeStaff($registrar, $otherBranch);
        $this->grantRole($registrar, $otherBranch, 'learner-viewer');
        $this->actingInPanel($registrar, $otherBranch);

        Livewire::test(ListStudents::class)
            ->assertActionHidden('importStudents')
            ->mountAction('importStudents')
            ->assertActionNotMounted('importStudents');

        $import = new Import;
        $import->user()->associate($registrar);

        StudentImporter::test(options: ['tenant_id' => $otherBranch->id], import: $import)
            ->import(['name' => 'مریم نوری', 'national_code' => '0013542419', 'mobile' => '09121112233'])
            ->assertHasNoErrors()
            ->assertHasRowFailure('اجازه‌ی ثبت فراگیر در این شعبه را ندارید.');

        $this->assertDatabaseCount(Student::class, 0);
    }

    private function registrar(Tenant $branch): User
    {
        $this->roleWithPermissions('learner-viewer', ['ViewAny:Student']);
        $this->roleWithPermissions('learner-importer', ['Create:Student']);
        $registrar = User::factory()->create();
        $this->makeStaff($registrar, $branch);
        $this->grantRole($registrar, $branch, 'learner-viewer');
        $this->grantRole($registrar, $branch, 'learner-importer');

        return $registrar;
    }

    private function upload(Spreadsheet $spreadsheet): UploadedFile
    {
        ob_start();
        (new Xlsx($spreadsheet))->save('php://output');

        return UploadedFile::fake()->createWithContent('students.xlsx', ob_get_clean());
    }
}
