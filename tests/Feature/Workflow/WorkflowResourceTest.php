<?php

namespace Tests\Feature\Workflow;

use App\Filament\Resources\Workflows\Pages\CreateWorkflow;
use App\Filament\Resources\Workflows\Pages\EditWorkflow;
use App\Filament\Resources\Workflows\Pages\ListWorkflows;
use App\Filament\Resources\Workflows\WorkflowResource;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowCase;
use App\Workflow\AssigneeType;
use App\Workflow\CaseStatus;
use App\Workflow\StepAction;
use App\Workflow\WorkflowSubjects;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Employee\Models\JobApplication;
use Tests\Concerns\BuildsWorkflows;
use Tests\Concerns\InteractsWithTenants;
use Tests\Fixtures\TenantNoteSubject;
use Tests\TestCase;

class WorkflowResourceTest extends TestCase
{
    use BuildsWorkflows, InteractsWithTenants, RefreshDatabase;

    private Tenant $head;

    private Tenant $west;

    private User $designer;

    private TenantNoteSubject $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->subject = new TenantNoteSubject;
        WorkflowSubjects::register($this->subject);

        $this->head = Tenant::factory()->create();
        $this->head->makePrimary();
        $this->west = Tenant::factory()->create();

        $this->roleWithPermissions('process_designer', ['ViewAny:Workflow', 'View:Workflow', 'Create:Workflow', 'Update:Workflow', 'Delete:Workflow']);
        $this->designer = User::factory()->create();
        foreach ([$this->head, $this->west] as $tenant) {
            $this->makeStaff($this->designer, $tenant);
            $this->grantRole($this->designer, $tenant, 'process_designer');
        }
    }

    public function test_a_workflow_is_designed_with_role_and_person_steps(): void
    {
        $this->grantRole($person = User::factory()->create(), $this->west, 'teacher');
        $reviewer = $this->globalRole('reviewer');
        $undoRepeaterFake = Repeater::fake();

        $this->actingInPanel($this->designer, $this->head);

        Livewire::test(CreateWorkflow::class)
            ->fillForm([
                'name' => 'بررسی یادداشت',
                'subject_type' => $this->subject->type(),
                'is_active' => true,
                'steps' => [
                    ['name' => 'بررسی', 'tenant_id' => $this->west->id, 'assignee_type' => AssigneeType::Role->value, 'role_id' => $reviewer->id, 'actions' => ['reject']],
                    ['name' => 'تأیید', 'tenant_id' => $this->west->id, 'assignee_type' => AssigneeType::User->value, 'user_id' => $person->id, 'actions' => []],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $undoRepeaterFake();

        $workflow = Workflow::query()->sole();
        $this->assertNull($workflow->tenant_id);
        [$first, $second] = $workflow->stepList();
        $this->assertSame($reviewer->id, $first->roleId);
        $this->assertSame($this->west->id, $first->tenantId);
        $this->assertSame($person->id, $second->userId);
        $this->assertNull($second->roleId);
    }

    public function test_a_person_step_needs_a_member_of_the_steps_tenant(): void
    {
        $outsider = User::factory()->create();
        $this->grantRole($outsider, $this->head, 'teacher');
        $undoRepeaterFake = Repeater::fake();

        $this->actingInPanel($this->designer, $this->head);

        Livewire::test(CreateWorkflow::class)
            ->fillForm([
                'name' => 'بررسی',
                'subject_type' => $this->subject->type(),
                'steps' => [
                    ['name' => 'تأیید', 'tenant_id' => $this->west->id, 'assignee_type' => AssigneeType::User->value, 'user_id' => $outsider->id],
                ],
            ])
            ->call('create')
            ->assertHasFormErrors(['steps.0.user_id']);

        $undoRepeaterFake();
        $this->assertSame(0, Workflow::query()->withoutGlobalScopes()->count());
    }

    public function test_the_designer_saves_deadlines_for_roles_and_people_and_can_turn_them_off(): void
    {
        $role = $this->globalRole('reviewer');
        $follower = User::factory()->create();
        $this->makeStaff($follower, $this->west);
        $undoRepeaterFake = Repeater::fake();
        $this->actingInPanel($this->designer, $this->head);

        Livewire::test(CreateWorkflow::class)
            ->assertSee('مهلت و پیگیری')
            ->fillForm([
                'name' => 'بررسی با مهلت',
                'subject_type' => $this->subject->type(),
                'steps' => [
                    $this->roleStep('بررسی', $this->west, $role->name) + ['deadline' => [
                        'enabled' => true, 'duration' => 2, 'unit' => 60, 'recipient_type' => 'role', 'role_id' => $role->id,
                    ]],
                    $this->roleStep('تأیید', $this->west, $role->name) + ['deadline' => [
                        'enabled' => true, 'duration' => 1, 'unit' => 1440, 'recipient_type' => 'user', 'user_id' => $follower->id,
                    ]],
                ],
            ])->call('create')->assertHasNoFormErrors();

        $workflow = Workflow::query()->sole();
        [$first, $second] = $workflow->stepList();
        $this->assertSame(120, $first->deadline->minutes());
        $this->assertSame(AssigneeType::Role, $first->deadline->recipientType);
        $this->assertSame($role->id, $first->deadline->recipientId);
        $this->assertSame(1440, $second->deadline->minutes());
        $this->assertSame(AssigneeType::User, $second->deadline->recipientType);
        $this->assertSame($follower->id, $second->deadline->recipientId);

        Livewire::test(EditWorkflow::class, ['record' => $workflow->getRouteKey()])
            ->assertFormSet(['steps.0.deadline.duration' => 2])
            ->set('data.steps.0.deadline.enabled', false)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertNull($workflow->refresh()->stepList()[0]->deadline);
        $undoRepeaterFake();
    }

    public function test_the_designer_rejects_an_invalid_duration_and_a_follow_up_user_from_another_tenant(): void
    {
        $outsider = User::factory()->create();
        $this->makeStaff($outsider, $this->head);
        $undoRepeaterFake = Repeater::fake();
        $this->actingInPanel($this->designer, $this->head);

        Livewire::test(CreateWorkflow::class)
            ->fillForm([
                'name' => 'بررسی با مهلت',
                'subject_type' => $this->subject->type(),
                'steps' => [
                    $this->roleStep('بررسی', $this->west, 'reviewer') + ['deadline' => [
                        'enabled' => true, 'duration' => 0, 'unit' => 60, 'recipient_type' => 'user', 'user_id' => $outsider->id,
                    ]],
                ],
            ])->call('create')->assertHasFormErrors(['steps.0.deadline.duration', 'steps.0.deadline.user_id']);

        $undoRepeaterFake();
        $this->assertDatabaseCount('workflows', 0);
    }

    public function test_a_step_can_leave_its_tenant_to_the_previous_steps_assignee(): void
    {
        $reviewer = $this->globalRole('reviewer');
        $interviewer = $this->globalRole('interviewer');
        $undoRepeaterFake = Repeater::fake();
        $this->actingInPanel($this->designer, $this->head);

        Livewire::test(CreateWorkflow::class)
            ->fillForm([
                'name' => 'استخدام',
                'subject_type' => $this->subject->type(),
                'steps' => [
                    ['name' => 'بررسی مدارک', 'tenant_id' => $this->head->id, 'assignee_type' => AssigneeType::Role->value, 'role_id' => $reviewer->id],
                    ['name' => 'مصاحبه', 'tenant_chosen_by_previous_step' => true, 'assignee_type' => AssigneeType::Role->value, 'role_id' => $interviewer->id, 'deadline' => [
                        'enabled' => true, 'duration' => 2, 'unit' => 1440, 'recipient_type' => 'role', 'role_id' => $reviewer->id,
                    ]],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        [$first, $second] = Workflow::query()->sole()->stepList();
        $this->assertFalse($first->tenantChosenByPreviousStep);
        $this->assertTrue($second->tenantChosenByPreviousStep);
        $this->assertFalse($second->hasTenant());
        $this->assertSame($interviewer->id, $second->roleId);
        $this->assertSame($reviewer->id, $second->deadline->recipientId);
        $this->assertSame("{$interviewer->display_name} در شعبه انتخابی مرحله‌ی قبل", $second->assigneeLabel());

        $undoRepeaterFake();
    }

    public function test_a_chosen_tenant_step_needs_a_previous_step_and_a_role(): void
    {
        $person = User::factory()->create();
        $this->grantRole($person, $this->west, 'teacher');
        $undoRepeaterFake = Repeater::fake();
        $this->actingInPanel($this->designer, $this->head);

        Livewire::test(CreateWorkflow::class)
            ->fillForm([
                'name' => 'استخدام',
                'subject_type' => $this->subject->type(),
                'steps' => [
                    $this->chosenTenantStep('مصاحبه', 'interviewer'),
                    ['name' => 'تأیید', 'tenant_chosen_by_previous_step' => true, 'assignee_type' => AssigneeType::User->value, 'user_id' => $person->id],
                ],
            ])
            ->call('create')
            ->assertHasFormErrors(['steps', 'steps.1.assignee_type']);

        $undoRepeaterFake();
        $this->assertDatabaseCount('workflows', 0);
    }

    public function test_only_the_primary_tenant_lists_and_opens_shared_workflow_definitions(): void
    {
        $own = $this->makeWorkflow($this->head, $this->subject->type(), [$this->roleStep('بررسی', $this->head, 'reviewer')]);
        $foreign = $this->makeWorkflow($this->west, $this->subject->type(), [$this->roleStep('بررسی', $this->west, 'reviewer')]);

        $this->actingInPanel($this->designer, $this->head);

        Livewire::test(ListWorkflows::class)->assertCanSeeTableRecords([$own, $foreign]);
        $this->get(WorkflowResource::getUrl('edit', ['record' => $foreign], tenant: $this->head))
            ->assertOk()
            ->assertDontSee('مستقل از شعبه');

        $branchIndex = WorkflowResource::getUrl('index', tenant: $this->west);
        $this->get(route('filament.admin.pages.dashboard', ['tenant' => $this->west]))
            ->assertOk()
            ->assertDontSee($branchIndex);

        $this->get($branchIndex)->assertForbidden();
        $this->get(WorkflowResource::getUrl('create', tenant: $this->west))->assertForbidden();
        $this->get(WorkflowResource::getUrl('view', ['record' => $own], tenant: $this->west))->assertForbidden();
        $this->get(WorkflowResource::getUrl('edit', ['record' => $own], tenant: $this->west))->assertForbidden();
    }

    public function test_collapsed_steps_stay_collapsed_when_a_step_is_added(): void
    {
        $workflow = $this->makeWorkflow($this->head, $this->subject->type(), [$this->roleStep('بررسی', $this->head, 'reviewer')]);

        $this->actingInPanel($this->designer, $this->head);

        // The browser keeps each step's collapsed state, which survives the re-render.
        $this->get(WorkflowResource::getUrl('edit', ['record' => $workflow], tenant: $this->head))
            ->assertOk()
            ->assertSee('filament:repeater:collapsed:form.steps-', escape: false);
    }

    public function test_the_workflow_page_draws_its_steps(): void
    {
        $person = User::factory()->create(['name' => 'رضا مدیری']);
        $this->grantRole($person, $this->head, 'teacher');
        $workflow = $this->makeWorkflow($this->head, $this->subject->type(), [
            $this->roleStep('بررسی شعبه', $this->west, 'reviewer', [StepAction::Reject]),
            $this->userStep('تأیید ستاد', $this->head, $person, [StepAction::Return]),
        ]);
        $this->globalRole('reviewer')->fill(['label' => 'بازبین'])->save();

        $this->actingAs($this->designer)
            ->get(WorkflowResource::getUrl('view', ['record' => $workflow], tenant: $this->head))
            ->assertOk()
            ->assertSeeInOrder(['شروع', 'بررسی شعبه', 'بازبین در '.$this->west->name, 'رد ← پایان', 'تأیید ستاد', 'رضا مدیری در '.$this->head->name, 'می‌تواند به مرحله‌ی قبل برگرداند', 'پایان: تأیید نهایی']);
    }

    public function test_staff_without_permission_cannot_design_workflows(): void
    {
        $clerk = User::factory()->create();
        $this->makeStaff($clerk, $this->head);

        $this->actingAs($clerk)->get(WorkflowResource::getUrl('index', tenant: $this->head))->assertForbidden();
    }

    public function test_hiring_workflows_created_in_the_primary_tenant_have_no_owner_tenant(): void
    {
        $this->actingInPanel($this->designer, $this->head);
        $reviewer = $this->globalRole('reviewer');
        $undoRepeaterFake = Repeater::fake();

        Livewire::test(CreateWorkflow::class)
            ->fillForm([
                'name' => 'فرایند استخدام مشترک',
                'subject_type' => (new JobApplication)->getMorphClass(),
                'steps' => [['name' => 'بررسی', 'tenant_id' => $this->head->id, 'assignee_type' => 'role', 'role_id' => $reviewer->id, 'actions' => []]],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $undoRepeaterFake();
        $workflow = Workflow::query()->sole();
        $this->assertNull($workflow->tenant_id);
        $this->assertSame($this->head->id, $workflow->stepList()[0]->tenantId);
    }

    public function test_workflow_counts_include_cases_from_all_tenants_without_unscoping_case_queries(): void
    {
        $workflow = $this->makeWorkflow($this->head, $this->subject->type(), [$this->roleStep('بررسی', $this->west, 'reviewer')]);
        foreach ([$this->head, $this->west] as $tenant) {
            WorkflowCase::query()->create([
                'tenant_id' => $tenant->id, 'workflow_id' => $workflow->id, 'workflow_name' => $workflow->name,
                'subject_type' => $this->subject->type(), 'subject_id' => 1, 'steps' => $workflow->steps,
                'status' => CaseStatus::InProgress, 'current_step' => 0,
            ]);
        }

        $this->actingInPanel($this->designer, $this->head);

        Livewire::test(ListWorkflows::class)->assertTableColumnStateSet('open_cases_count', 2, $workflow);
        $this->assertSame(1, WorkflowCase::query()->count());
        $this->assertSame(2, $workflow->cases()->count());
    }
}
