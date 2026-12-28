<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Boutique;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\ComptaService;
use App\Services\TelegramAlertService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StandardInternationalTest extends TestCase
{
    use RefreshDatabase;

    public function test_laravel_validation_messages_are_in_french(): void
    {
        $validator = Validator::make(
            ['email' => 'not-an-email', 'modele_facture' => 'invalid_model'],
            ['email' => 'required|email', 'modele_facture' => 'required|in:default,carnet_uemoa']
        );

        $this->assertTrue($validator->fails());
        $this->assertStringContainsString('adresse e-mail', $validator->errors()->first('email'));
        $this->assertStringContainsString('invalide', $validator->errors()->first('modele_facture'));
    }

    public function test_compta_piece_number_uses_entry_date_year_and_increments(): void
    {
        $boutique = Boutique::create(['nom' => 'Boutique Test', 'devise' => 'FCFA']);
        $service = app(ComptaService::class);
        $service->ensureSyscohadaSeeded();

        $p2026 = $service->generateNumeroPiece('OD', $boutique->id, '2026-12-31');
        $p2027 = $service->generateNumeroPiece('OD', $boutique->id, '2027-01-05');

        $this->assertStringStartsWith('OD-2026-', $p2026);
        $this->assertStringStartsWith('OD-2027-', $p2027);
    }

    public function test_telegram_alert_sends_html_details_and_deduplicates(): void
    {
        Cache::flush();
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 42]], 200),
        ]);

        SystemSetting::setValue('telegram_enabled', '1');
        SystemSetting::setValue('telegram_bot_token', '123456:ABCDEF_TEST_TOKEN', true);
        SystemSetting::setValue('telegram_chat_id', '987654321');
        SystemSetting::setValue('telegram_notify_500', '1');

        $service = app(TelegramAlertService::class);

        // Les exceptions de validation (422) ne doivent PAS déclencher Telegram
        $valEx = ValidationException::withMessages(['email' => ['Invalide']]);
        $this->assertFalse($service->notifyException($valEx));

        // Une vraie exception 500 déclenche Telegram avec HTML détaillé
        $ex = new \RuntimeException('Crash test base de données');
        $req = Request::create('/api/ventes', 'POST');
        $this->assertTrue($service->notifyException($ex, $req));

        // Déduplication anti-spam : 2e appel identique dans les 60s ignoré
        $this->assertFalse($service->notifyException($ex, $req));

        Http::assertSentCount(1);
        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'sendMessage')
                && str_contains($request['text'], 'Crash test base de données')
                && $request['chat_id'] === '987654321';
        });
    }

    public function test_granular_permissions_preserve_backward_compatibility_and_overrides(): void
    {
        $admin = new User(['role' => 'admin']);
        $this->assertTrue($admin->hasPermission('can_reappro'));
        $this->assertTrue($admin->hasPermission('can_view_audit_logs'));
        $this->assertSame(100.0, $admin->getMaxDiscountPct());

        $gest = new User(['role' => 'gestionnaire', 'permissions' => ['can_reappro' => true, 'max_discount_pct' => 15]]);
        $this->assertFalse($gest->hasPermission('can_reappro'));
        $this->assertFalse($gest->hasPermission('can_change_prices'));
        $this->assertTrue($gest->hasPermission('can_manage_expenses'));
        $this->assertSame(15.0, $gest->getMaxDiscountPct());

        $vendeur = new User(['role' => 'vendeur', 'permissions' => ['can_cancel_sale' => true, 'can_sell_credit' => false]]);
        $this->assertTrue($vendeur->hasPermission('can_cancel_sale'));
        $this->assertFalse($vendeur->hasPermission('can_sell_credit'));
        $this->assertTrue($vendeur->hasPermission('can_apply_discount'));
    }

    public function test_audit_logs_are_strictly_isolated_per_boutique(): void
    {
        $b1 = Boutique::create(['nom' => 'Boutique A', 'devise' => 'FCFA']);
        $b2 = Boutique::create(['nom' => 'Boutique B', 'devise' => 'FCFA']);

        $adminA = User::create([
            'name' => 'Admin A',
            'email' => 'admin-a-' . uniqid() . '@test.local',
            'password' => 'secret123',
            'role' => 'admin',
            'boutique_id' => $b1->id,
            'is_active' => true,
        ]);

        AuditLogService::record('produits', 'update', 'Prix changé Boutique A', ['boutique_id' => $b1->id, 'user' => $adminA]);
        AuditLogService::record('produits', 'update', 'Prix changé Boutique B', ['boutique_id' => $b2->id]);

        $this->assertSame(2, ActivityLog::count());

        $response = $this->actingAs($adminA, 'sanctum')
            ->withHeader('X-Boutique-ID', (string) $b1->id)
            ->getJson('/api/audit-logs');

        $response->assertStatus(200);
        $this->assertCount(1, $response->json('data'));
        $this->assertSame('Prix changé Boutique A', $response->json('data.0.summary'));
    }
}
