<?php

namespace Tests\Feature;

use App\Models\AnneeAcademique;
use App\Models\Appel;
use App\Models\Connexion;
use App\Models\Cours;
use App\Models\Enseignant;
use App\Models\Etudiant;
use App\Models\Filiere;
use App\Models\Matiere;
use App\Models\Presence;
use App\Models\RapportStage;
use App\Models\ResponsableAcademique;
use App\Models\Role;
use App\Models\SalleDeClasse;
use App\Models\Semestre;
use App\Models\UniteEnseignement;
use App\Models\Utilisateur;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class ReglesMetierTest extends TestCase
{
    use RefreshDatabase;

    private Filiere $filiere;
    private AnneeAcademique $annee;
    private Semestre $semestre;
    private Matiere $matiere;
    private SalleDeClasse $salle;
    private Cours $cours;
    private Utilisateur $responsable;
    private Utilisateur $enseignant;
    private Utilisateur $etudiant;

    /** Les migrations suppriment des clés étrangères, ce que SQLite ne permet pas. */
    protected function beforeRefreshingDatabase(): void
    {
        if (config('database.default') === 'sqlite') {
            $this->markTestSkipped('Nécessite PostgreSQL : voir DEPLOYMENT.md.');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->filiere = Filiere::create(['nom' => 'Génie logiciel', 'code' => 'GL', 'niveau' => '1']);
        $this->annee = AnneeAcademique::create(['annee' => 'En cours', 'date_debut' => now()->subMonths(3), 'date_fin' => now()->addMonths(6)]);
        $this->semestre = Semestre::create(['libelle' => 'Semestre 1', 'annee_academique_id' => $this->annee->id]);
        $ue = UniteEnseignement::create(['nom' => 'Informatique', 'code' => 'UE1', 'filiere_id' => $this->filiere->id]);
        $this->matiere = Matiere::create(['nom' => 'Réseaux', 'code' => 'RES', 'ue_id' => $ue->id, 'credits' => 4]);

        $this->responsable = $this->utilisateur('responsable academique');
        ResponsableAcademique::create(['enseignant_id' => $this->responsable->enseignant->id, 'departement' => 'Info']);
        $this->enseignant = $this->utilisateur('enseignant');
        $this->etudiant = $this->utilisateur('etudiant');

        $this->salle = SalleDeClasse::create([
            'nom' => 'GL1', 'capacite' => 1, 'filiere_id' => $this->filiere->id,
            'responsable_id' => ResponsableAcademique::value('id'),
        ]);
        $this->cours = Cours::create([
            'matiere_id' => $this->matiere->id, 'enseignant_id' => $this->enseignant->enseignant->id,
            'salle_id' => $this->salle->id, 'semestre_id' => $this->semestre->id, 'annee_academique_id' => $this->annee->id,
        ]);
    }

    // --- Inscription et connexion

    public function test_a_student_finds_the_lists_and_registers(): void
    {
        $this->getJson('/api/auth/options-inscription')->assertOk()
            ->assertJsonPath('filieres.0.nom', 'Génie logiciel')
            ->assertJsonPath('annees_academiques.0.annee', 'En cours');

        Mail::fake();
        $this->postJson('/api/auth/register', $this->inscription('etudiant', ['email' => 'Nouveau@Example.com']))->assertCreated();

        $connexion = Connexion::firstWhere('email', 'nouveau@example.com');
        $this->postJson('/api/auth/login', [
            'email' => 'Nouveau@example.com',
            'password' => 'motdepasse1',
            'code_securite' => strtolower($connexion->code_securite),
        ])->assertOk()->assertJsonPath('utilisateur.nom', 'Nom');
    }

    public function test_the_password_must_be_confirmed(): void
    {
        $this->postJson('/api/auth/register', $this->inscription('etudiant', ['password_confirmation' => 'autre']))
            ->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_only_the_invitation_code_opens_the_admin_role(): void
    {
        Mail::fake();

        config(['app.code_invitation_responsable' => null]);
        $this->postJson('/api/auth/register', $this->inscription('responsable academique'))
            ->assertUnprocessable()->assertJsonValidationErrors('code_invitation');

        config(['app.code_invitation_responsable' => 'secret']);
        $this->postJson('/api/auth/register', $this->inscription('responsable academique'))
            ->assertUnprocessable()->assertJsonValidationErrors('code_invitation');
        $this->postJson('/api/auth/register', $this->inscription('responsable academique', ['code_invitation' => 'secret']))
            ->assertCreated();
    }

    public function test_the_same_email_in_another_case_is_refused(): void
    {
        Connexion::create(['email' => 'Jean@Example.com', 'password' => 'x', 'code_securite' => 'ABCDEF', 'utilisateur_id' => $this->etudiant->id]);
        $this->postJson('/api/auth/register', $this->inscription('etudiant', ['email' => 'jean@example.com']))
            ->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_the_invitation_code_cannot_be_guessed(): void
    {
        config(['app.code_invitation_responsable' => 'secret']);
        foreach (range(1, 10) as $essai) {
            $this->postJson('/api/auth/register', $this->inscription('responsable academique'))->assertUnprocessable();
        }
        $this->postJson('/api/auth/register', $this->inscription('responsable academique', ['code_invitation' => 'secret']))->assertTooManyRequests();
    }

    public function test_no_account_is_left_when_the_email_cannot_be_sent(): void
    {
        $avant = Utilisateur::count();
        Mail::shouldReceive('to')->andThrow(new TransportException('hors ligne'));

        $this->postJson('/api/auth/register', $this->inscription('etudiant'))->assertStatus(503);
        $this->assertSame($avant, Utilisateur::count());
    }

    public function test_login_attempts_are_limited(): void
    {
        foreach (range(1, 10) as $essai) {
            $this->postJson('/api/auth/login', ['email' => 'x@example.com', 'password' => 'a', 'code_securite' => 'b'])->assertUnauthorized();
        }
        $this->postJson('/api/auth/login', ['email' => 'x@example.com', 'password' => 'a', 'code_securite' => 'b'])->assertTooManyRequests();
    }

    public function test_a_request_without_token_gets_a_401(): void
    {
        $this->get('/api/infos')->assertUnauthorized();
    }

    // --- Accès

    public function test_personal_data_is_reserved_to_the_staff(): void
    {
        $this->par($this->etudiant)->getJson('/api/etudiants')->assertForbidden();
        $this->par($this->etudiant)->getJson('/api/presences')->assertForbidden();
        $this->par($this->etudiant)->getJson('/api/showclasse')->assertForbidden();
        $this->par($this->responsable)->getJson('/api/etudiants')->assertOk()
            ->assertJsonMissingPath('0.utilisateur.telephone');
    }

    // --- Classes et cours

    public function test_a_class_belongs_to_the_connected_manager_and_lists_its_students(): void
    {
        $this->par($this->responsable)->postJson('/api/createclasse', ['nom' => 'GL2', 'capacite' => 30, 'filiere_id' => $this->filiere->id])
            ->assertCreated()
            ->assertJsonPath('salle.responsable.enseignant.utilisateur.id', $this->responsable->id);

        $this->affecter($this->etudiant)->assertOk();
        $this->getJson('/api/showclasse')->assertJsonPath('0.etudiants.0.utilisateur.id', $this->etudiant->id);
    }

    public function test_a_full_class_refuses_another_student(): void
    {
        $this->affecter($this->etudiant)->assertOk();
        $this->affecter($this->utilisateur('etudiant'))->assertConflict();
    }

    public function test_deleting_never_erases_linked_data(): void
    {
        $this->affecter($this->etudiant);
        $this->appel();
        $this->par($this->responsable);

        foreach ([
            "/api/deletefiliere/{$this->filiere->id}",
            "/api/deleteclasse/{$this->salle->id}",
            "/api/deletematiere/{$this->matiere->id}",
            "/api/deleteUE/{$this->matiere->ue_id}",
            "/api/deleteyearschool/{$this->annee->id}",
            "/api/cours/{$this->cours->id}",
        ] as $url) {
            $this->deleteJson($url)->assertConflict();
        }
    }

    public function test_a_class_with_documents_or_a_year_with_enrolments_is_kept(): void
    {
        Storage::fake('local');
        $classe = SalleDeClasse::create(['nom' => 'GL9', 'capacite' => 5, 'filiere_id' => $this->filiere->id, 'responsable_id' => ResponsableAcademique::value('id')]);
        $annee = AnneeAcademique::create(['annee' => 'Future', 'date_debut' => '2030-09-01', 'date_fin' => '2031-07-01']);

        $this->par($this->responsable)->postJson('/api/documents', [
            'nom' => 'Réservé', 'type' => 'cours', 'annee_academique_id' => $this->annee->id,
            'salle_ids' => [$classe->id], 'file' => UploadedFile::fake()->create('c.pdf', 100, 'application/pdf'),
        ])->assertCreated();
        $this->deleteJson("/api/deleteclasse/{$classe->id}")->assertConflict();

        $this->postJson("/api/salles-de-classe/{$classe->id}/affecter-etudiant", [
            'etudiant_id' => $this->etudiant->etudiant->id, 'annee_academique_id' => $annee->id,
        ])->assertOk();
        $this->deleteJson("/api/deleteyearschool/{$annee->id}")->assertConflict();
    }

    public function test_a_semester_with_courses_keeps_its_year(): void
    {
        $autre = AnneeAcademique::create(['annee' => 'Autre', 'date_debut' => '2020-09-01', 'date_fin' => '2021-07-01']);
        $this->par($this->responsable);
        $this->putJson("/api/updatesemestre/{$this->semestre->id}", ['libelle' => 'S1', 'annee_academique_id' => $autre->id])->assertConflict();
        $this->putJson("/api/updatesemestre/{$this->semestre->id}", ['libelle' => 'S1', 'annee_academique_id' => $this->annee->id])->assertOk();
    }

    public function test_an_empty_call_cannot_be_validated(): void
    {
        $this->par($this->responsable)->postJson("/api/appels/{$this->appel()->id}/valider")->assertUnprocessable();
    }

    public function test_only_teachers_are_offered_for_a_course(): void
    {
        $this->par($this->responsable)->getJson('/api/enseignants')->assertJsonCount(1)->assertJsonPath('0.utilisateur.id', $this->enseignant->id);
    }

    public function test_the_semester_of_a_course_belongs_to_its_year(): void
    {
        $autre = AnneeAcademique::create(['annee' => 'Autre', 'date_debut' => '2020-09-01', 'date_fin' => '2021-07-01']);

        $this->par($this->responsable)
            ->postJson('/api/cours', ['annee_academique_id' => $autre->id] + $this->cours->only(['matiere_id', 'enseignant_id', 'salle_id', 'semestre_id']))
            ->assertUnprocessable();
    }

    public function test_a_student_sees_the_courses_of_his_class(): void
    {
        $this->par($this->etudiant)->getJson('/api/cours/etudiant')->assertExactJson([]);
        $this->affecter($this->etudiant);
        $this->par($this->etudiant)->getJson('/api/cours/etudiant')->assertJsonCount(1)
            ->assertJsonPath('0.annee_academique.annee', 'En cours');
    }

    public function test_all_semesters_reach_the_dropdowns(): void
    {
        foreach (range(1, 12) as $i) {
            Semestre::create(['libelle' => "S$i", 'annee_academique_id' => $this->annee->id]);
        }
        $this->par($this->responsable)->getJson('/api/showsemestre')->assertJsonCount(13, 'data');
    }

    // --- Appels et présences

    public function test_a_call_goes_from_the_teacher_to_the_manager(): void
    {
        $this->affecter($this->etudiant);

        $appelId = $this->par($this->enseignant)
            ->postJson('/api/appels', ['cours_id' => $this->cours->id, 'date_heure' => '2026-10-01 08:00', 'etat' => 'valide'])
            ->assertCreated()->assertJsonPath('appel.etat', 'brouillon')->json('appel.id');

        $presence = ['appel_id' => $appelId, 'etudiant_id' => $this->etudiant->etudiant->id];
        $this->postJson('/api/presences', $presence + ['etat' => 'present'])->assertCreated();
        $this->postJson('/api/presences', $presence + ['etat' => 'absent'])->assertCreated();
        $this->assertSame(['absent'], Presence::pluck('etat')->all());

        $this->postJson("/api/appels/$appelId/valider")->assertForbidden();
        $this->par($this->responsable)->postJson("/api/appels/$appelId/valider")->assertOk();
        $this->getJson('/api/appels')->assertJsonPath('0.presences.0.etudiant.utilisateur.id', $this->etudiant->id);

        $this->par($this->enseignant)->postJson('/api/presences', $presence + ['etat' => 'present'])->assertUnprocessable();
        $this->putJson("/api/appels/$appelId", ['date_heure' => '2026-10-02 08:00'])->assertUnprocessable();
    }

    public function test_presence_is_refused_for_a_student_of_another_class(): void
    {
        $this->par($this->enseignant)->postJson('/api/presences', [
            'appel_id' => $this->appel()->id, 'etudiant_id' => $this->etudiant->etudiant->id, 'etat' => 'present',
        ])->assertUnprocessable();
    }

    public function test_a_teacher_only_sees_his_own_calls(): void
    {
        $this->appel();
        $this->par($this->enseignant)->getJson('/api/appels')->assertJsonCount(1);
        $this->par($this->utilisateur('enseignant'))->getJson('/api/appels')->assertJsonCount(0);
        $this->par($this->etudiant)->getJson('/api/appels')->assertJsonCount(0);
    }

    // --- Documents et rapports

    public function test_a_document_reaches_the_students_of_the_class_once_approved(): void
    {
        Storage::fake('local');
        $this->affecter($this->etudiant);
        $etranger = $this->utilisateur('etudiant');

        $id = $this->par($this->enseignant)->postJson('/api/documents', [
            'nom' => 'Cours 1/2', 'type' => 'cours', 'annee_academique_id' => $this->annee->id,
            'salle_ids' => [$this->salle->id], 'file' => UploadedFile::fake()->create('c.pdf', 100, 'application/pdf'),
        ])->assertCreated()->assertJsonPath('document.salle_ids', [$this->salle->id])->json('document.id');

        $this->par($this->etudiant)->getJson('/api/documents')->assertJsonCount(0);
        $this->postJson("/api/documents/$id/approve")->assertForbidden();
        $this->par($this->responsable)->postJson("/api/documents/$id/approve")->assertOk()->assertJsonPath('document.approved', true);

        $this->par($this->etudiant)->getJson('/api/documents')->assertJsonCount(1)->assertJsonPath('0.uploader.role.nom', 'enseignant');
        $this->get("/api/documents/download/$id")->assertOk();
        $this->par($etranger)->getJson('/api/documents')->assertJsonCount(0);
        $this->getJson("/api/documents/download/$id")->assertNotFound();
    }

    public function test_documents_for_teachers_stay_hidden_from_students(): void
    {
        Storage::fake('local');
        $id = $this->par($this->responsable)->postJson('/api/documents/enseignants', [
            'nom' => 'Consignes', 'type' => 'autre', 'annee_academique_id' => $this->annee->id,
            'file' => UploadedFile::fake()->create('c.pdf', 100, 'application/pdf'),
        ])->assertCreated()->json('document.id');

        $this->par($this->enseignant)->getJson('/api/getEnseignantDocuments')->assertJsonCount(1);
        $this->get("/api/documents/download/$id")->assertOk();
        $this->par($this->etudiant)->getJson('/api/documents')->assertJsonCount(0);
        $this->getJson("/api/documents/$id")->assertNotFound();
    }

    public function test_a_report_is_submitted_then_validated_once(): void
    {
        Storage::fake('local');
        $id = $this->par($this->etudiant)->postJson('/api/rapports-stage', [
            'titre' => 'Stage', 'matiere_id' => $this->matiere->id, 'file' => UploadedFile::fake()->create('r.pdf', 100, 'application/pdf'),
        ])->assertCreated()
            ->assertJsonPath('rapport.etudiant.nom', $this->etudiant->nom)
            ->assertJsonPath('rapport.matiere.nom', 'Réseaux')->json('rapport.id');

        $this->par($this->utilisateur('etudiant'))->getJson('/api/rapports-stage')->assertJsonCount(0);
        $this->par($this->responsable)->postJson("/api/rapports-stage/$id/valider", ['statut' => 'valide', 'commentaire' => 'Bien'])
            ->assertOk()->assertJsonPath('rapport.commentaire', 'Bien');
        $this->postJson("/api/rapports-stage/$id/valider", ['statut' => 'rejete'])->assertUnprocessable();
        $this->assertSame('valide', RapportStage::find($id)->statut);
    }

    public function test_a_report_file_is_only_served_to_those_who_may_read_it(): void
    {
        Storage::fake('local');
        $id = $this->par($this->etudiant)->postJson('/api/rapports-stage', [
            'titre' => 'Stage A/B', 'file' => UploadedFile::fake()->create('r.pdf', 100, 'application/pdf'),
        ])->json('rapport.id');

        $this->get("/api/rapports-stage/$id/download")->assertOk()->assertDownload('Stage A-B.pdf');
        $this->par($this->utilisateur('etudiant'))->getJson("/api/rapports-stage/$id/download")->assertNotFound();
        $this->par($this->responsable)->get("/api/rapports-stage/$id/download")->assertOk();
    }

    public function test_a_notification_is_kept_for_its_author(): void
    {
        $this->par($this->responsable)->postJson('/api/notifications', ['message' => 'Cours créé'])->assertCreated();
        $this->getJson('/api/notifications')->assertJsonCount(1)->assertJsonPath('0.is_read', false);
        $this->par($this->etudiant)->getJson('/api/notifications')->assertJsonCount(0);
    }

    // --- Aides

    private function par(Utilisateur $utilisateur): static
    {
        return $this->actingAs($utilisateur->fresh(), 'sanctum');
    }

    private function affecter(Utilisateur $etudiant)
    {
        return $this->par($this->responsable)->postJson("/api/salles-de-classe/{$this->salle->id}/affecter-etudiant", [
            'etudiant_id' => $etudiant->etudiant->id, 'annee_academique_id' => $this->annee->id,
        ]);
    }

    private function appel(): Appel
    {
        return Appel::create([
            'cours_id' => $this->cours->id, 'enseignant_id' => $this->cours->enseignant_id,
            'date_heure' => now(), 'etat' => 'brouillon',
        ]);
    }

    private function inscription(string $role, array $champs = []): array
    {
        return $champs + [
            'nom' => 'Nom', 'prenom' => 'Prénom', 'telephone' => '600000000', 'date_naissance' => '2000-01-01',
            'email' => 'nouveau@example.com', 'password' => 'motdepasse1', 'password_confirmation' => 'motdepasse1',
            'role_id' => Role::where('nom', $role)->value('id'), 'grade' => 'Assistant', 'specialite' => 'Info',
            'departement' => 'Info', 'code_invitation' => 'faux', 'annee_entree' => 2025,
            'filiere_id' => $this->filiere->id, 'annee_academique_id' => $this->annee->id,
        ];
    }

    private function utilisateur(string $role): Utilisateur
    {
        $utilisateur = Utilisateur::create([
            'nom' => ucfirst($role), 'prenom' => 'Test', 'telephone' => '600000000', 'date_naissance' => '1990-01-01',
            'role_id' => Role::where('nom', $role)->value('id'),
        ]);

        if ($role === 'etudiant') {
            Etudiant::create([
                'utilisateur_id' => $utilisateur->id, 'matricule' => 'IUT-' . $utilisateur->id, 'annee_entree' => 2025,
                'filiere_id' => $this->filiere->id, 'annee_academique_id' => $this->annee->id,
            ]);
        } else {
            Enseignant::create(['utilisateur_id' => $utilisateur->id, 'grade' => 'Assistant', 'specialite' => 'Info']);
        }

        return $utilisateur;
    }
}
