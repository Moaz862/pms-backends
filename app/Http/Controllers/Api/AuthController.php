<?php

namespace App\Http\Controllers\API;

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
     * Login user and create token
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
            // Log incoming request for debugging
            Log::info('Login attempt', [
                'email' => $request->email,
                'email_length' => strlen($request->email),
                'password_length' => strlen($request->password),
                'content_type' => $request->header('Content-Type'),
                'user_agent' => $request->header('User-Agent'),
                'ip' => $request->ip(),
            ]);

            // Trim email and make case-insensitive search
            $email = trim($request->email);
            $user = User::whereRaw('LOWER(email) = ?', [strtolower($email)])->first();

            Log::info('User lookup', [
                'searched_email' => $email,
                'user_found' => $user ? true : false,
                'user_id' => $user?->id,
                'user_email' => $user?->email,
                'is_active' => $user?->is_active,
            ]);

            if (!$user) {
                Log::warning('Login failed: User not found', ['email' => $email]);
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid credentials',
                ], 401);
            }

            // Check password - log detailed info for debugging
            // Try both the raw password and trimmed password
            $rawPassword = $request->password;
            $trimmedPassword = trim($request->password);
            
            $passwordMatch = Hash::check($rawPassword, $user->password);
            $trimmedPasswordMatch = Hash::check($trimmedPassword, $user->password);
            
            // Log password details (without exposing actual password)
            $passwordBytes = [];
            for ($i = 0; $i < strlen($rawPassword); $i++) {
                $passwordBytes[] = ord($rawPassword[$i]);
            }
            
            // Also check if password might be JSON encoded
            $jsonDecoded = null;
            $jsonPasswordMatch = false;
            if ($request->has('password')) {
                try {
                    $jsonDecoded = json_decode($request->password, true);
                    if ($jsonDecoded !== null) {
                        $jsonPasswordMatch = Hash::check($jsonDecoded, $user->password);
                    }
                } catch (\Exception $e) {
                    // Not JSON
                }
            }
            
            Log::info('Password check', [
                'user_id' => $user->id,
                'password_match' => $passwordMatch,
                'trimmed_password_match' => $trimmedPasswordMatch,
                'json_password_match' => $jsonPasswordMatch,
                'password_length' => strlen($rawPassword),
                'trimmed_password_length' => strlen($trimmedPassword),
                'password_bytes' => $passwordBytes,
                'password_hex' => bin2hex($rawPassword),
                'user_agent' => $request->header('User-Agent'),
                'content_type' => $request->header('Content-Type'),
                'raw_request_all_keys' => array_keys($request->all()),
            ]);
            
            // Use the match that works
            $passwordMatch = $passwordMatch || $trimmedPasswordMatch || $jsonPasswordMatch;

            if (!$passwordMatch) {
                Log::warning('Login failed: Invalid password', [
                    'email' => $email,
                    'user_id' => $user->id,
                ]);
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid credentials',
                ], 401);
            }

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

            // Invalidate all existing tokens for single session enforcement
            $user->tokens()->delete();

            // Update last login
            $user->updateLastLogin();

            // Create token with IP and User Agent
            $tokenResult = $user->createToken('auth_token');
            $token = $tokenResult->plainTextToken;
            
            // Update token with IP and User Agent
            $tokenResult->accessToken->forceFill([
                'ip_address' => $request->ip(),
                'user_agent' => $request->header('User-Agent'),
            ])->save();

            // Load user with role, permissions, and contact
            $user->load(['userRole.permissions', 'contact:id,name,email']);

            // Get user permissions
            $permissions = $user->userRole && $user->userRole->permissions 
                ? $user->userRole->permissions->pluck('name')->toArray()
                : [];

            Log::info('Login successful', [
                'email' => $email,
                'user_id' => $user->id,
                'role_id' => $user->role_id,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Login successful',
                'data' => [
                    'user' => $user,
                    'token' => $token,
                    'token_type' => 'Bearer',
                    'permissions' => $permissions,
                ],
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
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Logout user (Revoke token)
     */
    public function logout(Request $request): JsonResponse
    {
        try {
            $request->user()->currentAccessToken()->delete();

            return response()->json([
                'success' => true,
                'message' => 'Logout successful',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Logout failed',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get authenticated user
     */
    public function me(Request $request): JsonResponse
    {
        try {
            $user = $request->user()->load(['userRole.permissions', 'contact:id,name,email']);
            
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
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch user data',
                'error' => $e->getMessage(),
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
