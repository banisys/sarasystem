<?php

namespace App\UserPanel;

use App\Models\Tenant;
use App\Models\User;
use Closure;
use Illuminate\Routing\Route as RegisteredRoute;
use Illuminate\Support\Facades\Route;

/**
 * The user panel (Inertia, AppLayout.vue). Modules add links to its side
 * menu here, and may offer the page it opens on, since the core does not
 * know them (ADR 0005, ADR 0069).
 */
class UserPanel
{
    public const string BRANCH_PARAMETER = 'panelBranch';

    public const string BRANCH_ROUTE_PREFIX = 'panel-branch.';

    /**
     * Register the branch URL and keep the original route name and URL
     * available for bookmarks and links generated without a selected branch.
     *
     * @param  list<string>  $middleware
     */
    public static function routes(string $section, Closure $routes, string $name = '', array $middleware = ['tenant']): void
    {
        Route::group([
            'prefix' => 'profile/{'.self::BRANCH_PARAMETER.'}/'.$section,
            'as' => self::BRANCH_ROUTE_PREFIX.$name,
            'middleware' => ['auth', 'auth.session', ...$middleware],
        ], $routes);

        Route::group([
            'prefix' => 'profile/'.$section,
            'as' => $name,
            'middleware' => ['auth', 'auth.session', ...$middleware],
            'uses_panel_branch' => true,
        ], $routes);
    }

    public static function formatRoutePath(string $path, ?RegisteredRoute $route, ?Tenant $branch): string
    {
        if ($branch === null || ! $route?->getAction('uses_panel_branch')) {
            return $path;
        }

        return '/profile/'.$branch->slug.substr($path, strlen('/profile'));
    }

    /** @param array<string, mixed> $parameters */
    public static function branchUrl(string $name, Tenant $branch, array $parameters = []): string
    {
        return route(self::BRANCH_ROUTE_PREFIX.$name, [self::BRANCH_PARAMETER => $branch->slug] + $parameters);
    }

    /**
     * @var array<string, array{callback: Closure, requiresTenant: bool}>
     */
    protected static array $navigationProviders = [];

    /**
     * @var array<string, Closure(User, Tenant): ?string>
     */
    protected static array $homeProviders = [];

    /** @var array<string, Closure(User, Tenant): ?string> */
    protected static array $navigationSubtitleProviders = [];

    /** @param Closure(User, Tenant): ?string $callback */
    public static function navigationSubtitleUsing(string $name, Closure $callback): void
    {
        static::$navigationSubtitleProviders[$name] = $callback;
    }

    public static function navigationSubtitle(?User $user, ?Tenant $tenant): ?string
    {
        if ($user === null || $tenant === null) {
            return null;
        }

        foreach (static::$navigationSubtitleProviders as $callback) {
            if (($subtitle = $callback($user, $tenant)) !== null) {
                return $subtitle;
            }
        }

        return null;
    }

    /**
     * Let a module supply side-menu links for the user in the current tenant,
     * e.g. «آزمون‌ها». The links of all providers are shown in order.
     * Registering a name again replaces it (the app boots once per test).
     * `icon` names one of the menu's icons (AppLayout.vue), e.g. `calendar`.
     *
     * Providers registered without a tenant requirement also receive visits without a selected branch.
     *
     * @param  Closure  $callback  Receives the user and the selected tenant, if available.
     */
    public static function navigationUsing(string $name, Closure $callback, bool $requiresTenant = true): void
    {
        static::$navigationProviders[$name] = compact('callback', 'requiresTenant');
    }

    /**
     * @return list<array{title: string, url: string, icon?: string}>
     */
    public static function navigation(?User $user, ?Tenant $tenant): array
    {
        if ($user === null) {
            return [];
        }

        return collect(static::$navigationProviders)
            ->reject(fn (array $provider): bool => $tenant === null && $provider['requiresTenant'])
            ->flatMap(fn (array $provider): array => $provider['callback']($user, $tenant))
            ->values()->all();
    }

    /**
     * Let a module offer the page the panel opens on for the user, e.g. a
     * teacher's calendar of classes. The first provider (in registration
     * order) that gives a URL wins; with none, the panel opens on the
     * dashboard.
     *
     * @param  Closure(User, Tenant): ?string  $callback
     */
    public static function homeUsing(string $name, Closure $callback): void
    {
        static::$homeProviders[$name] = $callback;
    }

    public static function home(?User $user, ?Tenant $tenant): ?string
    {
        if ($user === null || $tenant === null) {
            return null;
        }

        foreach (static::$homeProviders as $callback) {
            if (($url = $callback($user, $tenant)) !== null) {
                return $url;
            }
        }

        return null;
    }
}
