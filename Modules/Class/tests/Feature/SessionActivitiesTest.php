<?php

namespace Modules\Class\Tests\Feature;

use App\Http\Middleware\ResolveCurrentTenant;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Livewire\Livewire;
use Modules\Class\Enums\SessionActivity;
use Modules\Class\Enums\SessionKind;
use Modules\Class\Filament\Resources\ClassRoles\Pages\ListClassRoles;
use Modules\Class\Models\ClassRole;
use Modules\Class\Models\Classroom;
use Modules\Class\Models\ClassSession;
use Modules\Class\Services\ClassMembers;
use Modules\Class\Services\Online\OnlineEntry;
use Nwidart\Modules\Facades\Module;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

/**
 * What class roles do in each kind of session (ADR 0235).
 */
class SessionActivitiesTest extends TestCase
{
    use InteractsWithTenants, RefreshDatabase;

    private Tenant $primary;

    private Tenant $west;

    private Classroom $classroom;

    protected function setUp(): void
    {
        parent::setUp();

        config(['inertia.ssr.enabled' => false]);
        Storage::fake('local');

        $this->travelTo(CarbonImmutable::parse('2026-11-01 09:00'));
        $this->primary = Tenant::factory()->create();
        $this->primary->makePrimary();
        $this->west = Tenant::factory()->create();
        $this->west->makeCurrent();
        $this->roleWithPermissions('member', []);
        $this->classroom = Classroom::factory()->for($this->west)->create();
    }

    /**
     * @param  list<string>  $expected
     */
    #[DataProvider('grantedActivities')]
    public function test_staff_do_only_what_their_role_grants_in_the_kind_of_session(SessionKind $kind, array $expected): void
    {
        $supervisor = $this->member(ClassRole::factory()->for($this->primary)->create(['session_activities' => [
            'regular' => ['attendance', 'gallery'],
            'non_instructional' => ['content', 'homework', 'reminders', 'online'],
            'exam' => ['seating', 'exams'],
        ]]));

        $this->assertSame($expected, $this->activitiesOf($supervisor, $this->sessionOf($kind)));
    }

    /**
     * @return array<string, array{SessionKind, list<string>}>
     */
    public static function grantedActivities(): array
    {
        return [
            'teaching session' => [SessionKind::Regular, ['attendance', 'gallery']],
            'non-instructional session' => [SessionKind::NonInstructional, ['content', 'homework', 'reminders', 'online']],
            'exam session' => [SessionKind::Exam, ['exams', 'seating']],
        ];
    }

    public function test_the_sessions_own_teacher_does_everything_whatever_the_role_grants(): void
    {
        $teacher = $this->member(ClassRole::factory()->for($this->primary)->granting()->create());
        $lesson = $this->sessionOf(SessionKind::Regular, $teacher);
        $exam = $this->sessionOf(SessionKind::Exam, $teacher);

        $this->assertSame(['attendance', 'content', 'homework', 'exams', 'gallery', 'reminders', 'online'], $this->activitiesOf($teacher, $lesson));
        $this->assertContains('seating', $this->activitiesOf($teacher, $exam));
    }

    public function test_a_role_in_another_class_grants_nothing_here(): void
    {
        $supervisor = $this->member(ClassRole::factory()->for($this->primary)->create(), Classroom::factory()->for($this->west)->create());

        $this->as($supervisor, route('my-classes.session', $this->sessionOf(SessionKind::Regular)))->assertNotFound();
    }

    public function test_submissions_without_the_activity_are_refused(): void
    {
        $observer = $this->member(ClassRole::factory()->for($this->primary)->granting()->create());
        $session = $this->sessionOf(SessionKind::Regular);
        $exam = $this->sessionOf(SessionKind::Exam);
        $later = ClassSession::factory()->create(['classroom_id' => $this->classroom->id, 'starts_at' => '2026-11-08 10:00', 'ends_at' => '2026-11-08 11:00']);

        $this->as($observer, route('my-classes.content', $session), 'post', ['summary' => 'متن'])->assertSessionHasErrors(['form' => 'شما مطالب جلسه‌های این کلاس را ثبت نمی‌کنید.']);
        $this->as($observer, route('my-classes.attendance', $session), 'post', ['rows' => [['user_id' => $observer->id, 'status' => 'present']]])->assertSessionHasErrors(['form' => 'شما حضور و غیاب این کلاس را نمی‌گیرید.']);
        $this->as($observer, route('my-classes.gallery.store', $session), 'post', ['file' => UploadedFile::fake()->image('board.jpg')])->assertForbidden();
        $this->as($observer, route('my-classes.reminders.store', [$session, $later]), 'post', ['body' => 'متن'])->assertNotFound();
        $this->as($observer, route('my-classes.seating.update', $exam), 'patch', ['layout' => ['rows' => 1, 'columns' => 1, 'seats' => [null]]])->assertForbidden();
        $this->assertNull($session->fresh()->summary);
    }

    public function test_staff_without_hosting_enter_the_online_room_as_participants(): void
    {
        $host = $this->member(ClassRole::factory()->for($this->primary)->granting(SessionActivity::Online)->create());
        $observer = $this->member(ClassRole::factory()->for($this->primary)->granting(SessionActivity::Attendance)->create());
        $stranger = $this->person();
        $session = $this->sessionOf(SessionKind::Regular);
        $entry = app(OnlineEntry::class);

        $this->assertTrue($entry->asHost($host, $session));
        $this->assertFalse($entry->asHost($observer, $session));
        $this->assertNull($entry->asHost($stranger, $session));
    }

    public function test_a_staff_role_is_created_with_the_chosen_activities(): void
    {
        $this->actingInPanel(User::factory()->superAdmin()->create(), $this->primary);

        Livewire::test(ListClassRoles::class)
            ->mountAction(CreateAction::class)
            ->assertSchemaStateSet(['session_activities' => SessionActivity::defaults(false)])
            // Seating is only for exams, content never is.
            ->fillForm(['title' => 'ناظر آزمون', 'session_activities' => ['regular' => ['seating'], 'non_instructional' => [], 'exam' => ['content', 'attendance', 'seating']]])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertEquals(
            ['regular' => [], 'non_instructional' => [], 'exam' => ['attendance', 'seating']],
            ClassRole::definedRoles()->where('title', 'ناظر آزمون')->sole()->session_activities,
        );
    }

    public function test_turning_a_role_into_an_attendee_role_takes_its_activities_back(): void
    {
        $role = ClassRole::factory()->for($this->primary)->create();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $this->primary);

        Livewire::test(ListClassRoles::class)
            ->mountAction(TestAction::make(EditAction::class)->table($role))
            ->fillForm(['is_attendee' => true])
            ->assertSchemaStateSet(['session_activities' => ['regular' => [], 'non_instructional' => [], 'exam' => []]])
            // A class monitor may take attendance, but not manage exams.
            ->fillForm(['session_activities' => ['regular' => ['attendance', 'exams'], 'non_instructional' => [], 'exam' => []]])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertEquals(['regular' => ['attendance'], 'non_instructional' => [], 'exam' => []], $role->fresh()->session_activities);
    }

    public function test_the_list_sums_up_each_roles_activities(): void
    {
        $default = ClassRole::factory()->for($this->primary)->create();
        $limited = ClassRole::factory()->for($this->primary)->granting(SessionActivity::Attendance)->create();
        $learner = ClassRole::factory()->for($this->primary)->attendee()->create();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $this->primary);

        Livewire::test(ListClassRoles::class)
            ->assertTableColumnStateSet('activities_regular', ['همهٔ فعالیت‌ها'], $default)
            ->assertTableColumnStateSet('activities_exam', ['همه به‌جز چیدمان صندلی'], $default)
            ->assertTableColumnStateSet('activities_regular', ['حضور و غیاب'], $limited)
            ->assertTableColumnStateSet('activities_regular', null, $learner);
    }

    /**
     * What the user panel offers the person in the session.
     *
     * @return list<string>
     */
    private function activitiesOf(User $user, ClassSession $session): array
    {
        $props = [];
        $this->as($user, route('my-classes.session', $session))->assertOk()
            ->assertInertia(function (AssertableInertia $page) use (&$props): void {
                $props = $page->toArray()['props'];
            });

        $offered = [
            'attendance' => $props['attendance'] !== null,
            'content' => $props['contentForm'] !== null,
            'homework' => $props['submissions'] !== null,
            'exams' => $props['session']['exams_url'] !== null || ! Module::isEnabled('Exam'),
            'seating' => $props['seating'] !== null,
            'gallery' => $props['gallery']['can_upload'],
            'reminders' => $props['reminderTimeline'] !== null,
            'online' => app(OnlineEntry::class)->asHost($user, $session) === true,
        ];

        return array_keys(array_filter($offered));
    }

    private function sessionOf(SessionKind $kind, ?User $teacher = null): ClassSession
    {
        $factory = $teacher === null ? ClassSession::factory() : ClassSession::factory()->taughtBy($teacher);

        return $factory->create([
            'classroom_id' => $this->classroom->id, 'kind' => $kind,
            'starts_at' => '2026-11-01 10:00', 'ends_at' => '2026-11-01 11:30',
            'homework' => $kind === SessionKind::Exam ? null : 'تمرین ۱',
        ]);
    }

    private function member(ClassRole $role, ?Classroom $classroom = null): User
    {
        $person = $this->person();
        app(ClassMembers::class)->add($classroom ?? $this->classroom, $role, [$person->id]);

        return $person;
    }

    private function person(): User
    {
        $user = User::factory()->create();
        $this->grantRole($user, $this->west, 'member');

        return $user;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function as(User $user, string $url, string $method = 'get', array $data = []): TestResponse
    {
        return $this->actingAs($user)
            ->withSession([ResolveCurrentTenant::SESSION_KEY => $this->west->id])
            ->{$method}($url, $data);
    }
}
