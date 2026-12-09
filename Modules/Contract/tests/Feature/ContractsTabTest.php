<?php

namespace Modules\Contract\Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use App\Sms\SmsSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Contract\Enums\ContractStatus;
use Modules\Contract\Filament\RelationManagers\ContractsRelationManager;
use Modules\Contract\Models\Contract;
use Modules\Contract\Models\ContractType;
use Modules\Contract\Tests\Concerns\MakesContracts;
use Modules\Document\Filament\RelationManagers\DocumentsRelationManager;
use Modules\Employee\Filament\Resources\Employees\EmployeeResource;
use Modules\Employee\Filament\Resources\Employees\Pages\ViewEmployeeRelation;
use Modules\Employee\Models\Employee;
use Modules\Student\Filament\Resources\Students\StudentResource;
use Modules\Student\Models\Student;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\InteractsWithTenants;
use Tests\Fakes\FakeSmsSender;
use Tests\TestCase;

/**
 * Contracts on employees' and learners' pages (ADR 0020).
 */
class ContractsTabTest extends TestCase
{
    use InteractsWithTenants, MakesContracts, RefreshDatabase;

    private Tenant $primary;

    private Tenant $branch;

    private User $admin;

    private ContractType $type;

    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(SmsSender::class, new FakeSmsSender);

        $this->primary = Tenant::factory()->create();
        $this->primary->makePrimary();
        $this->branch = Tenant::factory()->create();

        $this->admin = User::factory()->create();
        $this->admin->makeSuperAdmin($this->primary);

        $this->type = $this->contractType($this->primary, ['title' => 'قرارداد کارمند']);
        $this->employee = $this->employeeIn($this->branch, User::factory()->create(['name' => 'سارا محمدی']));
    }

    public function test_employee_information_has_no_related_content(): void
    {
        $this->assertContains(ContractsRelationManager::class, EmployeeResource::getRelations());
        $this->assertContains(DocumentsRelationManager::class, EmployeeResource::getRelations());
        $this->actingAs($this->admin);
        $this->get(EmployeeResource::getUrl('view', ['record' => $this->employee], tenant: $this->branch))
            ->assertOk()
            ->assertSee('سارا محمدی')
            ->assertSee('کد پرسنلی')
            ->assertDontSee('relationManagerTabs')
            ->assertDontSeeLivewire(ContractsRelationManager::class)
            ->assertDontSeeLivewire(DocumentsRelationManager::class);
    }

    public function test_a_learner_row_opens_contracts_on_a_dedicated_page(): void
    {
        $student = Student::factory()->for($this->branch)->create();
        $url = StudentResource::getUrl('view', ['record' => $student], tenant: $this->branch).'/contracts';

        $this->actingAs($this->admin)
            ->get(StudentResource::getUrl('index', tenant: $this->branch))
            ->assertOk()
            ->assertSee('href="'.$url.'"', false);
        $this->get($url)
            ->assertOk()
            ->assertSeeLivewire(ContractsRelationManager::class)
            ->assertSee('قرارداد جدید')
            ->assertDontSee('relationManagerTabs');
    }

    public function test_learner_contracts_require_contract_view_permission(): void
    {
        $student = Student::factory()->for($this->branch)->create();
        $clerk = User::factory()->create();
        $this->makeStaff($clerk, $this->branch);
        $this->roleWithPermissions('learners_clerk', ['ViewAny:Student', 'View:Student']);
        $this->grantRole($clerk, $this->branch, 'learners_clerk');
        $url = StudentResource::getUrl('view', ['record' => $student], tenant: $this->branch).'/contracts';

        $this->actingAs($clerk)
            ->get(StudentResource::getUrl('index', tenant: $this->branch))
            ->assertOk()
            ->assertDontSee('href="'.$url.'"', false);
        $this->get($url)->assertNotFound();
    }

    public function test_employee_rows_open_each_authorized_content_section_on_its_own(): void
    {
        $otherEmployee = $this->employeeIn($this->primary);
        $informationUrl = EmployeeResource::getUrl('view', ['record' => $this->employee], tenant: $this->branch);
        $contractsUrl = $informationUrl.'/contracts';
        $documentsUrl = $informationUrl.'/documents';

        $this->actingAs($this->admin)
            ->get(EmployeeResource::getUrl('index', tenant: $this->branch))
            ->assertOk()
            ->assertSee('اطلاعات')
            ->assertDontSee('href="'.$informationUrl.'"', false)
            ->assertSee('href="'.$contractsUrl.'"', false)
            ->assertSee('href="'.$documentsUrl.'"', false)
            ->assertDontSee(EmployeeResource::getUrl('view', ['record' => $otherEmployee], tenant: $this->branch));

        $this->get($informationUrl.'?relation=1')
            ->assertOk()
            ->assertSee('کد پرسنلی')
            ->assertDontSeeLivewire(ContractsRelationManager::class)
            ->assertDontSeeLivewire(DocumentsRelationManager::class);
        $this->get($informationUrl.'/unknown')->assertNotFound();
        $this->get(EmployeeResource::getUrl('viewRelation', [
            'record' => $otherEmployee,
            'relationship' => 'contracts',
        ], tenant: $this->branch))->assertNotFound();

        $this->get($contractsUrl)
            ->assertOk()
            ->assertSeeLivewire(ContractsRelationManager::class)
            ->assertDontSeeLivewire(DocumentsRelationManager::class)
            ->assertDontSee('کد پرسنلی')
            ->assertDontSee('relationManagerTabs');
        $this->get($documentsUrl)
            ->assertOk()
            ->assertSeeLivewire(DocumentsRelationManager::class)
            ->assertDontSeeLivewire(ContractsRelationManager::class)
            ->assertDontSee('کد پرسنلی')
            ->assertDontSee('relationManagerTabs');
    }

    public function test_the_employee_contracts_page_prepares_a_draft_from_its_header(): void
    {
        $mine = $this->draftFor($this->employee, $this->type);
        $someoneElses = $this->draftFor($this->employeeIn($this->branch), $this->type);
        $amendmentType = $this->contractType($this->primary, ['title' => 'الحاقیه', 'is_amendment' => true]);

        $this->actingInPanel($this->admin, $this->branch);
        Livewire::test(ContractsRelationManager::class, [
            'ownerRecord' => $this->employee,
            'pageClass' => ViewEmployeeRelation::class,
            'usesPageHeaderActions' => true,
        ])
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$someoneElses])
            ->assertTableActionVisible('issue', $mine)
            ->assertTableActionDoesNotExist('prepare');

        Livewire::test(ViewEmployeeRelation::class, [
            'record' => $this->employee->getRouteKey(),
            'relationship' => 'contracts',
        ])
            ->assertSee($this->type->title)
            ->mountAction('prepare')
            ->assertFormFieldExists('contract_type_id', 'mountedActionSchema0', fn ($field): bool => array_keys($field->getOptions()) === [$this->type->id] && ! isset($field->getOptions()[$amendmentType->id]))
            ->set('mountedActions.0.data.contract_type_id', (string) $this->type->id)
            ->assertSet('mountedActions.0.data', fn (array $data): bool => array_key_exists('starts_on', $data))
            ->assertMountedActionModalSeeHtml([
                'متن قرارداد',
                '<span class="contract-auto-value" style="text-decoration: underline dotted; text-underline-offset: 0.2em;">سارا محمدی</span>',
                '<span data-type="mergeTag" data-id="starts_on">..................</span>',
            ])
            ->set('mountedActions.0.data.starts_on', '2026-12-01')
            ->assertMountedActionModalSeeHtml('<span data-type="mergeTag" data-id="starts_on">1405/09/10</span>')
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertDispatchedTo(ContractsRelationManager::class, 'contract-draft-created');

        $new = Contract::withoutTenantScope()->latest('id')->first();
        $this->assertTrue($new->contractable->is($this->employee));
        $this->assertSame(ContractStatus::Draft, $new->status);
        $this->assertSame('2026-12-01', $new->starts_on->toDateString());
    }

    public function test_the_tab_follows_contract_permissions(): void
    {
        $clerk = User::factory()->create();
        $this->makeStaff($clerk, $this->branch);
        $this->roleWithPermissions('employees_clerk', ['ViewAny:Employee', 'View:Employee']);
        $this->grantRole($clerk, $this->branch, 'employees_clerk');

        $this->actingInPanel($clerk, $this->branch);
        $this->assertFalse(ContractsRelationManager::canViewForRecord($this->employee, ViewEmployeeRelation::class));

        $contractsUrl = EmployeeResource::getUrl('viewRelation', [
            'record' => $this->employee,
            'relationship' => 'contracts',
        ], tenant: $this->branch);
        $this->get(EmployeeResource::getUrl('index', tenant: $this->branch))
            ->assertOk()
            ->assertDontSee('href="'.$contractsUrl.'"', false);
        $this->get($contractsUrl)->assertNotFound();

        $this->roleWithPermissions('employees_clerk', ['ViewAny:Contract']);
        $clerk->unsetRelation('roles')->unsetRelation('permissions');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->assertTrue(ContractsRelationManager::canViewForRecord($this->employee, ViewEmployeeRelation::class));
    }
}
