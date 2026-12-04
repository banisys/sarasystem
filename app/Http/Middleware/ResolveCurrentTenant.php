<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Models\User;
use App\UserPanel\UserPanel;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The branch in a user-panel URL takes precedence over the session.
 * Unqualified URLs use the stored branch or the user's only active branch.
 *
 * spatie-multitenancy's own tenant finder runs before the session exists, so
 * tenant resolution happens here instead.
 */
class ResolveCurrentTenant
{
    public const SESSION_KEY = 'tenant_id';

    public const string PANEL_BRANCH = 'resolvedPanelBranch';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User) {
            $tenant = $this->resolve($request, $user);
            $request->attributes->set(self::PANEL_BRANCH, $tenant);

            if ($tenant !== null && ! $tenant->isCurrent()) {
                $tenant->makeCurrent();
                $user->unsetRelation('roles')->unsetRelation('permissions');
            }
        }

        return $next($request);
    }

    private function resolve(Request $request, User $user): ?Tenant
    {
        $slug = $request->route(UserPanel::BRANCH_PARAMETER);

        if (is_string($slug)) {
            $tenant = Tenant::query()->active()->where('slug', $slug)->firstOrFail();
            abort_unless($user->belongsToTenant($tenant), 404);

            $request->route()->forgetParameter(UserPanel::BRANCH_PARAMETER);

            return $tenant;
        }

        $session = $request->session();
        $tenant = Tenant::find($session->get(self::SESSION_KEY));

        if ($tenant !== null && $user->belongsToTenant($tenant)) {
            return $tenant;
        }

        $session->forget(self::SESSION_KEY);

        $tenants = $user->tenants()->active()->limit(2)->get();

        if ($tenants->count() !== 1) {
            return null;
        }

        $session->put(self::SESSION_KEY, $tenants->first()->getKey());

        return $tenants->first();
    }
}
