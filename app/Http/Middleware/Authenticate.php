<?php

namespace App\Http\Middleware;

use Illuminate\Auth\Middleware\Authenticate as Middleware;
use Illuminate\Http\Request;

class Authenticate extends Middleware
{
    /**
     * Get the path the user should be redirected to when they are not authenticated.
     */
    protected function redirectTo(Request $request): ?string
    {
        // Always return null for API routes to avoid redirect issues
        if ($request->expectsJson() || str_starts_with($request->path(), 'api/')) {
            return null;
        }
        
        // For web routes, redirect to login (if login route exists)
        try {
            return route('login');
        } catch (\Exception $e) {
            return '/login';
        }
    }
}
