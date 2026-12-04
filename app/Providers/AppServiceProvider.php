<?php

namespace App\Providers;

use App\Authorization\DefaultRoles;
use App\Documents\ApplicantDocuments;
use App\Documents\NoApplicantDocuments;
use App\Guardians\Guardians;
use App\Http\Middleware\ResolveCurrentTenant;
use App\Models\PageHelp;
use App\Models\User;
use App\PublicSite\HiddenRecords;
use App\Sms\LogSmsSender;
use App\Sms\SmsSender;
use App\UserPanel\UserPanel;
use BezhanSalleh\FilamentShield\Facades\FilamentShield;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\FileViewFinder;
use InvalidArgumentException;
use Nwidart\Modules\Facades\Module;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(SmsSender::class, fn (): SmsSender => match (config('sms.driver')) {
            'log' => new LogSmsSender,
            default => throw new InvalidArgumentException('Unknown SMS driver ['.config('sms.driver').'].'),
        });

        // The Document module binds its own (ADR 0019); bindIf, whichever registers first.
        $this->app->bindIf(ApplicantDocuments::class, NoApplicantDocuments::class);

        // Modules add their permissions to the default roles (ADR 0039).
        $this->app->singleton(DefaultRoles::class);

        // Rows the public site leaves out, e.g. tutorial data (ADR 0040).
        $this->app->singleton(HiddenRecords::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        URL::formatPathUsing(fn (string $path, ?Route $route): string => UserPanel::formatRoutePath(
            $path, $route, request()->attributes->get(ResolveCurrentTenant::PANEL_BRANCH),
        ));

        // Register Shield-generated policies for resources whose models live
        // outside App\Models (e.g. Spatie's Role), which Laravel can't discover.
        FilamentShield::enforcePolicies();

        // Module Inertia pages are named "Module::Page"; let Inertia's page
        // finder (used by tests) resolve them inside the module.
        $this->app->afterResolving('inertia.view-finder', function (FileViewFinder $finder): void {
            foreach (Module::allEnabled() as $module) {
                $finder->addNamespace($module->getStudlyName(), $module->getExtraPath('resources/js/Pages'));
            }
        });

        app(DefaultRoles::class)->grant([
            DefaultRoles::ORG_ADMIN => [...DefaultRoles::manage('Workflow'), PageHelp::EDIT_PERMISSION],
            DefaultRoles::TENANT_MANAGER => [...DefaultRoles::manage('User'), ...DefaultRoles::view('WorkflowCase')],
            DefaultRoles::EDUCATION_OFFICER => DefaultRoles::view('User'),
            DefaultRoles::REGISTRAR => DefaultRoles::view('User'),
            DefaultRoles::FINANCE_OFFICER => DefaultRoles::view('User'),
        ]);

        // Wards who sign in with a guardian's mobile follow it (ADR 0028).
        User::updated(function (User $user): void {
            if ($user->wasChanged('mobile')) {
                app(Guardians::class)->mobileChanged($user);
            }
        });

        // Installation-wide super admin: holds the super_admin role in any
        // tenant (ADR 0007).
        Gate::before(fn (User $user): ?bool => $user->isSuperAdmin() ? true : null);
    }
}
