<?php

namespace App\Core\Http\Controllers\Api\V1;

use App\Core\Models\AdministrativeUnit;
use App\Core\Models\User;
use App\Core\Security\KeycloakJwtService;
use App\Core\Services\AdministrativeScopeService;
use App\Core\Services\AuditService;
use App\Core\Services\UserSynchronizationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Throwable;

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
        protected AuditService $auditService,
        protected KeycloakJwtService $jwtService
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
     * Issue a backend-signed local development token for role simulation.
     * Strictly disabled outside APP_ENV=local or when KEYCLOAK_DEV_AUTH_ENABLED=false.
     */
    public function devLogin(Request $request): JsonResponse
    {
        if (!$this->jwtService->isDevAuthEnabled()) {
            return response()->json([
                'success' => false,
                'error' => [
                    'code' => 'DEV_AUTH_DISABLED',
                    'message' => 'Dev mode login is only available in local development when explicitly enabled.',
                ],
                'timestamp' => now()->toIso8601String(),
            ], 403);
        }

        $roleTierDefaults = [
            'ROLE_SUPER_ADMIN' => 'NATIONAL',
            'ROLE_MINISTRY_EXECUTIVE' => 'NATIONAL',
            'ROLE_NEOC_DIRECTOR' => 'NATIONAL',
            'ROLE_NATIONAL_AUDITOR' => 'NATIONAL',
            'ROLE_DDM_DIRECTOR_GENERAL' => 'DIRECTORATE',
            'ROLE_DDM_RELIEF_DIRECTOR' => 'DIRECTORATE',
            'ROLE_DDM_PLANNING_DIRECTOR' => 'DIRECTORATE',
            'ROLE_DDM_PLANNING_OFFICER' => 'DIRECTORATE',
            'ROLE_DIVISIONAL_COMMISSIONER' => 'DIVISION',
            'ROLE_DEPUTY_COMMISSIONER' => 'DISTRICT',
            'ROLE_DRRO' => 'DISTRICT',
            'ROLE_UNO' => 'UPAZILA',
            'ROLE_PIO' => 'UPAZILA',
            'ROLE_UP_CHAIRMAN' => 'UNION',
            'ROLE_UP_SECRETARY' => 'UNION',
            'ROLE_FIELD_ENUMERATOR' => 'FIELD',
            'ROLE_DATA_ENTRY_OPERATOR' => 'FIELD',
            'ROLE_TAG_OFFICER' => 'FIELD',
            'ROLE_WAREHOUSE_OFFICER' => 'DISTRICT',
            'ROLE_SHELTER_MANAGER' => 'FIELD',
            'ROLE_CPP_LEADER' => 'FIELD',
            'ROLE_VOLUNTEER_RESPONDER' => 'FIELD',
            'ROLE_EXTERNAL_PARTNER' => 'NATIONAL',
        ];

        $validated = $request->validate([
            'role' => ['required', 'string', Rule::in(array_keys($roleTierDefaults))],
            'tier' => ['nullable', 'string', Rule::in(['NATIONAL', 'DIRECTORATE', 'DIVISION', 'DISTRICT', 'UPAZILA', 'UNION', 'FIELD'])],
        ]);

        $role = $validated['role'];
        $tier = $validated['tier'] ?? $roleTierDefaults[$role];

        $ancestryByTier = [
            'NATIONAL' => '/',
            'DIRECTORATE' => '/',
            'DIVISION' => '/40/',
            'DISTRICT' => '/40/47/',
            'UPAZILA' => '/40/47/12/',
            'UNION' => '/40/47/12/35/',
            'FIELD' => '/40/47/12/35/',
        ];
        $ancestryPath = $ancestryByTier[$tier] ?? '/';

        $scopeUnit = null;
        try {
            $scopeUnit = AdministrativeUnit::where('ancestry_path', $ancestryPath)->first();
        } catch (Throwable) {
            $scopeUnit = null;
        }

        // Deterministic UUID per simulated role so switching roles never bleeds roles/scopes across profiles
        $hash = hash('sha256', "idms-dev-simulator:{$role}");
        $sub = sprintf(
            '%s-%s-4%s-8%s-%s',
            substr($hash, 0, 8),
            substr($hash, 8, 4),
            substr($hash, 13, 3),
            substr($hash, 17, 3),
            substr($hash, 20, 12)
        );

        $claims = [
            'sub' => $sub,
            'preferred_username' => strtolower($role),
            'name' => "{$role} (Dev Simulator)",
            'email' => strtolower($role) . '@modmr.gov.bd',
            'roles' => [$role],
            'tier_level' => $tier,
            'ancestry_path' => $ancestryPath,
            'scope_id' => $scopeUnit?->id,
            'scope_name_en' => $scopeUnit?->name_en,
            'scope_name_bn' => $scopeUnit?->name_bn,
            'designation' => $role,
        ];

        $token = $this->jwtService->issueDevToken($claims);

        try {
            $user = $this->syncService->syncFromClaims($claims);
            $this->auditService->record(
                'USER_LOGIN',
                User::class,
                $user->id,
                null,
                [
                    'role_code' => $user->role_code,
                    'auth_method' => 'LOCAL_DEV_SIMULATOR',
                ],
                $user,
                $user->administrative_unit_id,
                [
                    'module_code' => 'auth',
                    'event_type' => AuditService::EVENT_AUTH,
                    'severity' => AuditService::SEVERITY_LOW,
                    'summary' => "User '{$user->email}' authenticated via Local Dev Mode Simulator.",
                ]
            );
            $userPayload = [
                'id' => $user->id,
                'keycloak_sub' => $user->keycloak_sub,
                'email' => $user->email,
                'name' => $user->full_name_en,
                'role' => $user->role_code,
                'roles' => $user->getEffectiveRoleCodes(),
                'administrative_scope' => $user->getAdministrativeScope(),
            ];
        } catch (Throwable) {
            $userPayload = [
                'id' => $sub,
                'keycloak_sub' => $sub,
                'email' => $claims['email'],
                'name' => $claims['name'],
                'role' => $role,
                'roles' => [$role],
                'administrative_scope' => [
                    'tier_level' => $tier,
                    'ancestry_path' => $ancestryPath,
                    'scope_id' => $scopeUnit?->id,
                    'name_en' => $scopeUnit?->name_en ?? $claims['name'],
                    'name_bn' => $scopeUnit?->name_bn ?? $role,
                ],
            ];
        }

        return response()->json([
            'success' => true,
            'access_token' => $token,
            'token_type' => 'Bearer',
            'expires_in' => 28800,
            'dev_mode' => true,
            'user' => $userPayload,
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
