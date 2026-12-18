<?php

namespace Modules\Exam\Tests\Feature;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Exam\Enums\AttemptStatus;
use Modules\Exam\Filament\Resources\ExamAttempts\ExamAttemptResource;
use Modules\Exam\Filament\Resources\ExamAttempts\Pages\GradeExamAttempt;
use Modules\Exam\Filament\Resources\ExamAttempts\Pages\ListExamAttempts;
use Modules\Exam\Filament\Resources\Exams\ExamResource;
use Modules\Exam\Filament\Resources\Exams\Pages\CreateExam;
use Modules\Exam\Filament\Resources\Exams\Pages\EditExam;
use Modules\Exam\Filament\Resources\Exams\Pages\ListExams;
use Modules\Exam\Filament\Resources\QuestionBanks\Pages\ListQuestionBanks;
use Modules\Exam\Filament\Resources\QuestionBanks\QuestionBankResource;
use Modules\Exam\Filament\Resources\Questions\Pages\CreateQuestion;
use Modules\Exam\Filament\Resources\Questions\Pages\ListQuestions;
use Modules\Exam\Filament\Resources\Questions\QuestionResource;
use Modules\Exam\Models\AttemptAnswer;
use Modules\Exam\Models\Exam;
use Modules\Exam\Models\ExamAttempt;
use Modules\Exam\Models\Question;
use Modules\Exam\Models\QuestionBank;
use Modules\Exam\Services\ExamPaperPreview;
use Modules\Exam\Services\ExamTaking;
use Spatie\Permission\Models\Permission;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class ExamAdminTest extends TestCase
{
    use InteractsWithTenants, RefreshDatabase;

    private Tenant $tenant;

    private Tenant $otherTenant;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->tenant, $this->otherTenant] = Tenant::factory()->count(2)->create();

        $permissions = collect(['Exam', 'Question', 'QuestionBank', 'ExamAttempt'])
            ->flatMap(fn (string $subject): array => ["ViewAny:{$subject}", "View:{$subject}", "Create:{$subject}", "Update:{$subject}", "Delete:{$subject}"])
            ->all();
        $this->roleWithPermissions('exam_manager', $permissions);

        $this->manager = User::factory()->create();
        $this->makeStaff($this->manager, $this->tenant);
        $this->grantRole($this->manager, $this->tenant, 'exam_manager');
    }

    public function test_lists_show_only_the_current_tenants_records(): void
    {
        $ownBank = QuestionBank::factory()->for($this->tenant)->create();
        $foreignBank = QuestionBank::factory()->for($this->otherTenant)->create();
        $ownQuestion = Question::factory()->for($this->tenant)->create();
        $foreignQuestion = Question::factory()->for($this->otherTenant)->create();
        $ownExam = Exam::factory()->for($this->tenant)->create();
        $foreignExam = Exam::factory()->for($this->otherTenant)->create();
        $ownAttempt = ExamAttempt::factory()->for($ownExam)->create();
        $foreignAttempt = ExamAttempt::factory()->for($foreignExam)->create();

        $this->actingInPanel($this->manager, $this->tenant);

        Livewire::test(ListQuestionBanks::class)->assertCanSeeTableRecords([$ownBank])->assertCanNotSeeTableRecords([$foreignBank]);
        Livewire::test(ListQuestions::class)->assertCanSeeTableRecords([$ownQuestion])->assertCanNotSeeTableRecords([$foreignQuestion]);
        Livewire::test(ListExams::class)->assertCanSeeTableRecords([$ownExam])->assertCanNotSeeTableRecords([$foreignExam]);
        Livewire::test(ListExamAttempts::class)->assertCanSeeTableRecords([$ownAttempt])->assertCanNotSeeTableRecords([$foreignAttempt]);

        $this->get(ExamAttemptResource::getUrl('edit', ['record' => $foreignAttempt], tenant: $this->tenant))->assertNotFound();

        Livewire::test(ListExams::class)
            ->mountAction(TestAction::make('previewPaper')->table($foreignExam))
            ->assertActionNotMounted('previewPaper');
    }

    public function test_a_direct_exam_grant_opens_only_the_authorized_branch_and_resource(): void
    {
        $viewer = User::factory()->create();
        $this->grantRole($viewer, $this->otherTenant, 'learner');
        // Only a head-office member gets a grant where they hold no role, within what they have there (ADR 0238).
        $headOffice = Tenant::factory()->create();
        $headOffice->makePrimary();
        $this->roleWithPermissions('exam_reviewer', ['ViewAny:Exam']);
        $this->grantRole($viewer, $headOffice, 'exam_reviewer');
        $exam = Exam::factory()->for($this->tenant)->create(['title' => 'آزمون شعبهٔ دارای مجوز']);
        $foreignExam = Exam::factory()->for($this->otherTenant)->create(['title' => 'آزمون شعبهٔ دیگر']);
        $permission = Permission::findOrCreate('ViewAny:Exam', 'web');
        $this->tenant->execute(fn () => $viewer->givePermissionTo($permission));

        $this->actingAs($viewer);
        $url = "/cpadmin/{$this->tenant->slug}/exams";
        $this->get($url)->assertOk()->assertSeeText($exam->title)->assertDontSeeText($foreignExam->title);
        $this->get("/cpadmin/{$this->tenant->slug}/question-banks")->assertForbidden();
        $this->get("/cpadmin/{$this->otherTenant->slug}/exams")->assertNotFound();
        $this->assertSame([$this->tenant->id], $viewer->getTenants(Filament::getPanel('admin'))->modelKeys());
        $this->assertFalse($viewer->belongsToTenant($this->tenant));

        $this->tenant->execute(fn () => $viewer->revokePermissionTo($permission));
        $this->get($url)->assertForbidden();
    }

    public function test_the_exam_list_previews_the_selected_exam_without_exposing_answer_keys(): void
    {
        $exam = Exam::factory()->for($this->tenant)->draft()->create(['starts_at' => null]);
        $exam->forceFill(['question_snapshot' => [[
            'type' => 'descriptive', 'body' => 'متن برگهٔ آزمون', 'score' => 4, 'model_answer' => 'پاسخ محرمانه',
        ]]])->save();
        $this->actingInPanel($this->manager, $this->tenant);

        Livewire::test(ListExams::class)
            ->mountAction(TestAction::make('previewPaper')->table($exam))
            ->assertMountedActionModalSee([$exam->title, 'متن برگهٔ آزمون', 'چاپ آزمون'])
            ->assertMountedActionModalDontSee('پاسخ محرمانه');
    }

    public function test_exam_list_access_alone_does_not_allow_opening_the_paper(): void
    {
        $exam = Exam::factory()->for($this->tenant)->create();
        $viewer = User::factory()->create();
        $this->roleWithPermissions('exam_list_viewer', ['ViewAny:Exam']);
        $this->makeStaff($viewer, $this->tenant);
        $this->grantRole($viewer, $this->tenant, 'exam_list_viewer');
        $this->actingInPanel($viewer, $this->tenant);

        $paper = TestAction::make('previewPaper')->table($exam);
        Livewire::test(ListExams::class)
            ->assertCanSeeTableRecords([$exam])
            ->assertActionHidden($paper)
            ->mountAction($paper)
            ->assertActionNotMounted('previewPaper');
    }

    public function test_a_choice_question_needs_exactly_one_correct_option_and_a_bank_of_this_tenant(): void
    {
        $bank = QuestionBank::factory()->for($this->tenant)->create();
        $foreignBank = QuestionBank::factory()->for($this->otherTenant)->create();
        $this->actingInPanel($this->manager, $this->tenant);

        $options = fn (bool $secondCorrect): array => [
            ['key' => 'x', 'text' => 'یک', 'is_correct' => true],
            ['key' => 'y', 'text' => 'دو', 'is_correct' => $secondCorrect],
        ];

        Livewire::test(CreateQuestion::class)
            ->fillForm(['banks' => [$bank->id], 'type' => 'choice', 'body' => 'سؤال؟', 'score' => 1, 'options' => $options(true)])
            ->call('create')
            ->assertHasFormErrors(['options']);

        Livewire::test(CreateQuestion::class)
            ->fillForm(['banks' => [$foreignBank->id], 'type' => 'choice', 'body' => 'سؤال؟', 'score' => 1, 'options' => $options(false)])
            ->call('create')
            ->assertHasFormErrors(['banks']);

        Livewire::test(CreateQuestion::class)
            ->fillForm(['banks' => [$bank->id], 'type' => 'choice', 'body' => 'سؤال؟', 'score' => 2, 'options' => $options(false)])
            ->call('create')
            ->assertHasNoFormErrors();

        $question = Question::query()->sole();
        $this->assertSame($this->tenant->id, $question->tenant_id);
        $this->assertSame('x', $question->correctOptionKey());
        $this->assertSame([$bank->id], $question->banks->pluck('id')->all());
    }

    public function test_a_fill_in_the_blank_question_needs_a_marker_and_accepted_answers_in_its_own_tenant(): void
    {
        $bank = QuestionBank::factory()->for($this->tenant)->create();
        $foreignBank = QuestionBank::factory()->for($this->otherTenant)->create();
        $this->actingInPanel($this->manager, $this->tenant);

        $data = ['banks' => [$bank->id], 'type' => 'fill_in_the_blank', 'body' => 'حاصل ۳ + ۲ برابر ___ است.', 'accepted_answers' => [
            ['answer' => '۵'],
            ['answer' => 'پنج'],
        ]];

        Livewire::test(CreateQuestion::class)
            ->fillForm([...$data, 'body' => '___ و ___', 'accepted_answers' => [], 'banks' => [$foreignBank->id]])
            ->call('create')
            ->assertHasFormErrors(['body', 'accepted_answers', 'banks']);

        Livewire::test(CreateQuestion::class)
            ->fillForm($data)
            ->call('create')
            ->assertHasNoFormErrors();

        $question = Question::query()->sole();
        $this->assertSame($this->tenant->id, $question->tenant_id);
        $this->assertSame(['۵', 'پنج'], $question->accepted_answers);
        $this->assertNull($question->options);
    }

    public function test_a_descriptive_question_can_store_a_multiline_model_answer(): void
    {
        $bank = QuestionBank::factory()->for($this->tenant)->create();
        $this->actingInPanel($this->manager, $this->tenant);
        $modelAnswer = "۴ را از دو طرف کم کنید.\nx = 5";

        Livewire::test(CreateQuestion::class)
            ->fillForm(['banks' => [$bank->id], 'type' => 'descriptive', 'body' => 'معادله را حل کنید.', 'model_answer' => $modelAnswer])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame($modelAnswer, Question::query()->sole()->model_answer);
    }

    public function test_an_exam_takes_participants_only_from_this_tenant(): void
    {
        $bank = QuestionBank::factory()->for($this->tenant)->create();
        $member = User::factory()->create();
        $this->grantRole($member, $this->tenant, 'student');
        $outsider = User::factory()->create();
        $this->grantRole($outsider, $this->otherTenant, 'student');
        $student = Role::findByName('student', 'web');
        $superAdmin = Role::findOrCreate(Role::SUPER_ADMIN, 'web');
        $this->actingInPanel($this->manager, $this->tenant);

        $data = fn (array $users, array $roles): array => [
            'title' => 'میان‌ترم',
            'sections' => [['question_bank_id' => $bank->id, 'question_count' => 3]],
            'duration_minutes' => 20, 'grace_minutes' => 2, 'questions_per_page' => 5,
            'total_score' => 20, 'passing_score' => 10, 'max_attempts' => 1,
            'retake_policy' => 'always', 'result_visibility' => 'score',
            'participantUsers' => $users, 'participantRoles' => $roles,
        ];

        Livewire::test(CreateExam::class)->fillForm($data([$outsider->id], []))->call('create')->assertHasFormErrors(['participantUsers']);
        Livewire::test(CreateExam::class)->fillForm($data([], [$superAdmin->id]))->call('create')->assertHasFormErrors(['participantRoles']);

        Livewire::test(CreateExam::class)->fillForm($data([$member->id], [$student->id]))->call('create')->assertHasNoFormErrors();

        $exam = Exam::query()->sole();
        $this->assertSame([$member->id], $exam->participantUsers->pluck('id')->all());
        $this->assertSame([$student->id], $exam->participantRoles->pluck('id')->all());
        $this->assertSame(3, $exam->sections()->sole()->question_count);
    }

    public function test_written_answers_are_graded_and_the_score_is_summed_again(): void
    {
        [$attempt, $choice, $written] = $this->submittedAttempt();
        $this->actingInPanel($this->manager, $this->tenant);

        $this->assertSame(AttemptStatus::PendingReview, $attempt->status);

        Livewire::test(GradeExamAttempt::class, ['record' => $attempt->getRouteKey()])
            ->set("data.answers.record-{$written->id}.score", 99)
            ->call('save')
            ->assertHasErrors();

        Livewire::test(GradeExamAttempt::class, ['record' => $attempt->getRouteKey()])
            ->set("data.answers.record-{$written->id}.score", 3)
            ->set("data.answers.record-{$choice->id}.score", 0)
            ->call('save')
            ->assertHasNoErrors();

        $written->refresh();
        $this->assertSame(3.0, $written->score);
        $this->assertSame($this->manager->id, $written->graded_by);
        // The choice answer keeps its automatic score.
        $this->assertSame(1.0, $choice->fresh()->score);

        $attempt->refresh();
        $this->assertSame(AttemptStatus::Completed, $attempt->status);
        // (1 + 3) of (1 + 4) raw → 16 of 20.
        $this->assertSame(16.0, $attempt->score);
    }

    public function test_an_admin_can_create_practice_without_scoring_fields_and_cannot_grade_its_attempts(): void
    {
        $bank = QuestionBank::factory()->for($this->tenant)->create();
        $this->actingInPanel($this->manager, $this->tenant);

        $otherExam = Exam::factory()->for(Tenant::factory())->create(['code' => 'PRACTICE-01']);

        Livewire::test(CreateExam::class)
            ->assertFormFieldVisible('total_score')
            ->set('data.is_practice', true)
            ->assertFormFieldHidden('total_score')
            ->assertFormFieldHidden('passing_score')
            ->assertFormFieldHidden('negative_marking')
            ->assertFormFieldHidden('max_attempts')
            ->assertFormFieldHidden('retake_policy')
            ->assertFormFieldHidden('result_visibility')
            ->assertFormFieldVisible('duration_minutes')
            ->set('data.is_practice', false)
            ->assertFormFieldVisible('total_score')
            ->assertFormFieldVisible('max_attempts')
            ->fillForm([
                'title' => 'تمرین نمونه',
                'is_practice' => true,
                'sections' => [['question_bank_id' => $bank->id, 'question_count' => 1]],
                'total_score' => null,
                'passing_score' => null,
            ])
            ->set('data.code', $otherExam->code)
            ->call('create')->assertHasFormErrors(['code' => 'unique'])
            ->set('data.code', null)
            ->call('create')->assertHasNoFormErrors();

        $exam = Exam::query()->sole();
        $this->assertMatchesRegularExpression('/\AEXM-[A-Z0-9]{8}\z/', $exam->code);
        $this->assertTrue($exam->is_practice);
        $practice = ExamAttempt::factory()->for($exam)->create();
        $graded = ExamAttempt::factory()->for(Exam::factory()->for($this->tenant))->create();

        Livewire::test(ListExamAttempts::class)
            ->assertCanSeeTableRecords([$graded])
            ->assertCanNotSeeTableRecords([$practice]);
        $this->get(ExamAttemptResource::getUrl('edit', ['record' => $practice]))->assertNotFound();
    }

    public function test_an_editor_can_pick_questions_and_keep_other_bank_draws(): void
    {
        $firstBank = QuestionBank::factory()->for($this->tenant)->create();
        $pickedBank = QuestionBank::factory()->for($this->tenant)->create();
        $picked = Question::factory()->for($this->tenant)->descriptive()->create([
            'body' => 'متن سؤال منتخب', 'model_answer' => 'کلید محرمانه',
        ]);
        $automatic = Question::factory()->for($this->tenant)->create(['body' => 'متن سؤال خودکار']);
        $unpicked = Question::factory()->for($this->tenant)->create(['body' => 'متن سؤال کنار گذاشته‌شده']);
        $inactive = Question::factory()->for($this->tenant)->create(['body' => 'متن سؤال غیرفعال', 'is_active' => false]);
        $firstBank->questions()->attach([$picked->id, $automatic->id]);
        $pickedBank->questions()->attach([$picked->id, $unpicked->id, $inactive->id]);
        $exam = Exam::factory()->for($this->tenant)->create(['shuffle_questions' => false]);
        $exam->sections()->create(['question_bank_id' => $firstBank->id, 'question_count' => 1, 'sort' => 1]);
        $section = $exam->sections()->create(['question_bank_id' => $pickedBank->id, 'question_count' => 2, 'sort' => 2]);
        $this->actingInPanel($this->manager, $this->tenant);

        $action = TestAction::make('selectQuestions')->schemaComponent('sections', schema: 'form')
            ->arguments(['item' => "record-{$section->id}"]);
        $editor = Livewire::test(EditExam::class, ['record' => $exam->id])
            ->assertSee('انتخاب سؤال‌ها')
            ->mountAction($action)
            ->assertMountedActionModalSee([$picked->body, $unpicked->body])
            ->assertMountedActionModalDontSee([$automatic->body, $inactive->body, $picked->model_answer]);
        $this->assertEqualsCanonicalizing([$picked->id, $unpicked->id], $editor->get('mountedActions.0.data.question_ids'));

        $editor->set('mountedActions.0.data.question_ids', [(string) $picked->id])
            ->callMountedAction()
            ->assertHasNoErrors()
            ->call('save')
            ->assertHasNoFormErrors();

        $section->refresh();
        $this->assertSame([$picked->id], $section->question_ids);
        $this->assertSame(1, $section->question_count);
        $expected = [$automatic->body, $picked->body];
        $paper = app(ExamPaperPreview::class)->forSaved($exam, null, now());
        $this->assertSame($expected, array_column($paper['questions'], 'body'));
        $attempt = app(ExamTaking::class)->start($exam, User::factory()->create());
        $this->assertSame($expected, $attempt->answers()->pluck('question_body')->all());

        Livewire::test(EditExam::class, ['record' => $exam->id])
            ->mountAction($action)
            ->assertSchemaStateSet(['question_ids' => [(string) $picked->id]], 'mountedActionSchema0')
            ->set('mountedActions.0.data.question_ids', [])
            ->callMountedAction()
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertNull($section->fresh()->question_ids);
    }

    public function test_an_editor_cannot_save_a_foreign_or_repeated_question(): void
    {
        $bank = QuestionBank::factory()->for($this->tenant)->create();
        $foreignBank = QuestionBank::factory()->for($this->otherTenant)->create();
        $question = Question::factory()->for($this->tenant)->create();
        $foreignQuestion = Question::factory()->for($this->otherTenant)->create();
        $bank->questions()->attach($question);
        $foreignBank->questions()->attach($foreignQuestion);
        $exam = Exam::factory()->for($this->tenant)->create();
        $first = $exam->sections()->create(['question_bank_id' => $bank->id, 'question_count' => 1, 'sort' => 1]);
        $second = $exam->sections()->create(['question_bank_id' => $bank->id, 'question_count' => 1, 'sort' => 2]);
        $this->actingInPanel($this->manager, $this->tenant);

        Livewire::test(EditExam::class, ['record' => $exam->id])
            ->set("data.sections.record-{$first->id}.question_ids", [$foreignQuestion->id])
            ->call('save')
            ->assertHasFormErrors(["sections.record-{$first->id}.question_count"])
            ->set("data.sections.record-{$first->id}.question_ids", [$question->id])
            ->set("data.sections.record-{$second->id}.question_ids", [$question->id])
            ->call('save')
            ->assertHasFormErrors(["sections.record-{$second->id}.question_count"]);

        $this->assertNull($first->fresh()->question_ids);
        $this->assertNull($second->fresh()->question_ids);
    }

    public function test_overdue_attempts_are_closed_when_the_results_are_listed(): void
    {
        $exam = Exam::factory()->for($this->tenant)->create(['grace_minutes' => 0]);
        $attempt = ExamAttempt::factory()->for($exam)->create(['deadline_at' => now()->subMinute()]);
        $running = ExamAttempt::factory()->for($exam)->create();
        $this->actingInPanel($this->manager, $this->tenant);

        Livewire::test(ListExamAttempts::class);

        $this->assertTrue($attempt->fresh()->timed_out);
        $this->assertSame(AttemptStatus::Completed, $attempt->fresh()->status);
        $this->assertSame(AttemptStatus::InProgress, $running->fresh()->status);
    }

    public function test_the_edit_pages_open(): void
    {
        [$attempt] = $this->submittedAttempt();
        $question = Question::query()->firstOrFail();

        $this->actingAs($this->manager);

        $this->get(QuestionResource::getUrl('edit', ['record' => $question], tenant: $this->tenant))->assertOk();
        $this->get(ExamResource::getUrl('edit', ['record' => $attempt->exam], tenant: $this->tenant))->assertOk();
        $this->get(ExamResource::getUrl('create', tenant: $this->tenant))->assertOk();
        $this->get(ExamAttemptResource::getUrl('edit', ['record' => $attempt], tenant: $this->tenant))->assertOk()->assertSee('پاسخ');
        $this->get(QuestionBankResource::getUrl('index', tenant: $this->tenant))->assertOk();
    }

    public function test_staff_without_exam_permissions_cannot_open_the_lists(): void
    {
        $teacher = User::factory()->create();
        $this->makeStaff($teacher, $this->tenant);

        $this->actingAs($teacher)->get(ExamAttemptResource::getUrl('index', tenant: $this->tenant))->assertForbidden();
    }

    /**
     * A submitted attempt with a right choice answer (1 point) and an
     * ungraded written one (4 points).
     *
     * @return array{0: ExamAttempt, 1: AttemptAnswer, 2: AttemptAnswer}
     */
    private function submittedAttempt(): array
    {
        $this->tenant->makeCurrent();
        $bank = QuestionBank::factory()->for($this->tenant)->create();
        Question::factory()->for($this->tenant)->create()->banks()->attach($bank);
        Question::factory()->for($this->tenant)->descriptive()->create(['score' => 4])->banks()->attach($bank);
        $exam = Exam::factory()->for($this->tenant)->create();
        $exam->sections()->create(['question_bank_id' => $bank->id, 'question_count' => 2]);
        $student = User::factory()->create();

        $taking = app(ExamTaking::class);
        $attempt = $taking->start($exam, $student);
        [$choice, $written] = $attempt->answers()->get()->partition(fn (AttemptAnswer $answer): bool => $answer->isChoice())
            ->map->first()->all();
        $taking->submit($attempt, [$choice->id => 'a', $written->id => 'پاسخ']);

        return [$attempt->fresh(), $choice->fresh(), $written->fresh()];
    }
}
