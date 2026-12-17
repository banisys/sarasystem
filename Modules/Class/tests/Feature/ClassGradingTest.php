<?php

namespace Modules\Class\Tests\Feature;

use App\Http\Middleware\ResolveCurrentTenant;
use App\Models\Guardianship;
use App\Models\Tenant;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Livewire\Livewire;
use Modules\Class\Enums\AttendanceStatus;
use Modules\Class\Filament\Resources\Classrooms\ClassroomResource;
use Modules\Class\Filament\Resources\Classrooms\Pages\ClassMemberReportCards;
use Modules\Class\Filament\Resources\Classrooms\Pages\ClassMembers;
use Modules\Class\Filament\Resources\Classrooms\Pages\ClassMemberScores;
use Modules\Class\Filament\Resources\Classrooms\Pages\ClassScoreBook;
use Modules\Class\Filament\Resources\Classrooms\Pages\ListClassrooms;
use Modules\Class\Filament\Resources\Classrooms\RelationManagers\MembersRelationManager;
use Modules\Class\Filament\Resources\ScorePeriods\Pages\ListScorePeriods;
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
use Modules\Class\Services\ScoreBook;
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

    public function test_class_members_link_to_the_learner_scores_for_all_subjects_in_a_period(): void
    {
        [$primary, $branch, $subject, $period] = $this->gradingPeriod();
        $otherSubject = Subject::factory()->for($primary)->create();
        $otherPeriod = ScorePeriod::query()->create([
            'tenant_id' => $primary->id, 'term_id' => $period->term_id, 'title' => 'دورهٔ دوم',
            'starts_on' => today(), 'ends_on' => today(),
        ]);
        $foreignPeriod = ScorePeriod::query()->create([
            'tenant_id' => $primary->id, 'term_id' => Term::factory()->for($primary)->create()->id,
            'title' => 'دورهٔ ترم دیگر', 'starts_on' => today(), 'ends_on' => today(),
        ]);
        [$admin, $learner] = User::factory()->count(2)->create();
        $admin->makeSuperAdmin($primary);
        $attendee = ClassRole::factory()->for($primary)->attendee()->create();
        $classroom = $this->gradedClass($branch, $period, $subject, $admin, $learner, $attendee);
        ClassSchedule::factory()->for($classroom)->for($otherSubject, 'subject')->create();
        $this->actingInPanel($admin, $branch);
        $member = $classroom->members()->sole();
        $url = ClassroomResource::getUrl('member-scores', ['record' => $classroom, 'member' => $member], tenant: $branch);
        Score::query()->create([
            'period_id' => $period->id, 'classroom_id' => $classroom->id, 'user_id' => $learner->id,
            'subject_id' => $subject->id, 'score' => 12, 'is_classroom_scoped' => true, 'entered_at' => now(),
        ]);

        $scoreAction = TestAction::make('memberScores')->table($member);
        Livewire::test(MembersRelationManager::class, ['ownerRecord' => $classroom, 'pageClass' => ClassMembers::class])
            ->assertActionHasUrl($scoreAction, $url)
            ->assertActionShouldOpenUrlInNewTab($scoreAction);
        $this->get($url)->assertOk()->assertSee($learner->name)->assertSee('دورهٔ نمره‌دهی')
            ->assertDontSee('بازگشت به اعضای کلاس');

        $row = "data.rows.{$subject->id}.score";
        $otherRow = "data.rows.{$otherSubject->id}.score";
        $page = Livewire::test(ClassMemberScores::class, ['record' => $classroom->id, 'member' => $member->id])
            ->set('data.period_id', $period->id)
            ->assertSee($subject->title)
            ->assertSee($otherSubject->title)
            ->assertSet($row, '12.00')
            ->set($row, '18.25')
            ->set($otherRow, '21')
            ->call('save')
            ->assertHasErrors($otherRow);

        $this->assertSame('12.00', Score::query()->sole()->score);

        $page
            ->set($otherRow, 0)
            ->call('save')
            ->assertHasNoErrors()
            ->assertNotified('نمرات ذخیره شد.')
            ->set('data.period_id', $otherPeriod->id)
            ->assertSet($row, null)
            ->set('data.period_id', $period->id)
            ->assertSet($row, '18.25')
            ->assertSet($otherRow, '0.00')
            ->set('data.period_id', $foreignPeriod->id)
            ->assertSet($row, null)
            ->call('save')
            ->assertHasErrors('data.period_id');

        $this->assertSame(
            [$subject->id => '18.25', $otherSubject->id => '0.00'],
            Score::query()->where('period_id', $period->id)->where('user_id', $learner->id)->orderBy('subject_id')->pluck('score', 'subject_id')->all(),
        );
        $this->assertDatabaseCount('class_scores', 2);
    }

    public function test_member_scores_are_limited_to_class_editors_and_members_of_the_current_class(): void
    {
        [$primary, $branch, $subject, $period] = $this->gradingPeriod();
        $otherBranch = Tenant::factory()->create();
        [$editor, $viewer, $learner] = User::factory()->count(3)->create();
        $editor->makeSuperAdmin($primary);
        $this->makeStaff($viewer, $branch);
        $this->roleWithPermissions('class_score_viewer', ['ViewAny:Classroom', 'View:Classroom']);
        $this->grantRole($viewer, $branch, 'class_score_viewer');
        $attendee = ClassRole::factory()->for($primary)->attendee()->create();
        $classroom = $this->gradedClass($branch, $period, $subject, $editor, $learner, $attendee);
        $otherClassroom = $this->gradedClass($otherBranch, $period, $subject, $editor, $learner, $attendee);
        $member = ClassMember::withoutTenantScope()->where('classroom_id', $classroom->id)->sole();
        $otherMember = ClassMember::withoutTenantScope()->where('classroom_id', $otherClassroom->id)->sole();
        $url = fn (Classroom $classroom, ClassMember $member): string => ClassroomResource::getUrl('member-scores', [
            'record' => $classroom, 'member' => $member,
        ], tenant: $branch);

        $this->actingInPanel($viewer, $branch);
        Livewire::test(MembersRelationManager::class, ['ownerRecord' => $classroom, 'pageClass' => ClassMembers::class])
            ->assertActionHidden(TestAction::make('memberScores')->table($member));
        $this->get($url($classroom, $member))->assertForbidden();

        $this->actingAs($editor)->get($url($classroom, $otherMember))->assertNotFound();
        $this->get($url($otherClassroom, $otherMember))->assertNotFound();
    }

    public function test_the_score_book_page_saves_changed_rows_of_one_subject_and_period(): void
    {
        [$primary, $branch, $subject, $period] = $this->gradingPeriod();
        $otherPeriod = ScorePeriod::query()->create([
            'tenant_id' => $primary->id, 'term_id' => $period->term_id, 'title' => 'دورهٔ دوم',
            'starts_on' => today(), 'ends_on' => today()->addMonth(),
        ]);
        [$admin, $learner, $classmate] = User::factory()->count(3)->create();
        $admin->makeSuperAdmin($primary);
        $attendee = ClassRole::factory()->for($primary)->attendee()->create();
        $classroom = $this->gradedClass($branch, $period, $subject, $admin, $learner, $attendee);
        ClassMember::factory()->for($classroom)->for($attendee, 'classRole')->for($classmate, 'user')->create();
        $this->actingInPanel($admin, $branch);
        $url = ClassroomResource::getUrl('score-book', ['record' => $classroom], tenant: $branch);

        $action = TestAction::make('scoreBook')->table($classroom);
        Livewire::test(ListClassrooms::class)
            ->assertActionHasUrl($action, $url)
            ->assertActionShouldOpenUrlInNewTab($action);
        $this->get($url)->assertOk()->assertSee($subject->title)->assertSee($learner->name);

        $page = Livewire::test(ClassScoreBook::class, ['record' => $classroom->id])
            ->assertSet('periodId', $period->id)
            ->assertSet('subjectId', $subject->id)
            ->set("rows.{$learner->id}.score", '21')
            ->call('save')
            ->assertHasErrors("rows.{$learner->id}.score");
        $this->assertDatabaseCount('class_scores', 0);

        // A colleague's score saved after this page was opened is kept.
        Score::query()->create([
            'period_id' => $period->id, 'classroom_id' => $classroom->id, 'user_id' => $classmate->id,
            'subject_id' => $subject->id, 'score' => 13, 'is_classroom_scoped' => true, 'entered_at' => now(),
        ]);
        $page->set("rows.{$learner->id}.score", '۱۷٫۵')
            ->call('save')
            ->assertHasNoErrors()
            ->assertNotified('نمره‌ها ذخیره شد.')
            ->assertSet("rows.{$learner->id}.score", '17.5')
            ->assertSet("rows.{$classmate->id}.score", '13')
            ->assertSee('2 از 2')
            ->call('open', $otherPeriod->id, $subject->id)
            ->assertSet('periodId', $otherPeriod->id)
            ->assertSet("rows.{$learner->id}.score", '')
            ->call('open', $period->id, $subject->id)
            ->set("rows.{$learner->id}.score", '')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame([$classmate->id], Score::query()->pluck('user_id')->all());
    }

    public function test_the_score_book_page_limits_teachers_to_their_subjects_and_open_periods(): void
    {
        [$primary, $branch, $subject, $period] = $this->gradingPeriod();
        [$teacher, $viewer, $learner] = User::factory()->count(3)->create();
        $this->roleWithPermissions('class_viewer', ['ViewAny:Classroom', 'View:Classroom']);
        foreach ([$teacher, $viewer] as $user) {
            $this->makeStaff($user, $branch);
            $this->grantRole($user, $branch, 'class_viewer');
        }
        $attendee = ClassRole::factory()->for($primary)->attendee()->create();
        $classroom = $this->gradedClass($branch, $period, $subject, $teacher, $learner, $attendee);
        $otherSubject = Subject::factory()->for($primary)->create();
        ClassSchedule::factory()->for($classroom)->for($otherSubject, 'subject')->create();
        $foreignClass = $this->gradedClass(Tenant::factory()->create(), $period, $subject, $teacher, $learner, $attendee);
        $url = fn (Classroom $classroom): string => ClassroomResource::getUrl('score-book', ['record' => $classroom], tenant: $branch);

        $this->actingInPanel($viewer, $branch);
        Livewire::test(ListClassrooms::class)->assertActionHidden(TestAction::make('scoreBook')->table($classroom));
        $this->get($url($classroom))->assertForbidden();

        $this->actingInPanel($teacher, $branch);
        $this->get($url($foreignClass))->assertNotFound();
        $page = Livewire::withQueryParams(['subject' => $otherSubject->id])
            ->test(ClassScoreBook::class, ['record' => $classroom->id])
            ->assertSet('subjectId', $subject->id)
            ->assertDontSee($otherSubject->title)
            ->set("rows.{$learner->id}.score", '15');

        $period->update(['is_published' => true]);
        $page->call('save')->assertNotified('ثبت نمره‌ی این دوره بسته است.');
        $this->assertDatabaseCount('class_scores', 0);
    }

    public function test_class_editors_can_view_and_switch_between_a_members_published_report_cards(): void
    {
        [$primary, $branch, $subject, $period] = $this->gradingPeriod();
        $olderPeriod = ScorePeriod::query()->create([
            'tenant_id' => $primary->id, 'term_id' => $period->term_id, 'title' => 'دورهٔ قدیمی',
            'starts_on' => today()->subMonth(), 'ends_on' => today()->subWeeks(2), 'is_published' => true,
        ]);
        [$admin, $learner] = User::factory()->count(2)->create();
        $admin->makeSuperAdmin($primary);
        $attendee = ClassRole::factory()->for($primary)->attendee()->create();
        $classroom = $this->gradedClass($branch, $period, $subject, $admin, $learner, $attendee);
        $this->actingInPanel($admin, $branch);
        $member = $classroom->members()->sole();
        $url = ClassroomResource::getUrl('member-report-cards', ['record' => $classroom, 'member' => $member], tenant: $branch);

        $reportAction = TestAction::make('memberReportCards')->table($member);
        Livewire::test(MembersRelationManager::class, ['ownerRecord' => $classroom, 'pageClass' => ClassMembers::class])
            ->assertActionHasUrl($reportAction, $url)
            ->assertActionShouldOpenUrlInNewTab($reportAction);
        $this->get($url)->assertOk()->assertSee('کارنامه‌ای منتشر نشده است.');

        foreach ([[$period, 'عملکرد دورهٔ جدید'], [$olderPeriod, 'عملکرد دورهٔ قدیمی']] as [$scorePeriod, $note]) {
            Score::query()->create([
                'period_id' => $scorePeriod->id, 'classroom_id' => $classroom->id, 'user_id' => $learner->id,
                'subject_id' => $subject->id, 'score' => 17.25, 'note' => $note, 'is_classroom_scoped' => true, 'entered_at' => now(),
            ]);
        }

        $this->get($url)->assertOk()->assertSee('عملکرد دورهٔ قدیمی')->assertDontSee('عملکرد دورهٔ جدید');
        $period->update(['is_published' => true]);

        Livewire::test(ClassMemberReportCards::class, ['record' => $classroom->id, 'member' => $member->id])
            ->assertSee($learner->name)
            ->assertSee($subject->title)
            ->assertSee('عملکرد دورهٔ جدید')
            ->assertSee('17.25')
            ->assertDontSee('عملکرد دورهٔ قدیمی')
            ->set('selectedCard', $olderPeriod->id.':'.$classroom->id)
            ->assertSee('عملکرد دورهٔ قدیمی')
            ->assertDontSee('عملکرد دورهٔ جدید');
    }

    public function test_the_member_report_page_rejects_viewers_and_cross_branch_records(): void
    {
        [$primary, $branch, $subject, $period] = $this->gradingPeriod();
        $otherBranch = Tenant::factory()->create();
        [$editor, $viewer, $learner] = User::factory()->count(3)->create();
        $editor->makeSuperAdmin($primary);
        $this->makeStaff($viewer, $branch);
        $this->roleWithPermissions('class_report_viewer', ['ViewAny:Classroom', 'View:Classroom']);
        $this->grantRole($viewer, $branch, 'class_report_viewer');
        $attendee = ClassRole::factory()->for($primary)->attendee()->create();
        $classroom = $this->gradedClass($branch, $period, $subject, $editor, $learner, $attendee);
        $otherClassroom = $this->gradedClass($otherBranch, $period, $subject, $editor, $learner, $attendee);
        $member = ClassMember::withoutTenantScope()->where('classroom_id', $classroom->id)->sole();
        $otherMember = ClassMember::withoutTenantScope()->where('classroom_id', $otherClassroom->id)->sole();
        $reportUrl = fn (Classroom $classroom, ClassMember $member): string => ClassroomResource::getUrl('member-report-cards', [
            'record' => $classroom, 'member' => $member,
        ], tenant: $branch);

        $this->actingInPanel($viewer, $branch);
        Livewire::test(MembersRelationManager::class, ['ownerRecord' => $classroom, 'pageClass' => ClassMembers::class])
            ->assertActionHidden(TestAction::make('memberReportCards')->table($member));
        $this->get($reportUrl($classroom, $member))->assertForbidden();

        $this->actingAs($editor)->get($reportUrl($classroom, $otherMember))->assertNotFound();
        $this->get($reportUrl($otherClassroom, $otherMember))->assertNotFound();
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

    public function test_a_period_with_continuous_scores_combines_them_with_the_final_score(): void
    {
        [$primary, $branch, $subject, $period] = $this->gradingPeriod();
        $period->update(['has_continuous_score' => true, 'continuous_weight' => 1, 'final_weight' => 2]);
        [$teacher, $learner, $classmate] = User::factory()->count(3)->create();
        foreach ([$teacher, $learner, $classmate] as $user) {
            $this->grantRole($user, $branch, 'member');
        }
        $attendee = ClassRole::factory()->for($primary)->attendee()->create();
        $classroom = $this->gradedClass($branch, $period, $subject, $teacher, $learner, $attendee);
        ClassMember::factory()->for($classroom)->for($attendee, 'classRole')->for($classmate, 'user')->create();
        $route = ['classroom' => $classroom, 'subjectId' => $subject->id];
        $save = fn (array $rows) => $this->post(route('class.scores.store', $route), ['period_id' => $period->id, 'rows' => $rows]);

        $this->withSession([ResolveCurrentTenant::SESSION_KEY => $branch->id])->actingAs($teacher);
        $this->get(route('class.scores.show', $route))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('continuous', ['weight' => 1, 'final_weight' => 2]));
        $save([['user_id' => $learner->id, 'continuous_score' => 21, 'score' => 14]])->assertSessionHasErrors('rows.0.continuous_score');
        $save([
            ['user_id' => $learner->id, 'continuous_score' => 20, 'score' => 14],
            ['user_id' => $classmate->id, 'continuous_score' => 18, 'score' => ''],
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, app(ScoreBook::class)->enteredCounts($classroom, $period, [$learner->id, $classmate->id])[$subject->id]);

        // Both scores are needed for a result.
        $period->update(['is_published' => true]);
        $this->actingAs($learner)->get(route('class.report-cards.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('cards.0.has_continuous_score', true)
            ->where('cards.0.rows.0.continuous', '20')
            ->where('cards.0.rows.0.final', '14')
            ->where('cards.0.rows.0.result', '16')
            ->where('cards.0.average', '16'));
        $this->get(route('class.report-cards.pdf', ['periodId' => $period->id, 'classroomId' => $classroom->id]))->assertOk();
        $this->actingAs($classmate)->get(route('class.report-cards.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('cards.0.rows.0.continuous', '18')
            ->where('cards.0.rows.0.result', null)
            ->where('cards.0.average', null));

        // Without continuous scores the final score counts alone; saving keeps the stored one.
        $period->update(['is_published' => false, 'has_continuous_score' => false]);
        $this->actingAs($teacher);
        $save([['user_id' => $learner->id, 'continuous_score' => 5, 'score' => 15]])->assertSessionHasNoErrors();
        $score = Score::withoutTenantScope()->where('user_id', $learner->id)->sole();
        $this->assertSame(['20.00', '15.00'], [$score->continuous_score, $score->score]);
        $this->assertSame(15.0, $period->resultOf($score));
    }

    public function test_class_editors_enter_continuous_scores_by_subject_and_by_member(): void
    {
        [$primary, $branch, $subject, $period] = $this->gradingPeriod();
        $singleScorePeriod = ScorePeriod::query()->create([
            'tenant_id' => $primary->id, 'term_id' => $period->term_id, 'title' => 'آبان',
            'starts_on' => today(), 'ends_on' => today()->addMonth(),
        ]);
        $period->update(['has_continuous_score' => true]);
        [$admin, $learner] = User::factory()->count(2)->create();
        $admin->makeSuperAdmin($primary);
        $attendee = ClassRole::factory()->for($primary)->attendee()->create();
        $classroom = $this->gradedClass($branch, $period, $subject, $admin, $learner, $attendee);
        $this->actingInPanel($admin, $branch);

        Livewire::withQueryParams(['period' => $period->id])
            ->test(ClassScoreBook::class, ['record' => $classroom->id])
            ->assertSee('نمرهٔ مستمر')
            ->set("rows.{$learner->id}.continuous_score", '۱۸٫۵')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet("rows.{$learner->id}.continuous_score", '18.5')
            ->call('open', $singleScorePeriod->id, $subject->id)
            ->assertDontSee('نمرهٔ مستمر');

        Livewire::test(ClassMemberScores::class, ['record' => $classroom->id, 'member' => $classroom->members()->sole()->id])
            ->set('data.period_id', $singleScorePeriod->id)
            ->assertDontSee('نمرهٔ مستمر')
            ->set('data.period_id', $period->id)
            ->assertSee('نمرهٔ مستمر')
            ->assertSet("data.rows.{$subject->id}.continuous_score", '18.50')
            ->set("data.rows.{$subject->id}.continuous_score", 17)
            ->set("data.rows.{$subject->id}.score", 16)
            ->call('save')
            ->assertHasNoErrors();

        $score = Score::query()->sole();
        $this->assertSame(['17.00', '16.00'], [$score->continuous_score, $score->score]);

        $period->update(['is_published' => true]);
        Livewire::test(ClassMemberReportCards::class, ['record' => $classroom->id, 'member' => $classroom->members()->sole()->id])
            ->assertSeeInOrder(['مستمر', 'پایانی', '17', '16', '16.5']);
    }

    public function test_the_head_office_sets_the_weights_of_continuous_and_final_scores(): void
    {
        [$primary, , , $period] = $this->gradingPeriod();
        $admin = User::factory()->create();
        $admin->makeSuperAdmin($primary);
        $this->actingInPanel($admin, $primary);

        Livewire::test(ListScorePeriods::class)
            ->callAction(TestAction::make('edit')->table($period), ['has_continuous_score' => true, 'continuous_weight' => 0, 'final_weight' => 2])
            ->assertHasFormErrors(['continuous_weight'])
            ->fillForm(['continuous_weight' => 1])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $period->refresh();
        $this->assertSame([true, '1.00', '2.00'], [$period->has_continuous_score, $period->continuous_weight, $period->final_weight]);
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
