<?php

namespace Modules\Class\Providers;

use App\Authorization\DefaultRoles;
use App\Campus\BuildingRooms;
use App\Campus\RoomSource;
use App\Filament\Support\PersonRecordActions;
use App\Guardians\Guardians;
use App\Models\Tenant;
use App\Models\User;
use App\Support\ClassRoster;
use App\UserPanel\UserPanel;
use Filament\Actions\Action;
use Filament\Support\Facades\FilamentView;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Modules\Class\Filament\Resources\Classrooms\Pages\ClassSessions;
use Modules\Class\Filament\Resources\ClassSessions\Pages\LearnerSessions;
use Modules\Class\Filament\Resources\ClassSessions\Pages\TeacherSessions;
use Modules\Class\Models\Term;
use Modules\Class\Services\ClassroomRooms;
use Modules\Class\Services\ClassroomRoster;
use Modules\Class\Services\DefaultClassRoles;
use Modules\Class\Services\MyClasses;
use Modules\Class\Services\PlanForecast;
use Modules\Class\Services\ReportCards;
use Modules\Class\Services\ScoreBook;
use Modules\Class\Services\SessionExamSource;
use Modules\Exam\Support\ExamContexts;
use Nwidart\Modules\Facades\Module;
use Nwidart\Modules\Support\ModuleServiceProvider;

class ClassServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Class';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'class';

    /**
     * Provider classes to register.
     *
     * @var string[]
     */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    public function register(): void
    {
        parent::register();

        // Remembers the forecasts it worked out during a request (ADR 0025).
        $this->app->scoped(PlanForecast::class);
        $this->app->bind(ClassRoster::class, ClassroomRoster::class);
    }

    public function boot(): void
    {
        parent::boot();

        FilamentView::registerRenderHook(
            PanelsRenderHook::PAGE_HEADER_ACTIONS_AFTER,
            fn (): HtmlString => new HtmlString('<div id="class-calendar-header-actions"></div>'),
            scopes: [ClassSessions::class],
        );

        if (Module::isEnabled('Exam')) {
            app(ExamContexts::class)->register(
                SessionExamSource::TYPE,
                app(SessionExamSource::class),
            );
        }

        // The screens' permissions for the default roles (ADR 0039).
        app(DefaultRoles::class)->grant([
            DefaultRoles::ORG_ADMIN => [...DefaultRoles::manage('Term'), ...DefaultRoles::manage('ScorePeriod'), ...DefaultRoles::manage('ClassRole', reorder: true), ...DefaultRoles::manage('Subject', reorder: true), ...DefaultRoles::manage('TeachingPlan'), ...DefaultRoles::manage('OnlineServer')],
            DefaultRoles::EDUCATION_OFFICER => [...DefaultRoles::manage('Classroom'), ...DefaultRoles::manage('ClassSession'), ...DefaultRoles::manage('Holiday')],
        ]);
        app(DefaultRoles::class)->installing(fn () => app(DefaultClassRoles::class)->install());

        // «جلسه‌های تدریس» on the employees list and «جلسه‌های کلاس» on the
        // learners list, and on their pages (ADR 0048).
        foreach ([PersonRecordActions::STAFF => TeacherSessions::class, PersonRecordActions::LEARNER => LearnerSessions::class] as $kind => $page) {
            PersonRecordActions::register($kind, 'sessions', fn (): array => [
                Action::make($kind === PersonRecordActions::STAFF ? 'teacherSessions' : 'learnerSessions')
                    ->label($kind === PersonRecordActions::STAFF ? 'جلسه‌های تدریس' : 'جلسه‌های کلاس')
                    ->icon(Heroicon::OutlinedCalendarDays)
                    ->color('gray')
                    ->url(fn (Model $record): ?string => $record->user ? $page::getUrl(['user' => $record->user]) : null)
                    ->visible(fn (Model $record): bool => $record->user !== null && $page::canAccess()),
            ]);
        }

        BuildingRooms::register('classes', fn (): RoomSource => app(ClassroomRooms::class));

        // The academic calendar for class members and teachers (ADR 0026),
        // and each ward's calendar for their guardians (ADR 0027).
        UserPanel::navigationUsing('classes', function (User $user, Tenant $tenant): array {
            $myClasses = app(MyClasses::class);
            $wards = app(Guardians::class)->wardsIn($user, $tenant)->filter(fn (User $ward): bool => $myClasses->hasAny($ward));

            return [
                ...($myClasses->hasAny($user) ? [['title' => 'تقویم آموزشی', 'url' => route('my-classes.index'), 'icon' => 'calendar']] : []),
                ...($myClasses->canBrowseMemberships($user) ? [['title' => 'کلاس‌های من', 'url' => route('my-classes.memberships'), 'icon' => 'users']] : []),
                ...$wards->map(fn (User $ward): array => ['title' => 'تقویم آموزشی '.$ward->name, 'url' => route('my-classes.index', ['for' => $ward->getKey()]), 'icon' => 'users'])->values()->all(),
            ];
        });

        // «دفتر نمره» for subject teachers, «کارنامه» for
        // learners with a published report card and their guardians (ADR 0032).
        UserPanel::navigationUsing('class-grading', function (User $user, Tenant $tenant): array {
            $cards = app(ReportCards::class);

            return [
                ...(app(ScoreBook::class)->assignmentsOf($user)->isNotEmpty() ? [['title' => 'دفتر نمره', 'url' => route('class.scores.index'), 'icon' => 'pencil']] : []),
                ...($cards->publishedFor($user, $tenant)->isNotEmpty() ? [['title' => 'کارنامه', 'url' => route('class.report-cards.index'), 'icon' => 'academic']] : []),
                ...app(Guardians::class)->wardsIn($user, $tenant)
                    ->filter(fn (User $ward): bool => $cards->publishedFor($ward, $tenant)->isNotEmpty())
                    ->map(fn (User $ward): array => ['title' => 'کارنامه‌ی '.$ward->name, 'url' => route('class.report-cards.index', ['for' => $ward->getKey()]), 'icon' => 'academic'])
                    ->values()->all(),
            ];
        });

        // Whoever teaches or attends classes opens the panel on their
        // calendar of sessions (ADR 0069).
        UserPanel::homeUsing('classes', fn (User $user, Tenant $tenant): ?string => app(MyClasses::class)->hasAny($user) ? route('my-classes.index') : null);

        UserPanel::navigationSubtitleUsing('academic-term', fn (): ?string => Term::currentTitle());
    }
}
