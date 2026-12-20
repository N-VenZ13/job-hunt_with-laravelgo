<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Laravel answers a path that is not valid UTF-8 with a 400; this does the
 * same for the query string and form fields. PostgreSQL refuses such text,
 * so without this check every field that reaches a query is a possible 500.
 *
 * Browsers always send valid UTF-8, so no real visitor ever sees this.
 */
class RejectMalformedInput
{
    public function handle(Request $request, Closure $next): Response
    {
        // Checks nested arrays too.
        abort_unless(mb_check_encoding($request->input(), 'UTF-8'), 400);

        return $next($request);
    }
}
