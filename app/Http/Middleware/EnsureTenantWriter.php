<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Server-side enforcement of the reader role.
 *
 * The Edit/Browse toggle only hides controls in the UI; it is not an
 * authorization boundary. Tenant users who are neither admin nor editor
 * must not mutate business data, even by calling write endpoints directly.
 * Navigation-state POSTs (period/school/course selection) and managing
 * one's own profile remain allowed.
 */
class EnsureTenantWriter
{
    /**
     * Route names a read-only tenant user may still POST to: they only
     * change session navigation state or the user's own profile.
     *
     * @var list<string>
     */
    private const READ_ONLY_ALLOWED_ROUTES = [
        'date.select',
        'school.semester',
        'school.year',
        'planning.period',
        'planning.selectSchool',
        'planning.selectCourse',
        'invoice.selectSchool',
        'profile.update',
        'profile.destroy',
        'profile.switch',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || $request->isMethodSafe()) {
            return $next($request);
        }

        if ($user->isAdmin() || $user->isEditor()) {
            return $next($request);
        }

        if (in_array($request->route()?->getName(), self::READ_ONLY_ALLOWED_ROUTES, true)) {
            return $next($request);
        }

        abort(403);
    }
}
