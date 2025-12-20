<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class LogRequests
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        // Output request details to console for debugging
        error_log(sprintf(
            "[REQUEST] %s %s - Referer: %s",
            $request->method(),
            $request->path(),
            $request->header('referer') ?? 'none'
        ));

        return $next($request);
    }
}
