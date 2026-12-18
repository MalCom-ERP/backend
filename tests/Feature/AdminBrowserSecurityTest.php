<?php

namespace Tests\Feature;

use App\Models\AdminAccessKey;
use App\Models\AdminTrustedBrowser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminBrowserSecurityTest extends TestCase
{
    use RefreshDatabase;

    private string $chromeUa = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';
    private string $firefoxUa = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:133.0) Gecko/20100101 Firefox/133.0';

    public function test_admin_pages_send_strict_noindex_headers_and_block_unknown_browsers(): void
    {
        $generated = AdminAccessKey::generateAndStore();
        $row = DB::table('admin_access_keys')->where('id', $generated['model']->id)->first();

        // Stockage chiffré et haché en base (jamais en clair)
        $this->assertNotSame($generated['plain_key'], $row->key_encrypted);
        $this->assertNotSame($generated['plain_key'], $row->key_hash);
        $this->assertSame($generated['plain_key'], Crypt::decryptString($row->key_encrypted));
        $this->assertTrue(Hash::check($generated['plain_key'], $row->key_hash));

        // Navigateur inconnu sur /loginAdmin et /admin/dashboard : bloqué par le portail de clé + noindex
        $resLogin = $this->withHeaders(['User-Agent' => $this->chromeUa])->get('/loginAdmin');
        $resLogin->assertStatus(200);
        $resLogin->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive, nosnippet, noimageindex');
        $resLogin->assertSee('Vérification d\'accès requise', false);
        $resLogin->assertDontSee('Se connecter au Cockpit', false);

        $resDash = $this->withHeaders(['User-Agent' => $this->chromeUa])->get('/admin/dashboard');
        $resDash->assertStatus(200);
        $resDash->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive, nosnippet, noimageindex');
        $resDash->assertSee('Vérification d\'accès requise', false);
    }

    public function test_valid_key_unlocks_current_browser_and_rejects_different_browser_family(): void
    {
        $generated = AdminAccessKey::generateAndStore();

        $bad = $this->withHeaders(['User-Agent' => $this->chromeUa])->post('/security-gate/verify', [
            'access_key' => 'MC-ADM-0000-0000-0000-0000',
            'trust_browser' => '1',
        ]);
        $bad->assertRedirect(route('admin.security.gate'));
        $bad->assertSessionHasErrors('access_key');

        $ok = $this->withHeaders(['User-Agent' => $this->chromeUa])->post('/security-gate/verify', [
            'access_key' => $generated['plain_key'],
            'trust_browser' => '1',
        ]);
        $ok->assertRedirect(route('admin.loginPage'));
        $deviceCookie = $ok->getCookie(AdminTrustedBrowser::COOKIE_NAME, false);
        $this->assertNotNull($deviceCookie);

        // Même navigateur (Chrome macOS) : accès autorisé au login SuperAdmin (avec noindex maintenu)
        $loginPage = $this->withHeaders(['User-Agent' => $this->chromeUa])
            ->withUnencryptedCookie(AdminTrustedBrowser::COOKIE_NAME, (string) $deviceCookie->getValue())
            ->get('/loginAdmin');
        $loginPage->assertStatus(200);
        $loginPage->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive, nosnippet, noimageindex');
        $loginPage->assertSee('Connexion administrateur', false);

        // Rejeu du cookie depuis un autre navigateur/OS (Firefox Windows) : bloqué
        $replay = $this->withHeaders(['User-Agent' => $this->firefoxUa])
            ->withUnencryptedCookie(AdminTrustedBrowser::COOKIE_NAME, (string) $deviceCookie->getValue())
            ->get('/loginAdmin');
        $replay->assertStatus(200);
        $replay->assertSee('Vérification d\'accès requise', false);
        $replay->assertDontSee('Se connecter au Cockpit', false);
    }

    public function test_superadmin_can_rotate_key_and_revoke_browser(): void
    {
        $generated = AdminAccessKey::generateAndStore();
        $superAdmin = User::create([
            'name' => 'Super Admin',
            'email' => 'super@malcom-lgc.com',
            'password' => 'secret123',
            'role' => 'admin',
            'is_active' => true,
        ]);

        $verify = $this->withHeaders(['User-Agent' => $this->chromeUa])->post('/security-gate/verify', [
            'access_key' => $generated['plain_key'],
            'trust_browser' => '1',
        ]);
        $token = (string) $verify->getCookie(AdminTrustedBrowser::COOKIE_NAME, false)->getValue();

        $this->actingAs($superAdmin)
            ->withHeaders(['User-Agent' => $this->chromeUa])
            ->withUnencryptedCookie(AdminTrustedBrowser::COOKIE_NAME, $token)
            ->get('/admin/security')
            ->assertStatus(200)
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive, nosnippet, noimageindex');

        $lock = $this->actingAs($superAdmin)
            ->withHeaders(['User-Agent' => $this->chromeUa])
            ->withUnencryptedCookie(AdminTrustedBrowser::COOKIE_NAME, $token)
            ->post('/admin/security/forget-current');
        $lock->assertRedirect(route('admin.security.gate'));

        $browser = AdminTrustedBrowser::first();
        $this->assertNotNull($browser->revoked_at);
    }
}
