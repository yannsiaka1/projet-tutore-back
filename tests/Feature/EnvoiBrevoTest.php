<?php

namespace Tests\Feature;

use App\Models\Connexion;
use App\Models\Role;
use App\Models\Utilisateur;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Tests\TestCase;

class EnvoiBrevoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        config([
            'mail.default' => 'brevo',
            'mail.from' => ['address' => 'ecole@example.com', 'name' => 'ERP'],
            'services.brevo.key' => 'cle-test',
        ]);
    }

    public function test_the_security_code_is_sent_through_the_brevo_api(): void
    {
        $envoi = null;
        $this->brevo(function (string $methode, string $url, array $options) use (&$envoi) {
            $envoi = compact('methode', 'url', 'options');

            return new MockResponse('{"messageId":"<1@brevo>"}', ['http_code' => 201]);
        });

        $this->inscrire()->assertCreated();

        $message = json_decode($envoi['options']['body'], true);
        $this->assertSame('POST https://api.brevo.com/v3/smtp/email', $envoi['methode'].' '.$envoi['url']);
        $this->assertContains('api-key: cle-test', $envoi['options']['headers']);
        $this->assertSame('ecole@example.com', $message['sender']['email']);
        $this->assertSame('paul@example.com', $message['to'][0]['email']);
        $this->assertStringContainsString(Connexion::sole()->code_securite, $message['htmlContent']);
    }

    public function test_no_account_is_kept_when_brevo_refuses(): void
    {
        $this->brevo(fn () => new MockResponse('{"message":"Key not found"}', ['http_code' => 401]));

        $this->inscrire()->assertServiceUnavailable();
        $this->assertSame(0, Utilisateur::count());
    }

    public function test_no_account_is_kept_when_brevo_is_unreachable(): void
    {
        $this->brevo(fn () => new MockResponse('', ['error' => 'Délai dépassé']));

        $this->inscrire()->assertServiceUnavailable();
        $this->assertSame(0, Utilisateur::count());
    }

    private function brevo(callable $reponse): void
    {
        $this->app->instance(HttpClientInterface::class, new MockHttpClient($reponse));
    }

    private function inscrire()
    {
        return $this->postJson('/api/auth/register', [
            'nom' => 'Nkomo', 'prenom' => 'Paul', 'telephone' => '600000000', 'date_naissance' => '1990-01-01',
            'email' => 'paul@example.com', 'password' => 'motdepasse1', 'password_confirmation' => 'motdepasse1',
            'role_id' => Role::where('nom', 'enseignant')->value('id'), 'grade' => 'Maître', 'specialite' => 'Info',
        ]);
    }
}
