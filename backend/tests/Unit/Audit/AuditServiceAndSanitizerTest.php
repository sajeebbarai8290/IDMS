<?php

namespace Tests\Unit\Audit;

use App\Core\Models\AuditLog;
use App\Core\Services\AuditSanitizer;
use App\Core\Services\AuditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class AuditServiceAndSanitizerTest extends TestCase
{
    use RefreshDatabase;

    public function test_sanitizer_redacts_secrets_and_masks_raw_nids(): void
    {
        $sanitizer = new AuditSanitizer();

        $sanitized = $sanitizer->sanitizeArray([
            'password' => 'SuperSecret123!',
            'access_token' => 'eyJhbGciOiJSUzI1NiJ9.payload.sig',
            'hoh_nid_encrypted' => 'aes-gcm-ciphertext',
            'nid_number' => '1985123456789',
            'bank_account_number' => '123456789012',
            'nid_masked' => '*********6789',
            'nid_hash' => str_repeat('a', 64),
            'notes' => 'Bearer eyJhbGciOiJSUzI1NiJ9.abcdefghijkl.mnopqrstuvwxyz nid: 19901234567890123',
        ]);

        $this->assertSame('[REDACTED]', $sanitized['password']);
        $this->assertSame('[REDACTED]', $sanitized['access_token']);
        $this->assertSame('[REDACTED]', $sanitized['hoh_nid_encrypted']);
        $this->assertSame('*********6789', $sanitized['nid_number']);
        $this->assertSame('********9012', $sanitized['bank_account_number']);
        $this->assertSame('*********6789', $sanitized['nid_masked']);
        $this->assertSame(str_repeat('a', 64), $sanitized['nid_hash']);
        $this->assertStringContainsString('Bearer [REDACTED]', $sanitized['notes']);
        $this->assertStringContainsString('nid: *************0123', $sanitized['notes']);
        $this->assertStringNotContainsString('19901234567890123', $sanitized['notes']);
    }

    public function test_audit_service_computes_diffs_infers_metadata_and_chains_hashes(): void
    {
        /** @var AuditService $service */
        $service = app(AuditService::class);

        $first = $service->record(
            'ROLE_PERMISSIONS_UPDATED',
            'App\\Modules\\UserManagement\\Models\\Role',
            '11111111-1111-4111-8111-111111111111',
            ['permissions' => ['audit.log.view']],
            ['permissions' => ['audit.log.view', 'audit.log.export'], 'reason' => 'Approved by MoDMR ICT Committee']
        );

        $second = $service->record(
            'BENEFICIARY_HOUSEHOLD_APPROVED',
            'App\\Modules\\Beneficiary\\Models\\Household',
            '22222222-2222-4222-8222-222222222222',
            ['verification_status' => 'PENDING'],
            ['verification_status' => 'APPROVED']
        );

        $this->assertSame('user_management', $first->module_code);
        $this->assertSame(AuditService::EVENT_RBAC, $first->event_type);
        $this->assertSame(AuditService::SEVERITY_CRITICAL, $first->severity);
        $this->assertSame('Approved by MoDMR ICT Committee', $first->reason);
        $this->assertEquals(['permissions', 'reason'], $first->changed_fields);

        $this->assertSame('beneficiary', $second->module_code);
        $this->assertSame(AuditService::EVENT_APPROVAL, $second->event_type);
        $this->assertSame($first->checksum_sha256, $second->previous_checksum_sha256);
        $this->assertGreaterThan($first->sequence_no, $second->sequence_no);

        $integrity = $service->verifyChainIntegrity(50);
        $this->assertTrue($integrity['is_intact']);
        $this->assertSame(2, $integrity['checked_count']);
        $this->assertSame(0, $integrity['tampered_count']);
    }

    public function test_audit_service_preserves_asia_dhaka_timezone_and_hash_chain_across_reload(): void
    {
        config(['app.timezone' => 'Asia/Dhaka']);
        date_default_timezone_set('Asia/Dhaka');

        /** @var AuditService $service */
        $service = app(AuditService::class);

        $before = now('Asia/Dhaka')->startOfSecond();
        $entry = $service->record(
            'TIMEZONE_CHECK_EVENT',
            'App\\Core\\Models\\User',
            '44444444-4444-4444-8444-444444444444'
        );
        $after = now('Asia/Dhaka')->startOfSecond();

        $reloaded = AuditLog::findOrFail($entry->id);
        $this->assertSame('Asia/Dhaka', $reloaded->created_at->timezoneName);
        $this->assertSame('+06:00', $reloaded->created_at->format('P'));
        $this->assertTrue($reloaded->created_at->betweenIncluded($before, $after));

        $integrity = $service->verifyChainIntegrity(50);
        $this->assertTrue($integrity['is_intact']);
        $this->assertSame(0, $integrity['tampered_count']);
    }

    public function test_audit_log_model_blocks_update_and_delete_and_detects_db_tampering(): void
    {
        /** @var AuditService $service */
        $service = app(AuditService::class);

        $entry = $service->record(
            'DISASTER_EVENT_CREATED',
            'App\\Modules\\Disaster\\Models\\DisasterEvent',
            '33333333-3333-4333-8333-333333333333',
            null,
            ['title_en' => 'Cyclone Test']
        );

        try {
            $entry->update(['action_name' => 'TAMPERED']);
            $this->fail('Expected LogicException when updating AuditLog model.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }

        try {
            $entry->delete();
            $this->fail('Expected LogicException when deleting AuditLog model.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('append-only', $e->getMessage());
        }

        // Simulate out-of-band DB tampering (e.g. SQLite raw query) and confirm SHA-256 chain detects it
        DB::table('audit_logs')->where('id', $entry->id)->update(['action_name' => 'TAMPERED_DIRECTLY']);

        $integrity = $service->verifyChainIntegrity(50);
        $this->assertFalse($integrity['is_intact']);
        $this->assertSame(1, $integrity['tampered_count']);
        $this->assertSame($entry->id, $integrity['anomalies'][0]['id']);
    }
}
