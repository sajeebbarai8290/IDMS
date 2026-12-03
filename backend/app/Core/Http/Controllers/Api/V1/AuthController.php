<?php

namespace App\Core\Http\Controllers\Api\V1;

use App\Core\Models\User;
use App\Core\Services\AdministrativeScopeService;
use App\Core\Services\AuditService;
use App\Core\Services\UserSynchronizationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Class AuthController
 *
 * Provides authenticated profile retrieval, OIDC synchronization,
 * and organizational jurisdiction scope verification.
 *
 * @package App\Core\Http\Controllers\Api\V1
 */
class AuthController extends Controller
{
    public function __construct(
        protected UserSynchronizationService $syncService,
        protected AdministrativeScopeService $scopeService,
        protected AuditService $auditService
    ) {}

    /**
     * Retrieve authenticated officer's profile, roles, and administrative scope.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function user(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'success' => true,
            'user' => [
                'id' => $user->id,
                'keycloak_sub' => $user->keycloak_sub,
                'email' => $user->email,
                'name' => $user->full_name_en,
                'name_bn' => $user->full_name_bn,
                'role' => $user->role_code,
                'roles' => $user->getEffectiveRoleCodes(),
                'permissions' => $user->getEffectivePermissions(),
                'designation' => $user->designation,
                'is_active' => $user->is_active,
                'account_status' => $user->account_status ?? 'ACTIVE',
                'mfa_enforced' => (bool) $user->mfa_enforced,
                'mfa_verified' => (bool) $user->mfa_verified,
                'administrative_scope' => $user->getAdministrativeScope(),
                'accessible_paths' => $user->getAccessibleAncestryPaths(),
                'last_login_at' => $user->last_login_at?->toIso8601String(),
            ],
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * Explicitly synchronize user profile from JWT token claims.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function sync(Request $request): JsonResponse
    {
        $claims = $request->attributes->get('jwt_claims', []);
        $user = $this->syncService->syncFromClaims($claims);

        $this->auditService->record(
            'USER_LOGIN',
            User::class,
            $user->id,
            null,
            [
                'role_code' => $user->role_code,
                'mfa_verified' => (bool) $user->mfa_verified,
                'auth_method' => 'KEYCLOAK_OIDC',
            ],
            $user,
            $user->administrative_unit_id,
            [
                'module_code' => 'auth',
                'event_type' => AuditService::EVENT_AUTH,
                'severity' => AuditService::SEVERITY_MEDIUM,
                'summary' => "User '{$user->email}' authenticated and synchronized session via Keycloak OIDC.",
            ]
        );

        return response()->json([
            'success' => true,
            'message' => 'User profile and administrative jurisdiction synchronized successfully.',
            'user' => [
                'id' => $user->id,
                'keycloak_sub' => $user->keycloak_sub,
                'email' => $user->email,
                'name' => $user->full_name_en,
                'role' => $user->role_code,
                'administrative_scope' => $user->getAdministrativeScope(),
            ],
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * Record user logout event before OIDC end-session redirect.
     */
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        $this->auditService->record(
            'USER_LOGOUT',
            User::class,
            $user?->id,
            null,
            [
                'role_code' => $user?->role_code,
                'auth_method' => 'KEYCLOAK_OIDC',
            ],
            $user,
            $user?->administrative_unit_id,
            [
                'module_code' => 'auth',
                'event_type' => AuditService::EVENT_AUTH,
                'severity' => AuditService::SEVERITY_INFO,
                'summary' => "User '{$user?->email}' initiated session logout.",
            ]
        );

        return response()->json([
            'success' => true,
            'message' => 'Logout event recorded.',
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * Test organizational scope access for a target administrative node.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function checkScope(Request $request): JsonResponse
    {
        $request->validate([
            'target_path' => 'required|string',
        ]);

        $user = $request->user();
        $targetPath = $request->query('target_path', $request->input('target_path'));
        $hasAccess = $this->scopeService->canAccessScope($user, $targetPath);

        return response()->json([
            'success' => $hasAccess,
            'target_path' => $targetPath,
            'officer_path' => $user->getAdministrativeScope()['ancestry_path'] ?? '/',
            'has_access' => $hasAccess,
            'reason' => $hasAccess ? 'Target within officer subtree or national jurisdiction.' : 'Target is outside officer jurisdiction (Lateral or Upward Boundary Enforced).',
            'timestamp' => now()->toIso8601String(),
        ], $hasAccess ? 200 : 403);
    }
}
