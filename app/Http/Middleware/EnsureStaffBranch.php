<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureStaffBranch
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_if($user->hasRole('STAFF') && $user->branch_id === null, 403, 'A branch assignment is required.');

        return $next($request);
    }
}
