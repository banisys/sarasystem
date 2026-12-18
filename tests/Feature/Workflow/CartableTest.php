<?php

namespace Tests\Feature\Workflow;

use App\Filament\Resources\WorkflowCases\Pages\ListWorkflowCases;
use App\Filament\Resources\WorkflowCases\Pages\ViewWorkflowCase;
use App\Filament\Resources\WorkflowCases\WorkflowCaseResource;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowCase;
use App\Workflow\CaseStatus;
use App\Workflow\StepAction;
use App\Workflow\WorkflowEngine;
use App\Workflow\WorkflowSubjects;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsWorkflows;
use Tests\Concerns\InteractsWithTenants;
use Tests\Fixtures\TenantNote;
use Tests\Fixtures\TenantNoteSubject;
use Tests\TestCase;

class CartableTest extends TestCase
{
    use BuildsWorkflows, InteractsWithTenants, RefreshDatabase;

    private Tenant $head;

    private Tenant $west;

    private User $reviewer;

    private User $manager;

    private TenantNoteSubject $subject;

    private Workflow $workflow;

    protected function setUp(): void
    {
        parent::setUp();

        TenantNote::createTable();
        $this->subject = new TenantNoteSubject;
        WorkflowSubjects::register($this->subject);

        $this->head = Tenant::factory()->create(['name' => 'ستاد']);
        $this->west = Tenant::factory()->create(['name' => 'غرب']);

        $this->reviewer = User::factory()->create();
        $this->makeStaff($this->reviewer, $this->west);
        $this->grantRole($this->reviewer, $this->west, 'reviewer');

        $this->manager = User::factory()->create();
        $this->makeStaff($this->manager, $this->head);

        $this->workflow = $this->makeWorkflow($this->head, $this->subject->type(), [
            $this->roleStep('بررسی شعبه', $this->west, 'reviewer'),
            $this->userStep('تأیید ستاد', $this->head, $this->manager, [StepAction::Reject, StepAction::Return]),
        ]);
    }

    public function test_the_cartable_lists_only_the_users_cases_across_accessible_branches(): void
    {
        $atWest = $this->startCase('ارجاع شعبه');
        $this->makeStaff($this->reviewer, $this->head);

        $atHead = $this->startCase('ارجاع ستاد', $this->makeWorkflow($this->head, $this->subject->type(), [
            $this->userStep('بررسی ستاد', $this->head, $this->reviewer),
        ]));
        $wrongRole = $this->startCase('نقش شعبه‌ی دیگر', $this->makeWorkflow($this->head, $this->subject->type(), [
            $this->roleStep('مدیریت ستاد', $this->head, 'reviewer'),
        ]));
        $inaccessibleBranch = Tenant::factory()->create();
        $noAccess = $this->startCase('شعبه بدون دسترسی', $this->makeWorkflow($this->head, $this->subject->type(), [
            $this->userStep('بررسی', $inaccessibleBranch, $this->reviewer),
        ]));

        $westCaseUrl = WorkflowCaseResource::getUrl('view', ['record' => $atWest], panel: 'admin', tenant: $this->west);

        foreach ([$this->head, $this->west] as $tenant) {
            $this->actingInPanel($this->reviewer, $tenant);
            Livewire::test(ListWorkflowCases::class)
                ->assertCanSeeTableRecords([$atWest, $atHead])
                ->assertCanNotSeeTableRecords([$wrongRole, $noAccess])
                ->assertSee($westCaseUrl);

            $this->assertSame('2', WorkflowCaseResource::getNavigationBadge());
        }

        $this->get(WorkflowCaseResource::getUrl('index', tenant: $this->head))
            ->assertOk()
            ->assertSee('مستقل از شعبه');
        $this->get($westCaseUrl)->assertOk()->assertDontSee('مستقل از شعبه');
        $this->get(WorkflowCaseResource::getUrl('view', ['record' => $atWest], tenant: $this->head))->assertNotFound();
        $this->get(WorkflowCaseResource::getUrl('view', ['record' => $wrongRole], tenant: $this->head))->assertNotFound();
    }

    public function test_a_case_shows_its_subject_and_history(): void
    {
        $case = $this->startCase('گزارش ماهانه');

        $this->actingAs($this->reviewer)
            ->get(WorkflowCaseResource::getUrl('view', ['record' => $case], tenant: $this->west))
            ->assertOk()
            ->assertSee('یادداشت گزارش ماهانه')
            ->assertSee('بررسی شعبه')
            ->assertSee('شروع فرایند');
    }

    public function test_the_assignee_approves_and_the_case_moves_on(): void
    {
        $case = $this->startCase('اول');
        $this->actingInPanel($this->reviewer, $this->west);

        Livewire::test(ViewWorkflowCase::class, ['record' => $case->getRouteKey()])
            ->callAction('approve', data: ['comment' => 'تأیید شد'])
            ->assertHasNoActionErrors()
            ->assertRedirect(WorkflowCaseResource::getUrl('index', tenant: $this->west));

        $this->assertSame(1, $case->refresh()->current_step);
        $this->assertSame(1, $this->manager->notifications()->count());
    }

    public function test_the_approval_dialog_asks_the_tenant_of_a_chosen_tenant_step(): void
    {
        $interviewer = User::factory()->create();
        $this->makeStaff($interviewer, $this->head);
        $this->grantRole($interviewer, $this->head, 'interviewer');
        $case = $this->startCase('اول', $this->makeWorkflow($this->head, $this->subject->type(), [
            $this->roleStep('بررسی شعبه', $this->west, 'reviewer'),
            $this->chosenTenantStep('مصاحبه', 'interviewer'),
        ]));
        $this->actingInPanel($this->reviewer, $this->west);

        Livewire::test(ViewWorkflowCase::class, ['record' => $case->getRouteKey()])
            ->callAction('approve', data: ['next_tenant_id' => $this->west->id])
            ->assertHasActionErrors(['next_tenant_id']);

        Livewire::test(ViewWorkflowCase::class, ['record' => $case->getRouteKey()])
            ->callAction('approve', data: ['next_tenant_id' => $this->head->id])
            ->assertHasNoActionErrors();

        $case->refresh();
        $this->assertSame(1, $case->current_step);
        $this->assertSame($this->head->id, $case->assignee_tenant_id);
        $this->assertSame(1, $interviewer->notifications()->count());
    }

    public function test_the_last_approval_asks_the_subjects_completion_fields(): void
    {
        $case = $this->startCase('اول');
        app(WorkflowEngine::class)->approve($case, $this->reviewer);
        $this->actingInPanel($this->manager, $this->head);

        Livewire::test(ViewWorkflowCase::class, ['record' => $case->getRouteKey()])
            ->assertActionVisible('reject')
            ->assertActionVisible('return')
            ->assertActionHidden('editSubject')
            ->callAction('approve', data: ['code' => ''])
            ->assertHasActionErrors(['code' => 'required']);

        Livewire::test(ViewWorkflowCase::class, ['record' => $case->getRouteKey()])
            ->callAction('approve', data: ['code' => 'X9'])
            ->assertHasNoActionErrors();

        $this->assertSame(CaseStatus::Completed, $case->refresh()->status);
        $this->assertSame(['event' => 'completed', 'data' => ['code' => 'X9']], end($this->subject->events));
    }

    public function test_rejecting_needs_a_reason(): void
    {
        $case = $this->startCase('اول');
        $this->actingInPanel($this->reviewer, $this->west);

        Livewire::test(ViewWorkflowCase::class, ['record' => $case->getRouteKey()])
            ->callAction('reject', data: ['comment' => ''])
            ->assertHasActionErrors(['comment' => 'required']);

        Livewire::test(ViewWorkflowCase::class, ['record' => $case->getRouteKey()])
            ->callAction('reject', data: ['comment' => 'ناقص'])
            ->assertHasNoActionErrors();

        $this->assertSame(CaseStatus::Rejected, $case->refresh()->status);
    }

    public function test_the_subject_can_be_edited_where_the_step_allows_it(): void
    {
        $case = $this->startCase('اول');
        $this->actingInPanel($this->reviewer, $this->west);

        Livewire::test(ViewWorkflowCase::class, ['record' => $case->getRouteKey()])
            // Nothing to go back to at the first step.
            ->assertActionHidden('return')
            ->callAction('editSubject', data: ['title' => 'اصلاح‌شده'])
            ->assertHasNoActionErrors();

        $this->assertSame('اصلاح‌شده', TenantNote::withoutTenantScope()->find($case->subject_id)->title);
    }

    private function startCase(string $title, ?Workflow $workflow = null): WorkflowCase
    {
        $note = TenantNote::query()->create(['title' => $title, 'tenant_id' => $this->head->id]);

        return app(WorkflowEngine::class)->start($workflow ?? $this->workflow, $note);
    }
}
