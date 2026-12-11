<?php

namespace Modules\Student\Tests\Feature;

use App\Guardians\GuardianRelationship;
use App\Models\Guardianship;
use App\Models\Tenant;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Student\Filament\Resources\Students\Pages\ListStudents;
use Modules\Student\Filament\Resources\Students\Pages\ViewStudentRelation;
use Modules\Student\Filament\Resources\Students\RelationManagers\GuardiansRelationManager;
use Modules\Student\Filament\Resources\Students\StudentResource;
use Modules\Student\Models\Student;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

/**
 * The «اولیا» page of a learner (ADR 0027).
 */
class GuardiansTabTest extends TestCase
{
    use InteractsWithTenants, RefreshDatabase;

    private Tenant $west;

    private Student $learner;

    private User $clerk;

    protected function setUp(): void
    {
        parent::setUp();

        Tenant::factory()->create()->makePrimary();
        $this->west = Tenant::factory()->create();

        $child = User::factory()->create(['name' => 'امیر محمدی']);
        $this->grantRole($child, $this->west, 'student');
        $this->learner = Student::factory()->for($this->west)->create(['user_id' => $child->id]);

        $this->roleWithPermissions('registrar', ['ViewAny:Student', 'View:Student', 'Update:Student']);
        $this->clerk = User::factory()->create();
        $this->makeStaff($this->clerk, $this->west);
        $this->grantRole($this->clerk, $this->west, 'registrar');
    }

    public function test_the_page_header_action_creates_or_finds_a_guardian_and_refreshes_the_table(): void
    {
        $existing = User::factory()->create(['national_code' => '0012345679', 'name' => 'لیلا محمدی']);

        $this->actingInPanel($this->clerk, $this->west);
        Livewire::test(GuardiansRelationManager::class, [
            'ownerRecord' => $this->learner, 'pageClass' => ViewStudentRelation::class, 'usesPageHeaderActions' => true,
        ])->assertActionDoesNotExist(TestAction::make('addGuardian')->table());

        Livewire::test(ViewStudentRelation::class, ['record' => $this->learner->getRouteKey(), 'relationship' => 'guardianships'])
            ->callAction('addGuardian', data: ['national_code' => '۰۰۱۳۵۴۲۴۱۹', 'relationship' => 'father'])
            ->assertNotified('کاربری با این کد ملی نیست؛ نام و موبایل ولی را وارد کنید.')
            ->callAction('addGuardian', data: ['national_code' => '0013542419', 'name' => 'محمد محمدی', 'mobile' => '09121234567', 'relationship' => 'father', 'receives_sms' => true])
            ->assertHasNoActionErrors()
            ->assertDispatchedTo(GuardiansRelationManager::class, 'learner-guardian-added')
            ->callAction('addGuardian', data: ['national_code' => '0012345679', 'relationship' => 'mother', 'receives_sms' => false])
            ->assertHasNoActionErrors()
            ->assertDispatchedTo(GuardiansRelationManager::class, 'learner-guardian-added');

        $father = User::query()->where('national_code', '0013542419')->sole();
        $this->assertSame('09121234567', $father->mobile);
        $links = Guardianship::query()->where('ward_id', $this->learner->user_id)->orderBy('id')->get();
        $this->assertSame([$father->id, $existing->id], $links->pluck('guardian_id')->all());
        $this->assertSame(GuardianRelationship::Mother, $links[1]->relationship);
        $this->assertFalse($links[1]->receives_sms);
        $this->assertNotSame([], $existing->roleIdsIn($this->west));
    }

    public function test_the_learner_signs_in_with_a_guardians_mobile_or_their_own(): void
    {
        $mother = User::factory()->create(['mobile' => '09127778899']);
        $link = Guardianship::query()->create(['guardian_id' => $mother->id, 'ward_id' => $this->learner->user_id, 'relationship' => 'mother']);

        $this->actingInPanel($this->clerk, $this->west);
        $action = TestAction::make('loginMobile')->table($this->learner);
        $this->get(StudentResource::getUrl('index', tenant: $this->west))
            ->assertOk()
            ->assertSee('موبایل ورود '.config('madreseyeto.learner_label'));
        $this->get(StudentResource::getUrl('viewRelation', [
            'record' => $this->learner, 'relationship' => 'guardianships',
        ], tenant: $this->west))
            ->assertOk()
            ->assertDontSee('موبایل ورود '.config('madreseyeto.learner_label'));

        $learners = Livewire::test(ListStudents::class)
            ->callAction($action, data: ['source' => (string) $link->id])
            ->assertHasNoActionErrors();

        $this->assertSame('09127778899', $this->learner->user->fresh()->mobile);
        $this->assertTrue($link->fresh()->provides_login_mobile);

        $learners->mountAction($action)
            ->assertActionDataSet(['source' => (string) $link->id])
            ->setActionData(['source' => 'own'])
            ->callMountedAction()
            ->assertHasActionErrors(['mobile' => 'required'])
            ->setActionData(['source' => 'own', 'mobile' => '۰۹۳۵۱۱۱۲۲۳۳'])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame('09351112233', $this->learner->user->fresh()->mobile);
        $this->assertFalse($link->fresh()->provides_login_mobile);
    }

    public function test_the_login_mobile_action_cannot_open_from_another_branch(): void
    {
        $this->actingInPanel($this->clerk, $this->west);
        $foreign = Student::factory()->for(Tenant::factory()->create())->create();
        Guardianship::query()->create([
            'guardian_id' => User::factory()->create()->id, 'ward_id' => $foreign->user_id, 'relationship' => 'father',
        ]);

        Livewire::test(ListStudents::class)
            ->assertActionHidden(TestAction::make('loginMobile')->table($this->learner))
            ->mountAction(TestAction::make('loginMobile')->table($foreign))
            ->assertActionNotMounted('loginMobile');
    }

    public function test_viewers_see_the_guardians_but_do_not_manage_them(): void
    {
        $this->roleWithPermissions('viewer', ['ViewAny:Student', 'View:Student']);
        $viewer = User::factory()->create();
        $this->makeStaff($viewer, $this->west);
        $this->grantRole($viewer, $this->west, 'viewer');
        $link = Guardianship::query()->create(['guardian_id' => User::factory()->create()->id, 'ward_id' => $this->learner->user_id, 'relationship' => 'father']);

        $this->actingInPanel($viewer, $this->west);
        Livewire::test(GuardiansRelationManager::class, ['ownerRecord' => $this->learner, 'pageClass' => ViewStudentRelation::class])
            ->assertCanSeeTableRecords([$link])
            ->assertActionHidden(TestAction::make('addGuardian')->table())
            ->assertActionHidden(TestAction::make('removeGuardian')->table($link));

        Livewire::test(ViewStudentRelation::class, ['record' => $this->learner->getRouteKey(), 'relationship' => 'guardianships'])
            ->assertActionHidden('addGuardian')
            ->mountAction('addGuardian')
            ->assertActionNotMounted('addGuardian');

        Livewire::test(ListStudents::class)
            ->assertActionHidden(TestAction::make('loginMobile')->table($this->learner))
            ->mountAction(TestAction::make('loginMobile')->table($this->learner))
            ->assertActionNotMounted('loginMobile');

        $this->get(StudentResource::getUrl('view', ['record' => $this->learner], tenant: $this->west).'/guardianships')->assertOk();
    }
}
