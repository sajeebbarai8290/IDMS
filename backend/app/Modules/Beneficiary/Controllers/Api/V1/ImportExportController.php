<?php

namespace App\Modules\Beneficiary\Controllers\Api\V1;

use App\Modules\Beneficiary\Models\Household;
use App\Modules\Beneficiary\Services\BeneficiaryBatchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\Response;

class ImportExportController extends Controller
{
    public function __construct(
        protected BeneficiaryBatchService $batchService
    ) {}

    /**
     * Import beneficiaries from uploaded CSV file or raw payload.
     */
    public function import(Request $request): JsonResponse
    {
        $user = $request->user();

        if (!$user->can('create', Household::class)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized: Insufficient permissions to import beneficiary households.',
            ], 403);
        }

        $content = '';
        if ($request->hasFile('file')) {
            $request->validate([
                'file' => 'required|file|mimes:csv,txt|max:10240',
            ]);
            $file = $request->file('file');
            $content = file_get_contents($file->getRealPath());
        } elseif ($request->filled('csv_data')) {
            $request->validate([
                'csv_data' => 'required|string|max:5242880',
            ]);
            $content = $request->input('csv_data');
        } else {
            return response()->json([
                'success' => false,
                'message' => 'Please provide a valid CSV file upload or csv_data parameter.',
            ], 422);
        }

        $result = $this->batchService->importCsv($content, $user);

        $hasScopeErrors = collect($result['errors'] ?? [])
            ->contains(fn (array $error) => ($error['code'] ?? null) === 'OUT_OF_SCOPE');

        if (($result['created'] ?? 0) === 0 && $hasScopeErrors) {
            return response()->json(array_merge($result, ['success' => false]), 403);
        }

        return response()->json($result, $result['success'] ? 200 : 422);
    }

    /**
     * Export authorized beneficiary records as a CSV download.
     */
    public function export(Request $request): Response
    {
        $user = $request->user();

        if (!$user->can('export', Household::class)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized: Insufficient permissions to export beneficiary households.',
            ], 403);
        }

        $query = Household::with(['administrativeUnit'])
            ->inJurisdiction($user);

        if ($adminUnitId = $request->query('administrative_unit_id')) {
            $adminUnit = \App\Core\Models\AdministrativeUnit::find($adminUnitId);
            if ($adminUnit && !app(\App\Core\Services\AdministrativeScopeService::class)->canAccessScope($user, (string) $adminUnit->ancestry_path)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized: Requested administrative unit is outside your jurisdiction.',
                ], 403);
            }
            $query->where('administrative_unit_id', $adminUnitId);
        }

        $isExternalPartner = $user->hasRole('ROLE_EXTERNAL_PARTNER');

        if ($isExternalPartner) {
            // External partners may only access approved anonymized datasets
            $query->where('verification_status', 'APPROVED');
        } elseif ($status = $request->query('verification_status')) {
            $query->where('verification_status', $status);
        }

        $households = $query->limit(5000)->get();

        $decryptPii = false;
        if (!$isExternalPartner && $request->boolean('decrypt_pii')) {
            $decryptPii = $households->every(fn (Household $hh) => $user->can('decryptPii', $hh));
            if (!$decryptPii && $households->isNotEmpty()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized: Insufficient permission to export decrypted PII.',
                ], 403);
            }
        }

        $csvData = $this->batchService->exportCsv($households, $decryptPii, $isExternalPartner);

        $filename = 'idms_beneficiaries_' . now()->format('Ymd_His') . '.csv';

        return response($csvData, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * Download standard CSV import template.
     */
    public function template(): Response
    {
        $headers = [
            'hoh_name_en',
            'hoh_name_bn',
            'nid',
            'mobile',
            'gender',
            'dob',
            'admin_code',
            'village',
            'present_address',
            'income',
            'member_count',
            'has_elderly',
            'has_disabled',
            'is_displaced',
        ];

        $sampleRow = [
            'Md. Karim Ullah',
            'মোঃ করিম উল্লাহ',
            '1985471234567',
            '01712345678',
            'MALE',
            '1985-06-15',
            '35',
            'Chalna Bazar',
            'Ward 02, Chalna',
            '4500',
            '4',
            '1',
            '0',
            '1',
        ];

        $csv = implode(',', $headers) . "\n" . implode(',', $sampleRow);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="idms_beneficiary_import_template.csv"',
        ]);
    }
}
