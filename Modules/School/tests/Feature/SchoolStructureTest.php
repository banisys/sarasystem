<?php

namespace Modules\School\Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Modules\Class\Enums\ClassMode;
use Modules\Class\Enums\Frequency;
use Modules\Class\Enums\ScoreScale;
use Modules\Class\Filament\Resources\Classrooms\ClassroomResource;
use Modules\Class\Filament\Resources\Classrooms\Pages\ClassSessions;
use Modules\Class\Filament\Resources\Classrooms\Pages\ListClassrooms;
use Modules\Class\Filament\Resources\Classrooms\RelationManagers\SessionsRelationManager;
use Modules\Class\Filament\Resources\TeachingPlans\Pages\ListTeachingPlans;
use Modules\Class\Filament\Resources\TeachingPlans\TeachingPlanResource;
use Modules\Class\Models\ClassRole;
use Modules\Class\Models\Classroom;
use Modules\Class\Models\ClassSchedule;
use Modules\Class\Models\Subject;
use Modules\Class\Models\TeachingPlan;
use Modules\Class\Models\Term;
use Modules\Class\Services\ClassMembers;
use Modules\School\Filament\Resources\Enrollments\EnrollmentResource;
use Modules\School\Filament\Resources\Enrollments\Pages\ListEnrollments;
use Modules\School\Filament\Resources\Grades\GradeResource;
use Modules\School\Filament\Resources\Grades\Pages\ListGrades;
use Modules\School\Filament\Resources\Grades\Pages\ViewGrade;
use Modules\School\Filament\Resources\Grades\RelationManagers\CurriculaRelationManager;
use Modules\School\Filament\Resources\Majors\MajorResource;
use Modules\School\Filament\Resources\Stages\StageResource;
use Modules\School\Models\ClassroomGrade;
use Modules\School\Models\Curriculum;
use Modules\School\Models\Enrollment;
use Modules\School\Models\Grade;
use Modules\School\Models\Major;
use Modules\School\Models\Stage;
use Modules\School\Models\TeachingPlanGrade;
use Modules\School\Services\Enrollments;
use Modules\School\Services\SchoolException;
use Modules\Student\Filament\Resources\Students\StudentResource;
use Modules\Student\Models\Student;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

/**
 * Stages, grades, majors and curricula; classes' grades; learners' records
 * per academic year and promotion (ADR 0031).
 */
class SchoolStructureTest extends TestCase
{
    use InteractsWithTenants, RefreshDatabase;

    private Tenant $primary;

    private Tenant $west;

    private User $admin;

    private Term $year;

    private Term $nextYear;

    private Grade $sixth;

    private Grade $seventh;

    private Grade $tenth;

    private Grade $twelfth;

    private Major $math;

    protected function setUp(): void
    {
        parent::setUp();

        $this->primary = Tenant::factory()->create();
        $this->primary->makePrimary();
        $this->west = Tenant::factory()->create();
        $this->admin = User::factory()->create();
        $this->admin->makeSuperAdmin($this->primary);

        $this->year = Term::factory()->for($this->primary)->create(['title' => '۱۴۰۵-۱۴۰۶', 'starts_on' => '2026-09-23', 'ends_on' => '2027-06-21']);
        $this->nextYear = Term::factory()->for($this->primary)->create(['title' => '۱۴۰۶-۱۴۰۷', 'starts_on' => '2027-09-23', 'ends_on' => '2028-06-21']);

        $this->primary->execute(function (): void {
            $primary = Stage::query()->create(['title' => 'دبستان', 'scale' => ScoreScale::Descriptive, 'sort' => 1]);
            $lower = Stage::query()->create(['title' => 'متوسطه اول', 'scale' => ScoreScale::Numeric, 'sort' => 2]);
            $upper = Stage::query()->create(['title' => 'متوسطه دوم', 'scale' => ScoreScale::Numeric, 'sort' => 3]);
            // Made out of order: the stage order decides.
            $this->tenth = Grade::query()->create(['stage_id' => $upper->id, 'title' => 'دهم', 'has_majors' => true, 'sort' => 1]);
            $this->twelfth = Grade::query()->create(['stage_id' => $upper->id, 'title' => 'دوازدهم', 'has_majors' => true, 'sort' => 3]);
            $this->sixth = Grade::query()->create(['stage_id' => $primary->id, 'title' => 'ششم', 'sort' => 6]);
            $this->seventh = Grade::query()->create(['stage_id' => $lower->id, 'title' => 'هفتم', 'sort' => 1]);
            $this->math = Major::query()->create(['title' => 'ریاضی و فیزیک']);
        });
    }

    public function test_the_structure_is_defined_in_the_primary_tenant_only(): void
    {
        $this->roleWithPermissions('hq', ['ViewAny:Stage', 'ViewAny:Grade', 'View:Grade', 'ViewAny:Major']);
        $clerk = User::factory()->create();
        foreach ([$this->primary, $this->west] as $tenant) {
            $this->makeStaff($clerk, $tenant);
            $this->grantRole($clerk, $tenant, 'hq');
        }

        $this->actingAs($clerk);
        foreach ([StageResource::class, GradeResource::class, MajorResource::class] as $resource) {
            $this->get($resource::getUrl('index', tenant: $this->primary))->assertOk();
            $this->get($resource::getUrl('index', tenant: $this->west))->assertForbidden();
        }

        $record = ['record' => $this->tenth];
        $this->get(GradeResource::getUrl('view', $record, tenant: $this->primary))->assertOk();
        $this->get(GradeResource::getUrl('view', $record, tenant: $this->west))->assertNotFound();
    }

    public function test_grades_move_up_in_stage_order(): void
    {
        $this->assertSame(['ششم', 'هفتم', 'دهم', 'دوازدهم'], Grade::definedGrades()->pluck('title')->all());
        $this->assertTrue($this->sixth->next()->is($this->seventh));
        $this->assertTrue($this->seventh->next()->is($this->tenth));
        $this->assertNull($this->twelfth->next());
    }

    public function test_the_grade_list_opens_a_page_with_only_the_curriculum(): void
    {
        $this->actingInPanel($this->admin, $this->primary);
        $url = GradeResource::getUrl('view', ['record' => $this->tenth], tenant: $this->primary);
        $action = TestAction::make('view')->table($this->tenth);

        Livewire::test(ListGrades::class)
            ->assertActionHasLabel($action, 'برنامه‌ی درسی')
            ->assertActionHasUrl($action, $url);

        Livewire::withoutLazyLoading();
        $page = Livewire::test(ViewGrade::class, ['record' => $this->tenth->getRouteKey()])
            ->assertSee(['برنامه درسی پایه دهم', 'ساعت در هفته'])
            ->assertDontSee('رشته دارد')
            ->assertActionDoesNotExist('edit')
            ->assertActionVisible('create')
            ->assertActionHasLabel('create', 'ایجاد درس');

        $this->assertSame([
            GradeResource::getUrl('index', tenant: $this->primary) => 'پایه‌ها و برنامه‌ی درسی',
            'پایه دهم',
        ], $page->instance()->getBreadcrumbs());

        Livewire::test(CurriculaRelationManager::class, ['ownerRecord' => $this->tenth, 'pageClass' => ViewGrade::class])
            ->assertDontSee('برنامه‌ی درسی')
            ->assertActionDoesNotExist(TestAction::make('create')->table());
    }

    public function test_the_grade_curriculum_heading_opens_its_help_modal(): void
    {
        $reader = User::factory()->create();
        $this->makeStaff($reader, $this->primary);
        $this->roleWithPermissions('curriculum_reader', ['ViewAny:Grade', 'View:Grade']);
        $this->grantRole($reader, $this->primary, 'curriculum_reader');
        $this->actingInPanel($reader, $this->primary);

        $page = Livewire::test(ViewGrade::class, ['record' => $this->tenth->getRouteKey()]);

        $this->assertMatchesRegularExpression(
            '/<h1 class="fi-header-heading">[^<]*.*?برنامه درسی پایه دهم.*?mountAction\(\'pageHelp\'.*?<\/h1>/s',
            $page->html(),
        );

        $page->mountAction('pageHelp')
            ->assertMountedActionModalSee(['برنامه درسی پایه دهم', 'برنامهٔ درسی پایه چیست؟', 'PDF تا ۱۰ مگابایت']);
    }

    public function test_a_grades_curriculum_has_each_subject_once_per_major(): void
    {
        $math = Subject::factory()->for($this->primary)->create(['title' => 'ریاضی']);
        $this->actingInPanel($this->admin, $this->primary);
        $add = fn (array $data) => Livewire::test(ViewGrade::class, ['record' => $this->tenth->getRouteKey()])->callAction('create', data: $data);

        $add(['subject_id' => $math->id, 'major_id' => $this->math->id, 'coefficient' => 4, 'weekly_hours' => 6])
            ->assertHasNoActionErrors()
            ->assertDispatchedTo(CurriculaRelationManager::class, 'grade-curriculum-created');
        $add(['subject_id' => $math->id, 'major_id' => $this->math->id, 'coefficient' => 3])->assertHasActionErrors(['subject_id']);
        $add(['subject_id' => $math->id, 'coefficient' => 2])->assertHasNoActionErrors();

        $this->assertSame(['4.00', '2.00'], $this->tenth->curricula()->pluck('coefficient')->all());
    }

    public function test_a_grade_editor_can_upload_and_replace_a_pdf_book(): void
    {
        Storage::fake('local');
        $subject = Subject::factory()->for($this->primary)->create();
        $editor = User::factory()->create();
        $role = $this->roleWithPermissions('grade-editor', ['ViewAny:Grade', 'View:Grade', 'Update:Grade']);
        $this->makeStaff($editor, $this->primary);
        $this->grantRole($editor, $this->primary, $role->name);
        $this->actingInPanel($editor, $this->primary);
        $pdf = "%PDF-1.4\n%%EOF\n";

        Livewire::test(ViewGrade::class, ['record' => $this->tenth->getRouteKey()])
            ->callAction('create', data: [
                'subject_id' => $subject->getKey(),
                'coefficient' => 1,
                'book' => UploadedFile::fake()->createWithContent('book.pdf', $pdf),
            ])
            ->assertHasNoActionErrors();

        $curriculum = $this->tenth->curricula()->sole();
        $original = $curriculum->getMedia(Curriculum::BOOK_COLLECTION)->sole();
        $this->assertSame('book', $original->name);
        Storage::disk('local')->assertExists($original->getPathRelativeToRoot());

        $edit = TestAction::make('edit')->table($curriculum);
        $owner = ['ownerRecord' => $this->tenth, 'pageClass' => ViewGrade::class];

        Livewire::test(CurriculaRelationManager::class, $owner)
            ->callAction($edit, data: ['book' => UploadedFile::fake()->createWithContent('invalid.txt', 'text')])
            ->assertHasActionErrors(['book']);
        Storage::disk('local')->assertExists($original->getPathRelativeToRoot());

        Livewire::test(CurriculaRelationManager::class, $owner)
            ->callAction($edit, data: ['book' => UploadedFile::fake()->createWithContent('revised.pdf', $pdf)])
            ->assertHasNoActionErrors();

        $replacement = $curriculum->refresh()->getMedia(Curriculum::BOOK_COLLECTION)->sole();
        $this->assertSame('revised', $replacement->name);
        Storage::disk('local')->assertExists($replacement->getPathRelativeToRoot());
        Storage::disk('local')->assertMissing($original->getPathRelativeToRoot());
    }

    public function test_viewing_a_grade_does_not_grant_permission_to_create_curriculum_entries(): void
    {
        $viewer = User::factory()->create();
        $role = $this->roleWithPermissions('grade-viewer', ['ViewAny:Grade', 'View:Grade']);
        $this->makeStaff($viewer, $this->primary);
        $this->grantRole($viewer, $this->primary, $role->name);
        $this->actingInPanel($viewer, $this->primary);

        Livewire::test(ViewGrade::class, ['record' => $this->tenth->getRouteKey()])
            ->assertActionHidden('create')
            ->mountAction('create')
            ->assertActionNotMounted('create');
    }

    public function test_the_school_class_toggle_reveals_grade_and_requires_a_major_only_when_the_grade_has_majors(): void
    {
        $this->actingInPanel($this->admin, $this->west);

        Livewire::test(ListClassrooms::class)
            ->mountAction('create')
            ->assertFormFieldVisible('is_school_class')
            ->assertSchemaStateSet(['is_school_class' => false])
            ->assertFormFieldHidden('school_grade_id')
            ->assertFormFieldHidden('school_major_id')
            ->fillForm(['title' => 'دهم الف', 'is_school_class' => true])
            ->assertFormFieldVisible('school_grade_id')
            ->assertFormFieldHidden('school_major_id')
            ->callMountedAction()
            ->assertHasActionErrors(['school_grade_id' => 'required'])
            ->fillForm(['school_grade_id' => $this->tenth->id])
            ->assertFormFieldVisible('school_major_id')
            ->callMountedAction()
            ->assertHasActionErrors(['school_major_id' => 'required']);

        $this->assertDatabaseMissing(Classroom::class, ['title' => 'دهم الف']);
    }

    public function test_turning_off_the_school_class_toggle_does_not_save_the_selected_grade_or_major(): void
    {
        $this->actingInPanel($this->admin, $this->west);

        Livewire::test(ListClassrooms::class)
            ->mountAction('create')
            ->fillForm([
                'title' => 'کلاس عمومی',
                'is_school_class' => true,
                'school_grade_id' => $this->tenth->id,
                'school_major_id' => $this->math->id,
            ])
            ->fillForm(['is_school_class' => false])
            ->assertFormFieldHidden('school_grade_id')
            ->assertFormFieldHidden('school_major_id')
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $classroom = Classroom::query()->where('title', 'کلاس عمومی')->sole();
        $this->assertDatabaseMissing(ClassroomGrade::class, ['classroom_id' => $classroom->id]);
    }

    public function test_a_class_with_a_grade_gives_its_learners_that_grade_for_the_year(): void
    {
        $learnerRole = ClassRole::factory()->for($this->primary)->attendee()->create();
        $this->roleWithPermissions('student', []);
        [$amir, $sara] = [$this->learner(), $this->learner()];

        $this->actingInPanel($this->admin, $this->west);
        Livewire::test(ListClassrooms::class)
            ->callAction('create', data: ['title' => 'هفتم الف', 'term_id' => $this->year->id, 'mode' => ClassMode::InPerson->value, 'is_school_class' => true, 'school_grade_id' => $this->seventh->id])
            ->assertHasNoActionErrors();

        $classroom = Classroom::query()->where('title', 'هفتم الف')->sole();
        $this->assertSame($this->seventh->id, ClassroomGrade::query()->where('classroom_id', $classroom->id)->sole()->grade_id);
        $this->assertFalse($this->primary->execute(fn (): bool => ClassroomGrade::query()->where('classroom_id', $classroom->id)->exists()));

        app(ClassMembers::class)->add($classroom, $learnerRole, [$amir->id, $sara->id]);
        $record = Enrollment::query()->where('user_id', $amir->id)->sole();
        $this->assertSame([$this->year->id, $this->seventh->id, $classroom->id], [$record->term_id, $record->grade_id, $record->classroom_id]);

        // A grade with majors needs one; changing the grade moves the records.
        $this->assertRefused(fn () => app(Enrollments::class)->setClassroomGrade($classroom, $this->tenth->id, null), 'رشته');
        app(Enrollments::class)->setClassroomGrade($classroom, $this->tenth->id, $this->math->id);
        $this->assertSame([$this->tenth->id, $this->math->id], [$record->fresh()->grade_id, $record->fresh()->major_id]);

        $this->get(ClassroomResource::getUrl('index', tenant: $this->west))->assertOk()->assertSee('دهم - ریاضی و فیزیک');
    }

    public function test_a_school_class_offers_only_its_common_and_major_curriculum_subjects(): void
    {
        $classroom = Classroom::factory()->for($this->west)->create();
        $generalClass = Classroom::factory()->for($this->west)->create();
        $common = Subject::factory()->for($this->primary)->create(['title' => 'فارسی', 'sort' => 1]);
        $math = Subject::factory()->for($this->primary)->create(['title' => 'هندسه', 'sort' => 2]);
        $biology = Subject::factory()->for($this->primary)->create(['title' => 'زیست‌شناسی', 'sort' => 3]);
        $science = $this->primary->execute(fn (): Major => Major::query()->create(['title' => 'علوم تجربی']));
        foreach ([
            [$common, $this->tenth, null],
            [$math, $this->tenth, $this->math->id],
            [$biology, $this->tenth, $science->id],
        ] as [$subject, $grade, $majorId]) {
            $grade->curricula()->create(['subject_id' => $subject->id, 'major_id' => $majorId, 'coefficient' => 1]);
        }
        app(Enrollments::class)->setClassroomGrade($classroom, $this->tenth->id, $this->math->id);
        $this->actingInPanel($this->admin, $this->west);

        $schoolForm = Livewire::test(SessionsRelationManager::class, ['ownerRecord' => $classroom, 'pageClass' => ClassSessions::class])
            ->mountAction('addSchedule')
            ->assertFormFieldExists('subject_id', fn (Select $field): bool => $field->getOptions() === [$common->id => 'فارسی', $math->id => 'هندسه']);
        Livewire::test(SessionsRelationManager::class, ['ownerRecord' => $generalClass, 'pageClass' => ClassSessions::class])
            ->mountAction('addSchedule')
            ->assertFormFieldExists('subject_id', fn (Select $field): bool => isset($field->getOptions()[$biology->id]));

        $schoolForm->fillForm([
            'subject_id' => $biology->id,
            'frequency' => Frequency::Once->value,
            'starts_on' => '2026-12-03',
            'start_time' => '10:00',
            'end_time' => '11:00',
        ])->callMountedAction()->assertHasActionErrors(['subject_id' => 'in']);

        $this->assertDatabaseMissing(ClassSchedule::class, ['classroom_id' => $classroom->id]);
        $schoolForm->fillForm(['subject_id' => $math->id])
            ->callMountedAction()
            ->assertHasNoActionErrors();
        $this->assertDatabaseHas(ClassSchedule::class, ['classroom_id' => $classroom->id, 'tenant_id' => $this->west->id, 'subject_id' => $math->id]);
        $this->get(ClassroomResource::getUrl('sessions', ['record' => $classroom], tenant: $this->primary))->assertNotFound();
    }

    public function test_official_teaching_plans_offer_only_the_selected_grade_and_major_subjects(): void
    {
        $math = Subject::factory()->for($this->primary)->create(['title' => 'هندسه', 'sort' => 1]);
        $common = Subject::factory()->for($this->primary)->create(['title' => 'فارسی', 'sort' => 2]);
        $biology = Subject::factory()->for($this->primary)->create(['title' => 'زیست‌شناسی', 'sort' => 3]);
        $science = $this->primary->execute(fn (): Major => Major::query()->create(['title' => 'علوم تجربی']));
        $this->tenth->curricula()->create(['subject_id' => $math->id, 'major_id' => $this->math->id, 'coefficient' => 1]);
        $this->tenth->curricula()->create(['subject_id' => $common->id, 'coefficient' => 1]);
        $this->tenth->curricula()->create(['subject_id' => $biology->id, 'major_id' => $science->id, 'coefficient' => 1]);
        $this->seventh->curricula()->create(['subject_id' => $common->id, 'coefficient' => 1]);
        $this->actingInPanel($this->admin, $this->primary);

        $page = Livewire::test(ListTeachingPlans::class)
            ->mountAction('create')
            ->assertFormFieldHidden('school_stage_id')
            ->assertFormFieldHidden('school_grade_id')
            ->assertFormFieldHidden('school_major_id')
            ->assertFormFieldExists('subject_id', fn (Select $field): bool => isset($field->getOptions()[$biology->id]))
            ->fillForm(['title' => 'هندسه دهم', 'uses_official_curriculum' => true])
            ->assertFormFieldVisible('school_stage_id')
            ->assertFormFieldExists('subject_id', fn (Select $field): bool => $field->getOptions() === [])
            ->fillForm(['school_stage_id' => $this->tenth->stage_id])
            ->assertFormFieldExists('school_grade_id', fn (Select $field): bool => $field->getOptions() === [$this->tenth->id => 'دهم', $this->twelfth->id => 'دوازدهم'])
            ->fillForm(['school_grade_id' => $this->tenth->id])
            ->assertFormFieldVisible('school_major_id')
            ->assertFormFieldExists('subject_id', fn (Select $field): bool => $field->getOptions() === [])
            ->callMountedAction()
            ->assertHasActionErrors(['school_major_id' => 'required'])
            ->fillForm(['school_major_id' => $this->math->id])
            ->assertFormFieldExists('subject_id', fn (Select $field): bool => $field->getOptions() === [$math->id => 'هندسه'])
            ->fillForm(['subject_id' => $biology->id, 'topics' => [['title' => 'مقدمات', 'sessions' => 1]]])
            ->callMountedAction()
            ->assertHasActionErrors(['subject_id' => 'in']);

        $this->assertDatabaseMissing(TeachingPlan::class, ['title' => 'هندسه دهم']);
        $page->fillForm(['subject_id' => $common->id])->callMountedAction()->assertHasActionErrors(['subject_id' => 'in']);
        $page->fillForm(['subject_id' => $math->id])->callMountedAction()->assertHasNoActionErrors();
        $plan = TeachingPlan::query()->where('title', 'هندسه دهم')->sole();
        $this->assertSame($math->id, $plan->subject_id);
        $this->assertDatabaseHas(TeachingPlanGrade::class, ['tenant_id' => $this->primary->id, 'teaching_plan_id' => $plan->id, 'grade_id' => $this->tenth->id, 'major_id' => $this->math->id]);

        $page->mountAction(TestAction::make('edit')->table($plan))
            ->assertSchemaStateSet([
                'uses_official_curriculum' => true,
                'school_stage_id' => $this->tenth->stage_id,
                'school_grade_id' => $this->tenth->id,
                'school_major_id' => $this->math->id,
                'subject_id' => $math->id,
            ])
            ->fillForm(['school_major_id' => $science->id])
            ->assertSchemaStateSet(['subject_id' => null])
            ->assertFormFieldExists('subject_id', fn (Select $field): bool => $field->getOptions() === [$biology->id => 'زیست‌شناسی'])
            ->fillForm(['school_stage_id' => $this->seventh->stage_id])
            ->assertSchemaStateSet(['school_grade_id' => null, 'school_major_id' => null, 'subject_id' => null])
            ->fillForm(['school_grade_id' => $this->seventh->id])
            ->assertFormFieldHidden('school_major_id')
            ->assertFormFieldExists('subject_id', fn (Select $field): bool => $field->getOptions() === [$common->id => 'فارسی'])
            ->fillForm(['subject_id' => $common->id])
            ->callMountedAction()
            ->assertHasNoActionErrors();
        $this->assertDatabaseHas(TeachingPlanGrade::class, ['teaching_plan_id' => $plan->id, 'grade_id' => $this->seventh->id, 'major_id' => null]);

        $page->mountAction(TestAction::make('edit')->table($plan))
            ->fillForm(['uses_official_curriculum' => false, 'subject_id' => $biology->id])
            ->callMountedAction()
            ->assertHasNoActionErrors();
        $this->assertSame($biology->id, $plan->fresh()->subject_id);
        $this->assertDatabaseMissing(TeachingPlanGrade::class, ['teaching_plan_id' => $plan->id]);
    }

    public function test_the_teaching_plan_form_rejects_grades_outside_the_selected_stage_and_is_primary_only(): void
    {
        $this->actingInPanel($this->admin, $this->primary);

        Livewire::test(ListTeachingPlans::class)
            ->callAction('create', data: [
                'title' => 'طرح درس ناسازگار',
                'uses_official_curriculum' => true,
                'school_stage_id' => $this->seventh->stage_id,
                'school_grade_id' => $this->tenth->id,
                'topics' => [['title' => 'مقدمات', 'sessions' => 1]],
            ])
            ->assertHasActionErrors(['school_grade_id' => 'in']);

        $this->assertDatabaseMissing(TeachingPlan::class, ['title' => 'طرح درس ناسازگار']);
        $this->get(TeachingPlanResource::getUrl('index', tenant: $this->west))->assertForbidden();
    }

    public function test_promotion_makes_next_years_records_one_grade_up(): void
    {
        $this->roleWithPermissions('student', []);
        [$sixthGrader, $tenthGrader, $twelfthGrader, $alreadyEnrolled] = [$this->learner(), $this->learner(), $this->learner(), $this->learner()];
        $this->west->execute(function () use ($sixthGrader, $tenthGrader, $twelfthGrader, $alreadyEnrolled): void {
            $enrollments = app(Enrollments::class);
            $enrollments->save(null, $sixthGrader, $this->year->id, $this->sixth->id, null, null, $this->west->id);
            $enrollments->save(null, $tenthGrader, $this->year->id, $this->tenth->id, $this->math->id, null, $this->west->id);
            $enrollments->save(null, $twelfthGrader, $this->year->id, $this->twelfth->id, $this->math->id, null, $this->west->id);
            $enrollments->save(null, $alreadyEnrolled, $this->year->id, $this->sixth->id, null, null, $this->west->id);
            $enrollments->save(null, $alreadyEnrolled, $this->nextYear->id, $this->sixth->id, null, null, $this->west->id);

            $this->assertRefused(fn () => $enrollments->save(null, $sixthGrader, $this->year->id, $this->seventh->id, null, null, $this->west->id), 'پرونده دارد');
        });

        $this->actingInPanel($this->admin, $this->west);
        Livewire::test(ListEnrollments::class)
            ->callTableBulkAction('promote', Enrollment::query()->where('term_id', $this->year->id)->get(), data: ['term_id' => $this->nextYear->id])
            ->assertNotified('ارتقا: 2 نفر؛ دانش‌آموخته: 1؛ از پیش پرونده داشتند: 1');

        $next = Enrollment::query()->where('term_id', $this->nextYear->id)->get()->keyBy('user_id');
        $this->assertSame($this->seventh->id, $next[$sixthGrader->id]->grade_id);
        $this->assertNull($next[$sixthGrader->id]->major_id);
        $this->assertSame([$this->twelfth->id, $this->math->id], [$next[$tenthGrader->id]->grade_id, $next[$tenthGrader->id]->major_id]);
        $this->assertFalse($next->has($twelfthGrader->id));
        $this->assertSame($this->sixth->id, $next[$alreadyEnrolled->id]->grade_id);
    }

    public function test_another_tenants_records_are_invisible_and_the_learner_page_lists_their_own(): void
    {
        $this->roleWithPermissions('student', []);
        $mine = $this->learner();
        $theirs = User::factory()->create();
        app(Enrollments::class)->save(null, $mine, $this->year->id, $this->seventh->id, null, null, $this->west->id);
        app(Enrollments::class)->save(null, $theirs, $this->year->id, $this->seventh->id, null, null, $this->primary->id);
        $student = Student::factory()->for($this->west)->create(['user_id' => $mine->id]);

        $this->actingInPanel($this->admin, $this->west);
        Livewire::test(ListEnrollments::class)
            ->assertCanSeeTableRecords(Enrollment::withoutTenantScope()->where('user_id', $mine->id)->get())
            ->assertCanNotSeeTableRecords(Enrollment::withoutTenantScope()->where('user_id', $theirs->id)->get());

        $this->get(EnrollmentResource::getUrl('index', tenant: $this->west))->assertOk();
        $url = StudentResource::getUrl('view', ['record' => $student], tenant: $this->west).'/school-enrollments';
        $this->get(StudentResource::getUrl('index', tenant: $this->west))
            ->assertOk()
            ->assertSee('href="'.$url.'"', false);
        $this->get($url)
            ->assertOk()
            ->assertSee('پرونده‌ی تحصیلی')
            ->assertSee('پایه')
            ->assertDontSee('relationManagerTabs');
    }

    private function learner(): User
    {
        $user = User::factory()->create();
        $this->grantRole($user, $this->west, 'student');

        return $user;
    }

    private function assertRefused(callable $operation, string $message): void
    {
        try {
            $operation();
        } catch (SchoolException $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());

            return;
        }

        $this->fail("No error «{$message}».");
    }
}
