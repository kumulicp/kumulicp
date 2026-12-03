<?php

namespace App\Http\Middleware;

use App\Organization;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps an organization's registration pages to the time it takes registrations: an app hands out the
 * link, and the organization is not deactivated. Otherwise someone following the link is told so, in
 * place of a page that looks like it was never there.
 *
 * A form that is sent after the registration closed goes back to the page that says so, since the
 * page showing the form is the one that was open.
 */
class EnsureRegistrationOpen
{
    public function handle(Request $request, Closure $next): Response
    {
        $organization = $request->route('organization');

        if (! $organization instanceof Organization) {
            abort(404);
        }

        if ($organization->status !== 'deactivated' && $organization->hasSelfRegistrationEnabled()) {
            return $next($request);
        }

        if (! $request->isMethod('GET')) {
            return redirect()->route('public.org.register', ['organization' => $organization->slug]);
        }

        return inertia('Auth/OrgRegisterClosed', [
            'organization' => [
                'name' => $organization->name,
                'slug' => $organization->slug,
            ],
        ])->toResponse($request)->setStatusCode(404);
    }
}
