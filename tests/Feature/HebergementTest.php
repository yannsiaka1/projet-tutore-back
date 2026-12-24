<?php

namespace Tests\Feature;

use App\Models\AnneeAcademique;
use App\Models\Connexion;
use App\Models\Etudiant;
use App\Models\Filiere;
use App\Models\Role;
use App\Models\Utilisateur;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HebergementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    /** Les migrations suppriment des clés étrangères, ce que SQLite ne permet pas. */
    protected function beforeRefreshingDatabase(): void
    {
        if (config('database.default') === 'sqlite') {
            $this->markTestSkipped('Nécessite PostgreSQL : voir DEPLOYMENT.md.');
        }
    }

    public static function dashboards(): array
    {
        return [
            ['etudiant', '/dashboard_etudiant'],
            ['enseignant', '/dashboard_enseignant'],
            ['responsable academique', '/dashboard_responsable'],
        ];
    }

    #[DataProvider('dashboards')]
    public function test_login_redirects_to_the_dashboard_of_the_role(string $role, string $path): void
    {
        $utilisateur = $this->utilisateur($role);
        Connexion::create([
            'utilisateur_id' => $utilisateur->id,
            'email' => 'test@example.com',
            'password' => Hash::make('motdepasse'),
            'code_securite' => 'ABC123',
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'test@example.com',
            'password' => 'motdepasse',
            'code_securite' => 'ABC123',
        ])->assertOk()->assertJson(['role' => $role, 'redirect_url' => $path]);
    }

    public function test_roles_are_not_duplicated_by_a_second_deployment(): void
    {
        $this->seed(RoleSeeder::class);

        $this->assertSame(3, Role::count());
    }

    public function test_subjects_can_be_listed(): void
    {
        $this->actingAs($this->utilisateur('enseignant'), 'sanctum')
            ->getJson('/api/showmatiere')
            ->assertOk();
    }

    public function test_student_courses_route_is_not_taken_for_an_id(): void
    {
        $etudiant = $this->utilisateur('etudiant');
        $filiere = Filiere::create(['nom' => 'Génie logiciel', 'code' => 'GL', 'niveau' => '1']);
        $annee = AnneeAcademique::create(['annee' => '2026-2027', 'date_debut' => '2026-09-01', 'date_fin' => '2027-07-01']);
        Etudiant::create([
            'utilisateur_id' => $etudiant->id,
            'matricule' => 'IUT-2026-001',
            'filiere_id' => $filiere->id,
            'annee_entree' => 2026,
            'annee_academique_id' => $annee->id,
        ]);

        $this->actingAs($etudiant, 'sanctum')
            ->getJson('/api/cours/etudiant')
            ->assertOk()
            ->assertExactJson([]);
    }

    private function utilisateur(string $role): Utilisateur
    {
        return Utilisateur::create([
            'nom' => 'Test',
            'prenom' => 'Test',
            'telephone' => '600000000',
            'date_naissance' => '1990-01-01',
            'role_id' => Role::where('nom', $role)->value('id'),
        ]);
    }
}
