<?php

namespace App\Modules\Beneficiary\Controllers\Api\V1;

use App\Core\Models\AdministrativeUnit;
use App\Modules\Beneficiary\Models\DisasterEligibility;
use App\Modules\Beneficiary\Models\DuplicateSuspect;
use App\Modules\Beneficiary\Models\Household;
use App\Modules\Disaster\Models\DisasterEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

class BeneficiaryDashboardController extends Controller
{
    /**
     * Aggregated metrics for the Beneficiary Management dashboard.
     */
    public function metrics(Request $request): JsonResponse
    {
        $user = $request->user();

        if (!$user || !$user->can('viewAny', Household::class)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 403);
        }

        $isExternalPartner = $user->hasRole('ROLE_EXTERNAL_PARTNER');

        $baseQuery = Household::inJurisdiction($user);
        if ($isExternalPartner) {
            $baseQuery->where('verification_status', 'APPROVED');
        }

        $totalHouseholds = (clone $baseQuery)->count();
        $totalIndividuals = (clone $baseQuery)->sum('family_member_count');

        $verifiedCount = (clone $baseQuery)->where('verification_status', 'APPROVED')->count();
        $fieldVerifiedCount = (clone $baseQuery)->where('verification_status', 'FIELD_VERIFIED')->count();
        $pendingCount = (clone $baseQuery)->whereIn('verification_status', ['DRAFT', 'PENDING_VERIFICATION'])->count();
        $rejectedCount = (clone $baseQuery)->where('verification_status', 'REJECTED')->count();

        // Vulnerability metrics
        $vulnerableCount = (clone $baseQuery)->where('vulnerability_score', '>=', 50.0)->count();
        $femaleHeadedCount = (clone $baseQuery)->where('is_female_headed', true)->count();
        $hasDisabledCount = (clone $baseQuery)->where('has_disabled', true)->count();
        $hasElderlyCount = (clone $baseQuery)->where('has_elderly', true)->count();
        $displacedCount = (clone $baseQuery)->where('is_displaced', true)->count();

        // Income breakdown
        $extremePoorCount = (clone $baseQuery)->where('income_category', 'EXTREME_POOR')->count();
        $poorCount = (clone $baseQuery)->where('income_category', 'POOR')->count();
        $lowerMiddleCount = (clone $baseQuery)->where('income_category', 'LOWER_MIDDLE')->count();

        // Duplicate suspect review count (hidden from external partners)
        $pendingDuplicatesCount = $isExternalPartner
            ? 0
            : DuplicateSuspect::where('status', 'PENDING_REVIEW')
                ->whereHas('household', function ($q) use ($user) {
                    $q->inJurisdiction($user);
                })->count();

        $metricsPayload = [
            'total_households' => $totalHouseholds,
            'total_individuals' => (int) $totalIndividuals,
            'verification' => [
                'approved' => $verifiedCount,
                'field_verified' => $fieldVerifiedCount,
                'pending' => $pendingCount,
                'rejected' => $rejectedCount,
            ],
            'vulnerability' => [
                'high_vulnerability_households' => $vulnerableCount,
                'female_headed_households' => $femaleHeadedCount,
                'households_with_disabled' => $hasDisabledCount,
                'households_with_elderly' => $hasElderlyCount,
                'displaced_households' => $displacedCount,
            ],
            'poverty_distribution' => [
                'extreme_poor' => $extremePoorCount,
                'poor' => $poorCount,
                'lower_middle' => $lowerMiddleCount,
            ],
            'pending_duplicate_reviews' => $pendingDuplicatesCount,
        ];

        return response()->json([
            'success' => true,
            'data' => $metricsPayload,
            'metrics' => $metricsPayload,
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * Geographical aggregation breakdown.
     */
    public function geoBreakdown(Request $request): JsonResponse
    {
        $user = $request->user();

        if (!$user || !$user->can('viewAny', Household::class)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 403);
        }

        $query = Household::inJurisdiction($user);
        if ($user->hasRole('ROLE_EXTERNAL_PARTNER')) {
            $query->where('verification_status', 'APPROVED');
        }

        $aggregates = $query
            ->selectRaw(
                "administrative_unit_id, COUNT(*) as households_count, COALESCE(SUM(family_member_count), 0) as individuals_count, " .
                "SUM(CASE WHEN verification_status = 'APPROVED' THEN 1 ELSE 0 END) as approved_count, " .
                "COALESCE(AVG(vulnerability_score), 0) as avg_vulnerability_score"
            )
            ->groupBy('administrative_unit_id')
            ->get();

        $unitNames = AdministrativeUnit::whereIn('id', $aggregates->pluck('administrative_unit_id')->filter())
            ->pluck('name_en', 'id');

        $byJurisdiction = $aggregates->map(function ($row) use ($unitNames) {
            return [
                'jurisdiction_name' => $unitNames[$row->administrative_unit_id] ?? 'Unknown',
                'households_count' => (int) $row->households_count,
                'individuals_count' => (int) $row->individuals_count,
                'approved_count' => (int) $row->approved_count,
                'avg_vulnerability_score' => round((float) $row->avg_vulnerability_score, 2),
            ];
        })->values();

        return response()->json([
            'success' => true,
            'data' => $byJurisdiction,
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * Disaster linkage breakdown.
     */
    public function disasterBreakdown(Request $request): JsonResponse
    {
        $user = $request->user();

        if (!$user || !$user->can('viewAny', Household::class)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 403);
        }

        $disasters = DisasterEvent::all();

        $breakdown = $disasters->map(function ($disaster) use ($user) {
            $count = DisasterEligibility::where('disaster_event_id', $disaster->id)
                ->whereHas('household', function ($q) use ($user) {
                    $q->inJurisdiction($user);
                })->count();

            $disbursedCount = DisasterEligibility::where('disaster_event_id', $disaster->id)
                ->where('eligibility_status', 'ASSISTANCE_DISBURSED')
                ->whereHas('household', function ($q) use ($user) {
                    $q->inJurisdiction($user);
                })->count();

            return [
                'disaster_id' => $disaster->id,
                'disaster_code' => $disaster->disaster_code,
                'name_en' => $disaster->name_en,
                'name_bn' => $disaster->name_bn,
                'type' => $disaster->disaster_type,
                'enrolled_households' => $count,
                'assistance_disbursed' => $disbursedCount,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $breakdown,
            'timestamp' => now()->toIso8601String(),
        ]);
    }
}
