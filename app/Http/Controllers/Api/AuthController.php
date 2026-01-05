<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use App\Models\User;

class AuthController extends Controller
{
    /**
     * Login user - supports both SPA (session) and API (token) authentication
     * 
     * SPA Mode (Web Frontend):
     * - Detects via X-Requested-With header or Referer header
     * - Uses session/cookie authentication (stateful)
     * - No token returned
     * 
     * API Mode (Mobile Apps):
     * - No special headers detected
     * - Uses Bearer token authentication (stateless)
     * - Returns token in response
     */
    public function login(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            // Determine authentication mode
            $isSpaRequest = $this->isSpaRequest($request);
            
            // Log incoming request for debugging
            Log::info('Login attempt', [
                'email' => $request->email,
                'ip' => $request->ip(),
                'auth_mode' => $isSpaRequest ? 'SPA (session)' : 'API (token)',
                'has_x_requested_with' => $request->hasHeader('X-Requested-With'),
                'has_referer' => $request->hasHeader('Referer'),
            ]);

            // Trim email and make case-insensitive search
            $email = trim($request->email);
            $user = User::whereRaw('LOWER(email) = ?', [strtolower($email)])->first();

            if (!$user) {
                Log::warning('Login failed: User not found', ['email' => $email]);
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid credentials',
                ], 401);
            }

            // Check password with multiple strategies for compatibility
            if (!$this->verifyPassword($request->password, $user->password)) {
                Log::warning('Login failed: Invalid password', [
                    'email' => $email,
                    'user_id' => $user->id,
                ]);
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid credentials',
                ], 401);
            }

            // Check if user is active
            if (!$user->is_active) {
                Log::warning('Login blocked: User inactive', [
                    'email' => $email,
                    'user_id' => $user->id,
                ]);
                return response()->json([
                    'success' => false,
                    'message' => 'Your account has been deactivated. Please contact administrator.',
                ], 403);
            }

            // Update last login timestamp
            $user->updateLastLogin();

            // Authenticate based on request type
            $token = null;
            if ($isSpaRequest) {
                // SPA Authentication - Use session/cookies
                $this->authenticateViaSpa($request, $user);
                
                Log::info('SPA Login successful', [
                    'email' => $email,
                    'user_id' => $user->id,
                    'session_id' => session()->getId(),
                ]);
            } else {
                // API Authentication - Use Bearer tokens
                $token = $this->authenticateViaToken($request, $user);
                
                Log::info('API Login successful', [
                    'email' => $email,
                    'user_id' => $user->id,
                    'token_id' => $user->currentAccessToken()?->id,
                ]);
            }

            // Load user relationships
            $user->load(['userRole.permissions', 'contact:id,name,email']);

            // Get user permissions
            $permissions = $user->userRole && $user->userRole->permissions 
                ? $user->userRole->permissions->pluck('name')->toArray()
                : [];

            // Build response data
            $responseData = [
                'user' => $user,
                'permissions' => $permissions,
            ];

            // Only include token for API requests
            if (!$isSpaRequest && $token) {
                $responseData['token'] = $token;
                $responseData['token_type'] = 'Bearer';
            }

            return response()->json([
                'success' => true,
                'message' => 'Login successful',
                'data' => $responseData,
            ]);

        } catch (\Exception $e) {
            Log::error('Login exception', [
                'email' => $request->email ?? 'unknown',
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Login failed',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred during login',
            ], 500);
        }
    }

    /**
     * Determine if this is a SPA (web frontend) request or API (mobile) request
     */
    private function isSpaRequest(Request $request): bool
    {
        // For localhost development, always use token-based auth
        // Session cookies don't work well across different ports (frontend:3000, backend:8000)
        if ($request->hasHeader('Referer')) {
            $referer = $request->header('Referer');
            if (str_contains($referer, 'localhost') || str_contains($referer, '127.0.0.1')) {
                return false; // Use token-based auth for localhost
            }
        }

        // SPA requests typically have X-Requested-With: XMLHttpRequest header
        if ($request->hasHeader('X-Requested-With') && 
            $request->header('X-Requested-With') === 'XMLHttpRequest') {
            return true;
        }

        // Check if request has Referer header from known frontend domains
        if ($request->hasHeader('Referer')) {
            $referer = $request->header('Referer');
            $allowedDomains = [
                'alsarouj.com',
                'www.alsarouj.com',
                'property.alsarouj.com',
            ];
            
            foreach ($allowedDomains as $domain) {
                if (str_contains($referer, $domain)) {
                    return true;
                }
            }
        }

        // Default to API mode for safety
        return false;
    }

    /**
     * Verify password with multiple strategies for compatibility
     */
    private function verifyPassword(string $password, string $hashedPassword): bool
    {
        // Try raw password
        if (Hash::check($password, $hashedPassword)) {
            return true;
        }

        // Try trimmed password
        $trimmedPassword = trim($password);
        if (Hash::check($trimmedPassword, $hashedPassword)) {
            return true;
        }

        // Try JSON decoded password (for compatibility with some clients)
        try {
            $jsonDecoded = json_decode($password, true);
            if ($jsonDecoded !== null && is_string($jsonDecoded)) {
                if (Hash::check($jsonDecoded, $hashedPassword)) {
                    return true;
                }
            }
        } catch (\Exception $e) {
            // Not JSON, continue
        }

        return false;
    }

    /**
     * Authenticate user via SPA (session-based)
     */
    private function authenticateViaSpa(Request $request, User $user): void
    {
        // Use Laravel's Auth facade to login the user
        // This creates a session and sets cookies
        Auth::login($user, true); // true = remember me
        
        // Regenerate session ID for security (prevents session fixation)
        $request->session()->regenerate();
    }

    /**
     * Authenticate user via API token (stateless)
     */
    private function authenticateViaToken(Request $request, User $user): string
    {
        // Invalidate all existing tokens for single session enforcement
        // Comment this line if you want to allow multiple sessions
        $user->tokens()->delete();

        // Create new token
        $tokenResult = $user->createToken('auth_token');
        $token = $tokenResult->plainTextToken;
        
        // Store IP and User Agent for security tracking
        $tokenResult->accessToken->forceFill([
            'ip_address' => $request->ip(),
            'user_agent' => $request->header('User-Agent'),
        ])->save();

        return $token;
    }

    /**
     * Logout user - handles both SPA (session) and API (token) logout
     */
    public function logout(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Not authenticated',
                ], 401);
            }

            // Check if using token-based auth
            $currentToken = $user->currentAccessToken();
            
            if ($currentToken) {
                // API mode - revoke the current token
                $currentToken->delete();
                
                Log::info('API Logout successful', [
                    'user_id' => $user->id,
                    'token_id' => $currentToken->id,
                ]);
            } else {
                // SPA mode - destroy the session
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
                
                Log::info('SPA Logout successful', [
                    'user_id' => $user->id,
                ]);
            }

            return response()->json([
                'success' => true,
                'message' => 'Logout successful',
            ]);
        } catch (\Exception $e) {
            Log::error('Logout exception', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Logout failed',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred during logout',
            ], 500);
        }
    }

    /**
     * Get authenticated user details
     */
    public function me(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthenticated.',
                    'error' => 'Authentication required. Please log in again.',
                ], 401);
            }
            
            $user->load(['userRole.permissions', 'contact:id,name,email']);
            
            $permissions = $user->userRole && $user->userRole->permissions
                ? $user->userRole->permissions->pluck('name')->toArray()
                : [];

            return response()->json([
                'success' => true,
                'data' => [
                    'user' => $user,
                    'role' => $user->userRole,
                    'permissions' => $permissions,
                    'is_super_admin' => $user->isSuperAdmin(),
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch user data', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch user data',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred while fetching user data',
            ], 500);
        }
    }

    /**
     * Change password
     */
    public function changePassword(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'current_password' => 'required|string',
            'new_password' => 'required|string|min:8|confirmed',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $user = $request->user();

            if (!Hash::check($request->current_password, $user->password)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Current password is incorrect',
                ], 401);
            }

            $user->update([
                'password' => Hash::make($request->new_password),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Password changed successfully',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to change password',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
