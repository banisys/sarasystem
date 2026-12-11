<?php

namespace Modules\Class\Tests\Feature;

use App\Http\Middleware\ResolveCurrentTenant;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Livewire\Livewire;
use Modules\Class\Enums\AttendanceStatus;
use Modules\Class\Enums\ClassMode;
use Modules\Class\Enums\SessionKind;
use Modules\Class\Enums\SessionParticipantRole;
use Modules\Class\Enums\SessionStatus;
use Modules\Class\Filament\Resources\ClassSessions\ClassSessionResource;
use Modules\Class\Filament\Resources\FreeSessions\Pages\ListFreeSessions;
use Modules\Class\Models\ClassSession;
use Modules\Class\Models\FreeSession;
use Modules\Class\Services\ClassException;
use Modules\Class\Services\FreeSessions;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

/**
 * «جلسات آزاد» (ADR 0216): sessions without a class, with hosts, guests and
 * participants from its branch and guests from other branches. Today is Thursday 2026-10-29.
 */
class FreeSessionsTest extends TestCase
{
    use InteractsWithTenants, RefreshDatabase;

    private Tenant $west;

    private Tenant $east;

    private User $manager;

    private User $host;

    private User $guest;

    private User $participant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-10-29 12:00'));
        Tenant::factory()->create()->makePrimary();
        $this->west = Tenant::factory()->create();
        $this->east = Tenant::factory()->create();
        $this->west->makeCurrent();

        $this->roleWithPermissions('member', []);
        $this->roleWithPermissions('session_manager', ['ViewAny:FreeSession', 'View:FreeSession', 'Create:FreeSession', 'Update:FreeSession', 'Delete:FreeSession']);
        $this->manager = User::factory()->create();
        $this->makeStaff($this->manager, $this->west);
        $this->grantRole($this->manager, $this->west, 'session_manager');
        $this->host = $this->member('میزبان');
        $this->guest = User::factory()->create(['name' => 'مهمان']);
        $this->grantRole($this->guest, $this->east, 'member');
        $this->participant = $this->member('شرکت‌کننده');
    }

    public function test_the_admin_creates_a_free_session_with_its_people(): void
    {
        $this->actingInPanel($this->manager, $this->west);

        Livewire::test(ListFreeSessions::class)
            ->mountAction('create')
            ->assertSchemaComponentExists('guest_ids', checkComponentUsing: fn (Select $field): bool => str_contains(
                $field->getChildSchema(Select::BELOW_CONTENT_SCHEMA_KEY)->toHtmlString(),
                'مهمان‌ها را فقط از میان کاربران سایر '.config('madreseyeto.tenant_plural_label').' انتخاب کنید.',
            ))
            ->setActionData($this->form())
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $session = FreeSession::query()->sole();
        $this->assertSame(SessionKind::Free, $session->kind);
        $this->assertNull($session->classroom_id);
        $this->assertSame('جلسه‌ی هم‌اندیشی', $session->title);
        $this->assertSame('2026-11-01 10:00', $session->starts_at->format('Y-m-d H:i'));
        $this->assertSame(ClassMode::Online, $session->mode);
        $this->assertSame('https://meet.example.com/free', $session->meeting_url);
        $this->assertEquals([
            $this->host->id => 'host', $this->guest->id => 'guest', $this->participant->id => 'participant',
        ], $session->participants()->pluck('role', 'users.id')->sortKeys()->all());

        Livewire::test(ListFreeSessions::class)
            ->assertCanSeeTableRecords([$session])
            ->assertTableColumnStateSet('guests', [$this->guest->name.' — '.$this->east->name], $session)
            ->callAction(TestAction::make('edit')->table($session), data: ['title' => 'جلسه‌ی تازه', 'guest_ids' => []])
            ->assertHasNoActionErrors();
        $this->assertSame('جلسه‌ی تازه', $session->fresh()->title);
        $this->assertSame(2, $session->participants()->count());

        $this->assertFalse(ClassSessionResource::getEloquentQuery()->whereKey($session->id)->exists());
        $this->assertTrue(ClassSession::query()->whereKey($session->id)->exists());
    }

    public function test_a_free_session_needs_a_host_from_the_branch(): void
    {
        $this->actingAs($this->manager);
        $outsider = User::factory()->create();
        $this->grantRole($outsider, $this->east, 'member');

        $this->assertRefused('دست‌کم یک میزبان انتخاب کنید.', ['host_ids' => []]);
        $this->assertRefused('افراد جلسه باید از کاربران همین '.config('madreseyeto.tenant_label').' باشند.', ['participant_ids' => [$outsider->id]]);
    }

    public function test_only_users_exclusively_from_other_branches_can_be_added_as_guests(): void
    {
        $dualMember = $this->member('مهمان مشترک');
        $this->grantRole($dualMember, $this->east, 'member');
        $noBranch = User::factory()->create(['name' => 'مهمان بدون شعبه']);

        $options = app(FreeSessions::class)->userOptions($this->west, SessionParticipantRole::Guest, 'مهمان');
        $this->assertSame([$this->guest->id], array_keys($options));
        $this->assertStringEndsWith(' — '.$this->east->name, $options[$this->guest->id]);

        $message = 'مهمان‌ها را فقط از میان کاربران سایر '.config('madreseyeto.tenant_plural_label').' انتخاب کنید.';
        foreach ([$this->participant, $dualMember, $noBranch] as $user) {
            $this->assertRefused($message, ['guest_ids' => [$user->id]]);
        }
    }

    public function test_an_existing_local_guest_can_be_retained_when_editing(): void
    {
        $session = $this->freeSession();
        $localGuest = $this->member('مهمان قبلی');
        $session->participants()->attach($localGuest->id, ['role' => SessionParticipantRole::Guest->value]);

        $this->actingInPanel($this->manager, $this->west);
        Livewire::test(ListFreeSessions::class)
            ->callAction(TestAction::make('edit')->table($session), data: ['title' => 'عنوان جدید'])
            ->assertHasNoActionErrors();

        $this->assertSame('عنوان جدید', $session->fresh()->title);
        $this->assertSame(SessionParticipantRole::Guest, $session->participantRoleOf($localGuest));
    }

    public function test_the_list_needs_the_free_session_permissions(): void
    {
        $this->actingAs($this->host)->withSession([ResolveCurrentTenant::SESSION_KEY => $this->west->id]);
        $this->makeStaff($this->host, $this->west);

        $this->get(ListFreeSessions::getUrl(tenant: $this->west))->assertForbidden();

        $this->actingAs($this->manager)->get(ListFreeSessions::getUrl(tenant: $this->west))
            ->assertOk()
            ->assertSee('جلسات آزاد')
            ->assertSee('مدیریت کاربران');
    }

    public function test_its_people_see_it_in_their_calendar_and_its_page_has_only_details_gallery_and_attendance(): void
    {
        $session = $this->freeSession();

        foreach ([[$this->host, $this->west], [$this->guest, $this->east], [$this->participant, $this->west]] as [$person, $branch]) {
            $this->as($person, route('panel-branch.my-classes.index', ['panelBranch' => $branch->slug, 'date' => '2026-11-01']))
                ->assertInertia(fn (AssertableInertia $page) => $page
                    ->where('calendar.days.9.sessions.0.id', $session->id)
                    ->where('calendar.days.9.sessions.0.title', 'جلسه‌ی هم‌اندیشی')
                    ->where('calendar.days.9.sessions.0.is_free', true)
                    ->where('calendar.days.9.sessions.0.teacher', $this->host->name));
        }

        $this->as($this->host, route('my-classes.session', $session))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Class::Session')
            ->where('session.is_free', true)
            ->where('session.join_url', 'https://meet.example.com/free')
            ->where('session.free.guests', $this->guest->name)
            ->where('role.label', 'میزبان')
            ->where('gallery.can_upload', true)
            ->where('attendance', [
                ['user_id' => $this->participant->id, 'name' => $this->participant->name, 'status' => 'present', 'late_minutes' => null, 'note' => null],
                ['user_id' => $this->guest->id, 'name' => $this->guest->name, 'status' => 'present', 'late_minutes' => null, 'note' => null],
            ])
            ->where('contentForm', null)
            ->where('reminderTimeline', null));

        $this->as($this->participant, route('my-classes.session', $session))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('role.label', 'شرکت‌کننده')
            ->where('attendance', null)
            ->where('gallery.can_upload', false));

        $guestUrl = route('panel-branch.my-classes.session', ['panelBranch' => $this->east->slug, 'session' => $session]);
        $this->as($this->guest, $guestUrl)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('role.label', 'مهمان')
            ->where('session.join_url', 'https://meet.example.com/free')
            ->where('attendance', null)
            ->where('gallery.can_upload', false));

        $uninvited = User::factory()->create();
        $this->grantRole($uninvited, $this->east, 'member');
        $this->as($uninvited, $guestUrl)->assertNotFound();
        Storage::fake('local');
        $media = $session->addMedia(UploadedFile::fake()->image('board.jpg'))->toMediaCollection(ClassSession::GALLERY_COLLECTION);
        $galleryUrl = route('panel-branch.my-classes.gallery.show', ['panelBranch' => $this->east->slug, 'session' => $session, 'media' => $media]);
        $this->as($this->guest, $galleryUrl)->assertOk();
        $this->as($uninvited, $galleryUrl)->assertNotFound();
        $this->as($this->member('دیگری'), route('my-classes.session', $session))->assertNotFound();
    }

    public function test_a_host_takes_the_attendance_of_guests_and_participants(): void
    {
        $session = $this->freeSession();
        $this->travelTo(CarbonImmutable::parse('2026-11-01 10:30'));

        $this->as($this->host, route('my-classes.attendance', $session), 'post', ['rows' => [
            ['user_id' => $this->guest->id, 'status' => 'present'],
            ['user_id' => $this->participant->id, 'status' => 'absent'],
        ]])->assertSessionHasNoErrors();

        $this->assertSame(SessionStatus::Held, $session->fresh()->status);
        $this->assertSame(AttendanceStatus::Absent, $session->attendances()->where('user_id', $this->participant->id)->sole()->status);
        $this->assertNull($session->attendances()->first()->classroom_id);

        $this->as($this->participant, route('my-classes.session', $session))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('myAttendance.status', 'غایب'));
        $this->as($this->participant, route('my-classes.attendance', $session), 'post', ['rows' => [
            ['user_id' => $this->participant->id, 'status' => 'present'],
        ]])->assertSessionHasErrors();
    }

    public function test_another_branch_does_not_see_its_free_sessions(): void
    {
        $session = $this->freeSession();
        $this->east->makeCurrent();
        $eastManager = User::factory()->create();
        $this->makeStaff($eastManager, $this->east);
        $this->grantRole($eastManager, $this->east, 'session_manager');
        $this->actingInPanel($eastManager, $this->east);

        $this->assertSame(0, FreeSession::query()->count());
        Livewire::test(ListFreeSessions::class)->assertCanNotSeeTableRecords([$session]);
    }

    private function freeSession(): FreeSession
    {
        $this->actingAs($this->manager);

        return app(FreeSessions::class)->save(null, $this->west, $this->form());
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function assertRefused(string $message, array $overrides): void
    {
        try {
            app(FreeSessions::class)->save(null, $this->west, [...$this->form(), ...$overrides]);
            $this->fail('The session was saved.');
        } catch (ClassException $exception) {
            $this->assertSame($message, $exception->getMessage());
        }
    }

    /** @return array<string, mixed> */
    private function form(): array
    {
        return [
            'title' => 'جلسه‌ی هم‌اندیشی',
            'date' => '2026-11-01',
            'start_time' => '10:00',
            'end_time' => '11:30',
            'mode' => ClassMode::Online->value,
            'meeting_url' => 'https://meet.example.com/free',
            'host_ids' => [$this->host->id],
            'guest_ids' => [$this->guest->id],
            'participant_ids' => [$this->participant->id],
        ];
    }

    private function member(string $name): User
    {
        $user = User::factory()->create(['name' => $name]);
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
