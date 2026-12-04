<?php

namespace App\Http\Controllers;

use App\Http\Middleware\ResolveCurrentTenant;
use App\Models\Tenant;
use App\UserPanel\UserPanel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SwitchTenantController extends Controller
{
    /**
     * The tenant picker; the list comes from the shared `tenant.available` prop.
     */
    public function show(): Response
    {
        return Inertia::render('Tenants/Select');
    }

    /**
     * Make the given tenant the user's current tenant on the web side.
     */
    public function store(Request $request, Tenant $tenant): RedirectResponse
    {
        abort_unless($request->user()->belongsToTenant($tenant), 403);

        $session = $request->session();
        $session->put(ResolveCurrentTenant::SESSION_KEY, $tenant->getKey());

        if ($session->get('url.intended') === url('/profile/dashboard')) {
            $session->forget('url.intended');
        }

        return redirect()->intended(UserPanel::branchUrl('dashboard', $tenant));
    }
}
