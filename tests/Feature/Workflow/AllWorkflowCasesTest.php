<?php

namespace Tests\Feature\Workflow;

use App\Filament\Resources\AllWorkflowCases\AllWorkflowCasesResource;
use App\Filament\Resources\AllWorkflowCases\Pages\ListAllWorkflowCases;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowCase;
use App\Workflow\CaseStatus;
use App\Workflow\WorkflowEngine;
use App\Workflow\WorkflowSubjects;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsWorkflows;
use Tests\Concerns\InteractsWithTenants;
use Tests\Fixtures\TenantNote;
use Tests\Fixtures\TenantNoteSubject;
use Tests\TestCase;

class AllWorkflowCasesTest extends TestCase
{
    use BuildsWorkflows, InteractsWithTenants, RefreshDatabase;

    private Tenant $head;

    private Tenant $west;

    private User $reviewer;

    private User $manager;

    private User $monitor;

    private Workflow $workflow;

    protected function setUp(): void
    {
        parent::setUp();

        TenantNote::createTable();
        WorkflowSubjects::register(new TenantNoteSubject);

        $this->head = Tenant::factory()->create(['name' => 'ستاد']);
        $this->west = Tenant::factory()->create(['name' => 'غرب']);

        $this->reviewer = User::factory()->create();
        $this->makeStaff($this->reviewer, $this->west);
        $this->grantRole($this->reviewer, $this->west, 'reviewer');

        $this->manager = User::factory()->create(['name' => 'مدیر ستاد']);
        $this->makeStaff($this->manager, $this->head);

        $this->roleWithPermissions('case_monitor', ['ViewAny:WorkflowCase', 'View:WorkflowCase']);
        $this->monitor = User::factory()->create();
        foreach ([$this->head, $this->west] as $tenant) {
            $this->makeStaff($this->monitor, $tenant);
            $this->grantRole($this->monitor, $tenant, 'case_monitor');
        }

        $this->workflow = $this->makeWorkflow($this->head, (new TenantNoteSubject)->type(), [
            $this->roleStep('بررسی شعبه', $this->west, 'reviewer'),
            $this->userStep('تأیید ستاد', $this->head, $this->manager),
        ]);
    }

    public function test_it_lists_cases_in_progress_and_finished_across_permitted_branches(): void
    {
        $waiting = $this->startCase('در جریان', $this->head);
        app(WorkflowEngine::class)->approve($waiting, $this->reviewer);
        $done = $this->startCase('تمام‌شده', $this->head);
        app(WorkflowEngine::class)->approve($done, $this->reviewer);
        app(WorkflowEngine::class)->approve($done->refresh(), $this->manager);
        $foreign = $this->startCase('شعبه غرب', $this->west);

        $this->assertSame(CaseStatus::Completed, $done->refresh()->status);

        $foreignView = AllWorkflowCasesResource::getUrl('view', ['record' => $foreign], panel: 'admin', tenant: $this->west);
        $foreignChart = AllWorkflowCasesResource::getUrl('flowchart', ['record' => $foreign], panel: 'admin', tenant: $this->west);
        $this->actingInPanel($this->monitor, $this->head);
        Livewire::test(ListAllWorkflowCases::class)
            ->assertCanSeeTableRecords([$waiting, $done, $foreign])
            ->assertSee('مدیر ستاد (ستاد)')
            ->assertSee($foreignView)
            ->assertSee($foreignChart)
            ->filterTable('status', CaseStatus::Completed->value)
            ->assertCanSeeTableRecords([$done])
            ->assertCanNotSeeTableRecords([$waiting, $foreign]);

        $this->get(AllWorkflowCasesResource::getUrl('view', ['record' => $done], tenant: $this->head))
            ->assertOk()
            ->assertSee('تأیید نهایی')
            ->assertDontSee('تأیید و ارسال به مرحله‌ی بعد');
        $this->get(AllWorkflowCasesResource::getUrl('view', ['record' => $foreign], tenant: $this->head))->assertNotFound();
        $this->get($foreignView)->assertOk();
        $this->get($foreignChart)->assertOk();

        $this->actingInPanel($this->monitor, $this->west);
        Livewire::test(ListAllWorkflowCases::class)
            ->assertCanSeeTableRecords([$waiting, $done, $foreign]);
        $this->get(AllWorkflowCasesResource::getUrl('index', tenant: $this->west))
            ->assertOk()
            ->assertSee('مستقل از شعبه');
    }

    public function test_list_and_detail_permissions_follow_the_case_owner_branch(): void
    {
        $other = Tenant::factory()->create();
        $this->roleWithPermissions('case_lister', ['ViewAny:WorkflowCase']);
        $this->roleWithPermissions('case_reader', ['View:WorkflowCase']);
        $this->grantRole($this->manager, $this->head, 'case_monitor');
        $this->makeStaff($this->manager, $this->west);
        $this->grantRole($this->manager, $this->west, 'case_lister');
        $this->makeStaff($this->manager, $other);
        $this->grantRole($this->manager, $other, 'case_reader');

        $visible = $this->startCase('ستاد', $this->head);
        $listOnly = $this->startCase('فقط فهرست', $this->west);
        $hidden = $this->startCase('بدون مجوز فهرست', $other);
        $listOnlyView = AllWorkflowCasesResource::getUrl('view', ['record' => $listOnly], panel: 'admin', tenant: $this->west);
        $listOnlyChart = AllWorkflowCasesResource::getUrl('flowchart', ['record' => $listOnly], panel: 'admin', tenant: $this->west);

        $this->actingInPanel($this->manager, $other);
        Livewire::test(ListAllWorkflowCases::class)
            ->assertCanSeeTableRecords([$visible, $listOnly])
            ->assertCanNotSeeTableRecords([$hidden])
            ->assertDontSee($listOnlyView)
            ->assertDontSee($listOnlyChart);

        $listUrl = AllWorkflowCasesResource::getUrl('index', tenant: $other);
        $this->get(route('filament.admin.pages.dashboard', ['tenant' => $other]))->assertOk()->assertSee($listUrl);
        $this->get($listUrl)->assertOk();
        $this->get($listOnlyView)->assertForbidden();
        $this->get($listOnlyChart)->assertForbidden();
        $this->get(AllWorkflowCasesResource::getUrl('view', ['record' => $hidden], tenant: $other))->assertForbidden();
    }

    public function test_it_needs_the_permission_even_for_assignees(): void
    {
        $case = $this->startCase('در جریان', $this->head);

        $this->actingInPanel($this->reviewer, $this->west);
        $this->get(AllWorkflowCasesResource::getUrl('index', tenant: $this->west))->assertForbidden();

        $this->actingInPanel($this->manager, $this->head);
        $this->get(AllWorkflowCasesResource::getUrl('index', tenant: $this->head))->assertForbidden();
        $this->get(AllWorkflowCasesResource::getUrl('view', ['record' => $case], tenant: $this->head))->assertForbidden();
    }

    public function test_the_flowchart_shows_the_steps_the_case_copied_where_it_is_and_who_did_what(): void
    {
        $this->reviewer->update(['name' => 'بررسی‌کننده']);
        $waiting = $this->startCase('در جریان', $this->head);
        app(WorkflowEngine::class)->comment($waiting, $this->reviewer, 'مدارک کامل است');
        app(WorkflowEngine::class)->approve($waiting->refresh(), $this->reviewer, 'تأیید شد');
        $rejected = $this->startCase('رد شده', $this->head);
        app(WorkflowEngine::class)->reject($rejected, $this->reviewer, 'ناقص');
        $this->workflow->update(['steps' => [$this->roleStep('مرحله‌ی تازه', $this->west, 'reviewer')]]);

        $foreign = $this->startCase('شعبه غرب', $this->west);
        $flowchart = fn (WorkflowCase $case): string => AllWorkflowCasesResource::getUrl('flowchart', ['record' => $case], tenant: $this->head);

        $this->actingInPanel($this->monitor, $this->head);
        $this->get($flowchart($waiting))
            ->assertOk()
            ->assertSeeInOrder(['شروع فرایند', 'بررسی شعبه', 'انجام شد', 'یادداشت', 'بررسی‌کننده', 'مدارک کامل است', 'تأیید', 'بررسی‌کننده', 'تأیید شد', 'تأیید ستاد', 'مرحله‌ی فعلی', 'در انتظار مدیر ستاد'])
            ->assertDontSee('مرحله‌ی تازه')
            ->assertDontSee('در این مرحله رد شد')
            ->assertDontSee('رد ← پایان')
            ->assertDontSee('می‌تواند به مرحله‌ی قبل برگرداند')
            ->assertDontSee('پایان: تأیید نهایی');
        $this->get($flowchart($rejected))
            ->assertOk()
            ->assertSeeInOrder(['بررسی شعبه', 'در این مرحله رد شد', 'رد', 'بررسی‌کننده', 'ناقص', 'رد ← پایان'])
            ->assertDontSee('مرحله‌ی فعلی')
            ->assertDontSee('تأیید ستاد')
            ->assertDontSee('پایان: تأیید نهایی');
        $this->get($flowchart($foreign))->assertNotFound();

        $this->actingInPanel($this->manager, $this->head);
        $this->get($flowchart($waiting))->assertForbidden();
    }

    public function test_the_flowchart_only_shows_reached_steps_and_repeats_actual_return_visits(): void
    {
        $case = $this->startCase('مسیر واقعی', $this->head);
        $url = AllWorkflowCasesResource::getUrl('flowchart', ['record' => $case], tenant: $this->head);
        $this->actingInPanel($this->monitor, $this->head);

        $this->get($url)->assertOk()
            ->assertSee('بررسی شعبه')
            ->assertDontSee('تأیید ستاد')
            ->assertDontSee('رد ← پایان')
            ->assertDontSee('پایان: تأیید نهایی');

        $engine = app(WorkflowEngine::class);
        $engine->approve($case->refresh(), $this->reviewer, 'بررسی نخست');
        $engine->returnTo($case->refresh(), $this->manager, 0, 'نیاز به بازبینی');

        $this->get($url)->assertOk()
            ->assertSeeInOrder(['بررسی شعبه', 'بررسی نخست', 'تأیید ستاد', 'نیاز به بازبینی', 'برگشت', 'بررسی شعبه', 'مرحله‌ی فعلی'])
            ->assertDontSee('رد ← پایان')
            ->assertDontSee('پایان: تأیید نهایی');

        $engine->approve($case->refresh(), $this->reviewer, 'بررسی دوباره');
        $engine->approve($case->refresh(), $this->manager, 'پذیرفته شد');

        $this->get($url)->assertOk()
            ->assertSeeInOrder(['بررسی شعبه', 'بررسی نخست', 'تأیید ستاد', 'نیاز به بازبینی', 'بررسی شعبه', 'بررسی دوباره', 'تأیید ستاد', 'پذیرفته شد', 'پایان: تأیید نهایی'])
            ->assertDontSee('رد ← پایان')
            ->assertDontSee('مرحله‌ی فعلی');
    }

    private function startCase(string $title, Tenant $tenant): WorkflowCase
    {
        $note = TenantNote::query()->create(['title' => $title, 'tenant_id' => $tenant->id]);

        return app(WorkflowEngine::class)->start($this->workflow, $note);
    }
}
