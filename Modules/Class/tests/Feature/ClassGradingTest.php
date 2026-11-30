<?php

namespace Modules\Class\Tests\Feature;

use App\Http\Middleware\ResolveCurrentTenant;
use App\Models\Guardianship;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Modules\Class\Enums\AttendanceStatus;
use Modules\Class\Filament\Resources\ScorePeriods\ScorePeriodResource;
use Modules\Class\Models\Attendance;
use Modules\Class\Models\ClassMember;
use Modules\Class\Models\ClassRole;
use Modules\Class\Models\Classroom;
use Modules\Class\Models\ClassSchedule;
use Modules\Class\Models\ClassSession;
use Modules\Class\Models\Score;
use Modules\Class\Models\ScorePeriod;
use Modules\Class\Models\Subject;
use Modules\Class\Models\Term;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class ClassGradingTest extends TestCase
{
    use InteractsWithTenants, RefreshDatabase;

    public function test_periods_are_managed_under_classes_in_the_primary_branch(): void
    {
        [$primary, $branch] = $this->gradingPeriod();
        $admin = User::factory()->create();
        $admin->makeSuperAdmin($primary);

        $this->assertSame('کلاس‌ها', ScorePeriodResource::getNavigationGroup());
        $this->actingAs($admin)->get(ScorePeriodResource::getUrl('index', tenant: $primary))
            ->assertOk()->assertSee('دوره‌های نمره‌دهی');
        $this->get(ScorePeriodResource::getUrl('index', tenant: $branch))->assertForbidden();
    }

    public function test_a_class_can_grade_and_publish_its_own_report_card_without_an_academic_record(): void
    {
        [$primary, $branch, $subject, $period] = $this->gradingPeriod();
        [$teacher, $learner, $guardian] = User::factory()->count(3)->create();
        foreach ([$teacher, $learner, $guardian] as $user) {
            $this->grantRole($user, $branch, 'member');
        }

        $attendee = ClassRole::factory()->for($primary)->attendee()->create();
        $classA = $this->gradedClass($branch, $period, $subject, $teacher, $learner, $attendee);
        $classB = $this->gradedClass($branch, $period, $subject, $teacher, $learner, $attendee);
        Guardianship::query()->create(['guardian_id' => $guardian->id, 'ward_id' => $learner->id, 'relationship' => 'father']);

        $this->withSession([ResolveCurrentTenant::SESSION_KEY => $branch->id])->actingAs($teacher);
        $this->get(route('class.scores.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Class::ScoreBooks')->has('assignments', 2));
        $this->get(route('class.scores.show', ['classroom' => $classA, 'subjectId' => $subject->id]))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Class::ScoreBook')->where('scale', 'numeric')->has('rows', 1));

        $this->post(route('class.scores.store', ['classroom' => $classA, 'subjectId' => $subject->id]), [
            'period_id' => $period->id, 'rows' => [['user_id' => $guardian->id, 'score' => 14]],
        ])->assertSessionHasErrors('form');

        foreach ([[$classA, 14], [$classB, 19]] as [$classroom, $score]) {
            $this->post(route('class.scores.store', ['classroom' => $classroom, 'subjectId' => $subject->id]), [
                'period_id' => $period->id, 'rows' => [['user_id' => $learner->id, 'score' => $score]],
            ])->assertSessionHasNoErrors();
        }

        $this->assertSame(['14.00', '19.00'], Score::query()->orderBy('classroom_id')->pluck('score')->all());
        $session = ClassSession::factory()->for($classB, 'classroom')->create(['starts_at' => now(), 'ends_at' => now()->addHour()]);
        Attendance::factory()->for($session, 'session')->for($learner, 'user')->create(['status' => AttendanceStatus::Absent]);

        $pdf = route('class.report-cards.pdf', ['periodId' => $period->id, 'classroomId' => $classA->id, 'for' => $learner->id]);
        $this->actingAs($guardian)->get($pdf)->assertNotFound();
        $period->update(['is_published' => true]);

        $this->get(route('class.report-cards.index', ['for' => $learner->id]))->assertInertia(function (AssertableInertia $page) use ($classA, $classB): void {
            $page->component('Class::ReportCards')->has('cards', 2);
            $cards = collect($page->toArray()['props']['cards'])->keyBy('classroom');
            $this->assertSame('14', $cards[$classA->title]['average']);
            $this->assertSame(0, $cards[$classA->title]['absences']);
            $this->assertSame('19', $cards[$classB->title]['average']);
            $this->assertSame(1, $cards[$classB->title]['absences']);
        });
        $this->get($pdf)->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->actingAs($teacher)->get($pdf)->assertNotFound();
        $this->post(route('class.scores.store', ['classroom' => $classA, 'subjectId' => $subject->id]), [
            'period_id' => $period->id, 'rows' => [['user_id' => $learner->id, 'score' => 15]],
        ])->assertSessionHasErrors(['form' => 'ثبت نمره‌ی این دوره بسته است.']);
    }

    public function test_the_same_users_cannot_access_a_class_score_book_or_pdf_from_another_branch(): void
    {
        [$primary, $branch, $subject, $period] = $this->gradingPeriod();
        $otherBranch = Tenant::factory()->create();
        [$teacher, $learner] = User::factory()->count(2)->create();
        foreach ([$teacher, $learner] as $user) {
            $this->grantRole($user, $branch, 'member');
            $this->grantRole($user, $otherBranch, 'member');
        }
        $attendee = ClassRole::factory()->for($primary)->attendee()->create();
        $classroom = $this->gradedClass($branch, $period, $subject, $teacher, $learner, $attendee);
        Score::query()->create([
            'tenant_id' => $branch->id, 'period_id' => $period->id, 'classroom_id' => $classroom->id,
            'user_id' => $learner->id, 'subject_id' => $subject->id, 'is_classroom_scoped' => true, 'score' => 16, 'entered_at' => now(),
        ]);
        $period->update(['is_published' => true]);

        $this->withSession([ResolveCurrentTenant::SESSION_KEY => $otherBranch->id])->actingAs($teacher);
        $this->get(route('class.scores.show', ['classroom' => $classroom, 'subjectId' => $subject->id]))->assertNotFound();
        $this->post(route('class.scores.store', ['classroom' => $classroom, 'subjectId' => $subject->id]), [
            'period_id' => $period->id, 'rows' => [['user_id' => $learner->id, 'score' => 15]],
        ])->assertNotFound();

        $this->actingAs($learner)->get(route('class.report-cards.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('cards', []));
        $this->get(route('class.report-cards.pdf', ['periodId' => $period->id, 'classroomId' => $classroom->id]))->assertNotFound();
    }

    public function test_the_upgrade_preserves_existing_academic_periods_and_scores(): void
    {
        $migration = require base_path('Modules/Class/database/migrations/2026_11_30_121256_move_score_tables_to_class.php');
        $migration->down();
        $primary = Tenant::factory()->create();
        $primary->makePrimary();
        $term = Term::factory()->for($primary)->create();
        $subject = Subject::factory()->for($primary)->create();
        $learner = User::factory()->create();
        $periodId = DB::table('school_score_periods')->insertGetId([
            'tenant_id' => $primary->id, 'term_id' => $term->id, 'title' => 'آبان',
            'starts_on' => today(), 'ends_on' => today(), 'is_published' => true,
        ]);
        $scoreId = DB::table('school_scores')->insertGetId([
            'tenant_id' => $primary->id, 'period_id' => $periodId, 'user_id' => $learner->id, 'subject_id' => $subject->id,
            'score' => 17.25, 'note' => 'ثبت قبلی', 'entered_at' => now(),
        ]);

        $migration->up();

        $score = Score::withoutTenantScope()->findOrFail($scoreId);
        $this->assertFalse($score->is_classroom_scoped);
        $this->assertSame('17.25', $score->score);
        $this->assertSame('ثبت قبلی', $score->note);
        $this->assertSame($periodId, $score->period->id);
        $this->assertTrue($score->period->is_published);
    }

    /** @return array{Tenant, Tenant, Subject, ScorePeriod} */
    private function gradingPeriod(): array
    {
        $primary = Tenant::factory()->create();
        $primary->makePrimary();
        $branch = Tenant::factory()->create();
        $term = Term::factory()->for($primary)->create();
        $subject = Subject::factory()->for($primary)->create();
        $period = ScorePeriod::query()->create([
            'tenant_id' => $primary->id, 'term_id' => $term->id, 'title' => 'دورهٔ اول',
            'starts_on' => today()->subWeek(), 'ends_on' => today()->addWeek(),
        ]);

        return [$primary, $branch, $subject, $period];
    }

    private function gradedClass(Tenant $branch, ScorePeriod $period, Subject $subject, User $teacher, User $learner, ClassRole $attendee): Classroom
    {
        $classroom = Classroom::factory()->for($branch)->create(['term_id' => $period->term_id]);
        $schedule = ClassSchedule::factory()->for($classroom)->for($subject)->create();
        $schedule->teachers()->attach($teacher);
        ClassMember::factory()->for($classroom)->for($attendee, 'classRole')->for($learner, 'user')->create();

        return $classroom;
    }
}
