<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class HandleOptionsRequests
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $allowedOrigins = [
            'http://localhost:3000',
            'http://127.0.0.1:3000',
            'https://pms-uae.vercel.app',
            'https://alsarouj.com',
            'https://www.alsarouj.com',
            'https://property.alsarouj.com',
        ];

        $origin = $request->header('Origin');
        $headers = [
            'Access-Control-Allow-Methods' => 'GET, POST, PUT, DELETE, PATCH, OPTIONS',
            'Access-Control-Allow-Headers' => 'Content-Type, Accept, Authorization, X-Requested-With, X-XSRF-TOKEN, x-xsrf-token, X-CSRF-TOKEN, x-csrf-token, Origin, Cache-Control, Pragma',
            'Access-Control-Allow-Credentials' => 'true',
            'Access-Control-Max-Age' => '86400',
        ];

        // Only allow specific origins or return the origin itself if it's in our allowed list
        if (in_array($origin, $allowedOrigins) || !$origin) {
            $headers['Access-Control-Allow-Origin'] = $origin ?: 'https://alsarouj.com';
            $headers['Vary'] = 'Origin';
        }

        // Handle preflight OPTIONS requests
        if ($request->isMethod('OPTIONS')) {
            return response('', 204)->withHeaders($headers);
        }

        $response = $next($request);

        // Add CORS headers to all responses
        foreach ($headers as $key => $value) {
            $response->headers->set($key, $value);
        }
        
        return $response;
    }
}

