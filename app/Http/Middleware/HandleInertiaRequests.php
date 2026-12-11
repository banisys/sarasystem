<?php

namespace App\Http\Middleware;

use App\Auth\Impersonation;
use App\Models\Tenant;
use App\PublicSite\PublicSite;
use App\UserPanel\UserPanel;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    public const string PANEL_TENANT = 'panelTenant';

    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $isUserPanel = $request->is('profile', 'profile/*');
        $status = $isUserPanel ? $request->session()->get('status') : null;

        if ($isUserPanel && is_string($status) && $status !== '') {
            Inertia::flash('status', $status);
        }

        return [
            ...parent::share($request),
            'appName' => config('app.name'),
            'auth' => [
                'user' => fn () => $request->user()?->only('id', 'name', 'email', 'mobile'),
                // The super admin behind an impersonation (ADR 0008), if any.
                'impersonator' => fn () => Impersonation::impersonator()?->only('id', 'name'),
                'canAccessAdmin' => fn (): bool => (bool) $request->user()?->canAccessPanel(Filament::getPanel('admin')),
            ],
            'tenant' => [
                'current' => fn () => $this->panelTenant($request)?->only('id', 'name', 'slug'),
                'available' => fn () => $this->availableTenants($request),
                'label' => config('madreseyeto.tenant_label'),
            ],
            // Module links for the user-panel side menu (UserPanel::navigationUsing()),
            // and the page the panel opens on when a module offers one (ADR 0069).
            'navigation' => fn (): array => $this->withinPanelTenant($request, fn (?Tenant $tenant): array => UserPanel::navigation($request->user(), $tenant)),
            'panelHome' => fn (): ?string => $this->withinPanelTenant($request, fn (?Tenant $tenant): ?string => UserPanel::home($request->user(), $tenant)),
            ...($isUserPanel ? [
                'site' => fn (): array => PublicSite::layoutProps($this->panelTenant($request) ?? Tenant::primary())['site'],
                'navigationSubtitle' => fn (): ?string => $this->withinPanelTenant($request, fn (?Tenant $tenant): ?string => UserPanel::navigationSubtitle($request->user(), $tenant)),
            ] : []),
            ...($isUserPanel ? [] : [
                'flash' => ['status' => fn () => $request->session()->get('status')],
            ]),
        ];
    }

    private function panelTenant(Request $request): ?Tenant
    {
        return $request->attributes->get(self::PANEL_TENANT, Tenant::current());
    }

    private function withinPanelTenant(Request $request, Closure $callback): mixed
    {
        $tenant = $this->panelTenant($request);
        if ($tenant === null || $tenant->isCurrent()) {
            return $callback($tenant);
        }

        $user = $request->user();
        $user?->unsetRelation('roles')->unsetRelation('permissions');

        try {
            return $tenant->execute(fn () => $callback($tenant));
        } finally {
            $user?->unsetRelation('roles')->unsetRelation('permissions');
        }
    }

    /**
     * Tenants the user may pick on the web side: those they hold a role in,
     * or every active tenant for a super admin.
     *
     * @return list<array{id: int, name: string, slug: string}>
     */
    private function availableTenants(Request $request): array
    {
        $user = $request->user();

        if ($user === null) {
            return [];
        }

        $query = $user->isSuperAdmin() ? Tenant::query() : $user->tenants();

        return $query->active()->orderBy('name')->get(['tenants.id', 'tenants.name', 'tenants.slug'])
            ->map->only('id', 'name', 'slug')
            ->all();
    }
}
