<?php

namespace Modules\Document\Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Modules\Document\Enums\DocumentStatus;
use Modules\Document\Filament\RelationManagers\DocumentsRelationManager;
use Modules\Document\Models\Document;
use Modules\Document\Tests\Concerns\MakesDocuments;
use Modules\Employee\Filament\Resources\Employees\Pages\ViewEmployeeRelation;
use Modules\Employee\Models\Employee;
use Modules\Student\Filament\Resources\Students\Pages\ViewStudentRelation;
use Modules\Student\Filament\Resources\Students\StudentResource;
use Modules\Student\Models\Student;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

/**
 * The «مدارک» pages of employees and learners (ADR 0019).
 */
class DocumentsTabTest extends TestCase
{
    use InteractsWithTenants, MakesDocuments, RefreshDatabase;

    public function test_a_learner_row_opens_documents_on_a_dedicated_page(): void
    {
        Storage::fake('local');

        $branch = Tenant::factory()->create();
        $branch->makePrimary();
        $admin = User::factory()->create();
        $admin->makeSuperAdmin($branch);
        $type = $this->documentType($branch);
        $student = Student::factory()->for($branch)->create();
        $url = StudentResource::getUrl('view', ['record' => $student], tenant: $branch).'/documents';

        $this->actingAs($admin)
            ->get(StudentResource::getUrl('index', tenant: $branch))
            ->assertOk()
            ->assertSee('href="'.$url.'"', false);
        $this->get($url)
            ->assertOk()
            ->assertSeeLivewire(DocumentsRelationManager::class)
            ->assertSee('بارگذاری مدرک')
            ->assertDontSee('relationManagerTabs');

        $this->actingInPanel($admin, $branch);
        Livewire::test(ViewStudentRelation::class, [
            'record' => $student->getRouteKey(),
            'relationship' => 'documents',
        ])
            ->callAction('upload', data: ['document_type_id' => $type->id, 'files' => [self::image()]])
            ->assertHasNoActionErrors()
            ->assertDispatchedTo(DocumentsRelationManager::class, 'person-document-uploaded');

        $this->assertDatabaseHas(Document::class, [
            'document_type_id' => $type->id,
            'documentable_type' => $student->getMorphClass(),
            'documentable_id' => $student->id,
            'tenant_id' => $branch->id,
        ]);
    }

    public function test_the_employee_documents_page_uploads_a_document_from_its_header(): void
    {
        Storage::fake('local');

        $primary = Tenant::factory()->create();
        $primary->makePrimary();
        $branch = Tenant::factory()->create();
        $admin = User::factory()->create();
        $admin->makeSuperAdmin($primary);

        $idCard = $this->documentType($primary, ['title' => 'کارت ملی']);
        $employee = Employee::factory()->for($branch)->create();
        $mine = $this->uploadFor($employee, $this->documentType($primary, ['title' => 'شناسنامه']));
        $someoneElses = $this->uploadFor(Employee::factory()->for($branch)->create(), $idCard);

        $this->actingInPanel($admin, $branch);
        Livewire::test(DocumentsRelationManager::class, [
            'ownerRecord' => $employee,
            'pageClass' => ViewEmployeeRelation::class,
            'usesPageHeaderActions' => true,
        ])
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$someoneElses])
            ->assertTableActionVisible('approve', $mine)
            ->assertTableActionDoesNotExist('upload');

        Livewire::test(ViewEmployeeRelation::class, [
            'record' => $employee->getRouteKey(),
            'relationship' => 'documents',
        ])
            ->assertSee('شناسنامه')
            ->callAction('upload', data: ['document_type_id' => $idCard->id, 'files' => [self::image()]])
            ->assertHasNoActionErrors()
            ->assertDispatchedTo(DocumentsRelationManager::class, 'person-document-uploaded');

        $uploaded = Document::withoutTenantScope()->whereBelongsTo($idCard)->whereMorphedTo('documentable', $employee)->sole();
        $this->assertSame(DocumentStatus::Pending, $uploaded->status);
        $this->assertSame($branch->id, $uploaded->tenant_id);
        $this->assertSame($admin->id, $uploaded->uploaded_by_id);
    }
}
