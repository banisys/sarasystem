<?php

namespace Tests\Feature\Workflow;

use App\Filament\Resources\WorkflowCases\Pages\ListWorkflowCases;
use App\Filament\Resources\WorkflowCases\WorkflowCaseResource;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkflowCase;
use App\Workflow\WorkflowEngine;
use App\Workflow\WorkflowSubjects;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsWorkflows;
use Tests\Concerns\InteractsWithTenants;
use Tests\Fixtures\TenantNote;
use Tests\Fixtures\TenantNoteSubject;
use Tests\TestCase;

class WorkflowDeadlineTest extends TestCase
{
    use BuildsWorkflows, InteractsWithTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        TenantNote::createTable();
        WorkflowSubjects::register(new TenantNoteSubject);
    }

    public function test_an_overdue_case_goes_once_to_the_follow_up_role_in_the_step_tenant(): void
    {
        $this->freezeSecond();
        $owner = Tenant::factory()->create();
        $branch = Tenant::factory()->create();
        [$assignee, $follower, $secondFollower, $outsider, $nonStaff] = User::factory()->count(5)->create();
        $this->grantRole($assignee, $branch, 'reviewer');
        foreach ([$follower, $secondFollower] as $staff) {
            $this->makeStaff($staff, $branch);
            $this->grantRole($staff, $branch, 'supervisor');
        }
        $this->makeStaff($follower, $owner);
        $this->makeStaff($outsider, $branch);
        $this->grantRole($outsider, $owner, 'supervisor');
        $this->grantRole($nonStaff, $branch, 'supervisor');
        $step = $this->roleStep('بررسی شعبه', $branch, 'reviewer') + ['deadline' => [
            'enabled' => true, 'duration' => 15, 'unit' => 1, 'recipient_type' => 'role', 'role_id' => $this->globalRole('supervisor')->id,
        ]];
        $case = $this->startCase($owner, [$step]);
        $engine = app(WorkflowEngine::class);
        $engine->claim($case, $assignee);

        $url = WorkflowCaseResource::getUrl('view', ['record' => $case], panel: 'admin', tenant: $branch);
        $this->actingAs($follower)->get($url)->assertNotFound();
        $this->travel(14)->minutes();
        $this->artisan('workflows:notify-overdue')->assertSuccessful();
        $this->assertSame(0, $follower->notifications()->count());

        $this->travel(1)->minute();
        $this->artisan('workflows:notify-overdue')->assertSuccessful();
        $this->artisan('workflows:notify-overdue')->assertSuccessful();

        $notice = $follower->notifications()->sole();
        $this->assertSame('پایان مهلت مرحله؛ نیازمند پیگیری', $notice->data['title']);
        $this->assertSame($url, $notice->data['actions'][0]['url']);
        $this->assertSame(1, $secondFollower->notifications()->count());
        $this->assertSame(0, $outsider->notifications()->count());
        $this->assertSame(0, $nonStaff->notifications()->count());
        $this->assertSame($assignee->id, $case->refresh()->claimed_by_id);
        $this->assertFalse($engine->canAct($case, $follower));

        $this->get($url)->assertOk()
            ->assertSee('مهلت این مرحله به پایان رسیده است.')
            ->assertDontSee('تأیید نهایی');
        $this->actingInPanel($follower, $owner);
        Livewire::test(ListWorkflowCases::class)
            ->assertCanSeeTableRecords([$case])
            ->assertSee('نیازمند پیگیری')
            ->assertSee($url);
        $this->get(WorkflowCaseResource::getUrl('view', ['record' => $case], panel: 'admin', tenant: $owner))->assertNotFound();
        $this->actingAs($outsider)->get($url)->assertNotFound();
    }

    public function test_a_return_restarts_the_deadline_and_completed_cases_send_no_more_follow_ups(): void
    {
        $this->freezeSecond();
        $branch = Tenant::factory()->create();
        [$assignee, $follower] = User::factory()->count(2)->create();
        $this->makeStaff($follower, $branch);
        $timed = $this->userStep('بررسی', $branch, $assignee) + ['deadline' => [
            'enabled' => true, 'duration' => 1, 'unit' => 60, 'recipient_type' => 'user', 'user_id' => $follower->id,
        ]];
        $case = $this->startCase($branch, [$timed, $this->userStep('تأیید', $branch, $assignee)]);
        $finishedEarly = $this->startCase($branch, [$timed]);
        $engine = app(WorkflowEngine::class);
        $engine->approve($finishedEarly, $assignee);

        $this->travel(1)->hour();
        $this->artisan('workflows:notify-overdue')->assertSuccessful();
        $this->assertSame(1, $follower->notifications()->count());

        $engine->approve($case, $assignee);
        $this->assertNull($case->step_due_at);
        $this->assertFalse($case->isVisibleInCartableTo($follower));
        $engine->returnTo($case, $assignee, 0, 'بررسی دوباره');
        $this->assertNull($case->step_followed_up_at);

        $this->travel(59)->minutes();
        $this->artisan('workflows:notify-overdue')->assertSuccessful();
        $this->assertSame(1, $follower->notifications()->count());

        $this->travel(1)->minute();
        $this->artisan('workflows:notify-overdue')->assertSuccessful();
        $this->assertSame(2, $follower->notifications()->count());
        $this->assertTrue($case->isVisibleInCartableTo($follower));

        $engine->reject($case, $assignee, 'پایان بررسی');
        $this->assertFalse($case->isVisibleInCartableTo($follower));
        $this->travel(1)->hour();
        $this->artisan('workflows:notify-overdue')->assertSuccessful();
        $this->assertSame(2, $follower->notifications()->count());
    }

    /** @param list<array<string, mixed>> $steps */
    private function startCase(Tenant $owner, array $steps): WorkflowCase
    {
        $workflow = $this->makeWorkflow($owner, TenantNote::class, $steps);
        $note = $owner->execute(fn (): TenantNote => TenantNote::query()->create(['title' => 'پیگیری پرونده']));

        return app(WorkflowEngine::class)->start($workflow, $note);
    }
}
