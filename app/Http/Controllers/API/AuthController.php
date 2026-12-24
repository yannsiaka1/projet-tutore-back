<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

use App\Models\Utilisateur;
use App\Models\Connexion;
use App\Models\Role;
use App\Models\Filiere;
use App\Models\AnneeAcademique;
use App\Models\Etudiant;
use App\Models\Enseignant;
use App\Models\ResponsableAcademique;
use App\Mail\CodeSecuriteMail;

class AuthController extends Controller
{

    /** Listes nécessaires au formulaire d'inscription, donc avant toute connexion. */
    public function optionsInscription()
    {
        return response()->json([
            'filieres' => Filiere::orderBy('nom')->get(['id', 'nom', 'niveau']),
            'annees_academiques' => AnneeAcademique::orderByDesc('date_debut')->get(['id', 'annee']),
        ]);
    }

    public function register(Request $request)
    {
        // Une même adresse ne doit pas créer deux comptes selon la casse.
        $request->merge(['email' => strtolower(trim((string) $request->email))]);

        // Récupération du rôle
        $role = Role::find($request->role_id);
        if (!$role) {
            return response()->json(['message' => 'Rôle invalide.'], 422);
        }

        // Règles de validation de base
        $rules = [
            'nom' => 'required|string|max:255',
            'prenom' => 'required|string|max:255',
            'telephone' => 'required|string|max:20',
            'date_naissance' => 'required|date|before:today',
            'email' => 'required|email',
            'password' => 'required|string|min:8|confirmed',
            'role_id' => 'required|exists:roles,id',
        ];

        // Ajout des règles spécifiques selon le rôle
        switch (strtolower($role->nom)) {
            case 'etudiant':
                $rules = array_merge($rules, [
                    'filiere_id' => 'required|exists:filieres,id',
                    'annee_entree' => 'required|integer|between:2000,' . (now()->year + 1),
                    'annee_academique_id' => 'required|exists:annees_academiques,id',
                    'statut_diplomation' => 'nullable|string',
                ]);
                break;

            case 'enseignant':
                $rules = array_merge($rules, [
                    'grade' => 'required|string',
                    'specialite' => 'required|string',
                ]);
                break;

            case 'responsable academique':
                $rules = array_merge($rules, [
                    'grade' => 'required|string',
                    'specialite' => 'required|string',
                    'departement' => 'required|string',
                    'code_invitation' => 'required|string',
                ]);
                break;
        }

        // Validation des données
        $validator = Validator::make($request->all(), $rules, [
            'password.confirmed' => 'Les deux mots de passe sont différents.',
            'password.min' => 'Le mot de passe doit contenir au moins 8 caractères.',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        // La base distingue les majuscules, pas la connexion : « Jean@… » et « jean@… » sont le même compte.
        if ($this->connexionPourEmail($request->email)) {
            return response()->json(['errors' => ['email' => ['Un compte existe déjà avec cet e-mail.']]], 422);
        }

        // Ce rôle administre toute l'application : il ne s'obtient pas librement.
        if ($role->nom === 'responsable academique') {
            $codeAttendu = (string) config('app.code_invitation_responsable');
            if (RateLimiter::tooManyAttempts('code-invitation', 10)) {
                return response()->json(['message' => 'Trop de codes erronés, réessayez dans quelques minutes.'], 429);
            }
            if ($codeAttendu === '' || !hash_equals($codeAttendu, $request->code_invitation)) {
                RateLimiter::hit('code-invitation', 600);
                return response()->json(['errors' => ['code_invitation' => ['Code d\'invitation invalide.']]], 422);
            }
        }

        // Le compte n'est gardé que si l'e-mail part : sans le code, il serait inutilisable.
        try {
            DB::transaction(fn () => $this->creerCompte($request, $role));
        } catch (TransportExceptionInterface $e) {
            Log::error('Envoi du code de sécurité impossible', ['message' => $e->getMessage()]);
            return response()->json(['message' => 'Impossible d\'envoyer le code de sécurité. Réessayez dans quelques minutes.'], 503);
        }

        return response()->json([
            'message' => 'Inscription réussie. Vérifiez votre email pour le code de sécurité.'
        ], 201);
    }

    private function creerCompte(Request $request, Role $role): void
    {
        $utilisateur = Utilisateur::create([
            'nom' => $request->nom,
            'prenom' => $request->prenom,
            'telephone' => $request->telephone,
            'date_naissance' => $request->date_naissance,
            'role_id' => $request->role_id,
        ]);

        // Génération du code de sécurité
        $code = Str::upper(Str::random(6));

        // Création des identifiants de connexion
        $connexion = Connexion::create([
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'code_securite' => $code,
            'utilisateur_id' => $utilisateur->id,
        ]);

        // Création des entités liées selon le rôle
        switch (strtolower($role->nom)) {
            case 'etudiant':
                $matricule = $this->generateMatricule($request->annee_entree);
                Etudiant::create([
                    'utilisateur_id' => $utilisateur->id,
                    'matricule' => $matricule,
                    'filiere_id' => $request->filiere_id,
                    'annee_entree' => $request->annee_entree,
                    'annee_academique_id' => $request->annee_academique_id,
                    'statut_diplomation' => $request->statut_diplomation,
                ]);
                break;

            case 'enseignant':
                Enseignant::create([
                    'utilisateur_id' => $utilisateur->id,
                    'grade' => $request->grade,
                    'specialite' => $request->specialite,
                ]);
                break;

            case 'responsable academique':
                $enseignant = Enseignant::create([
                    'utilisateur_id' => $utilisateur->id,
                    'grade' => $request->grade,
                    'specialite' => $request->specialite,
                ]);

                ResponsableAcademique::create([
                    'enseignant_id' => $enseignant->id,
                    'departement' => $request->departement,
                ]);
                break;
        }

        // Envoi du mail avec le code de sécurité
        Mail::to($connexion->email)->send(new CodeSecuriteMail($utilisateur, $code));
    }

    private function connexionPourEmail(string $email): ?Connexion
    {
        return Connexion::whereRaw('LOWER(email) = ?', [strtolower(trim($email))])->first();
    }

    private function generateMatricule($anneeEntree)
    {
        // Compter le nombre d'étudiants pour l'année d'entrée
        $count = Etudiant::where('annee_entree', $anneeEntree)->count() + 1;
        // Générer le matricule au format IUT-YYYY-NNN
        $matricule = sprintf('IUT-%d-%03d', $anneeEntree, $count);
        // Vérifier l'unicité
        while (Etudiant::where('matricule', $matricule)->exists()) {
            $count++;
            $matricule = sprintf('IUT-%d-%03d', $anneeEntree, $count);
        }
        return $matricule;
    }

    /**
     * Connexion avec email, mot de passe et code de sécurité
     */


    public function login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
            'password' => 'required|string',
            'code_securite' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $connexion = $this->connexionPourEmail($request->email);
        if (!$connexion || !Hash::check($request->password, $connexion->password) || $connexion->code_securite !== Str::upper(trim($request->code_securite))) {
            return response()->json(['message' => 'Identifiants invalides'], 401);
        }

        $utilisateur = $connexion->utilisateur; // Charge l’utilisateur via la relation
        $token = $utilisateur->createToken('auth_token')->plainTextToken;

        return response()->json([
            'access_token' => $token,
            'redirect_url' => $this->dashboardPath($utilisateur->role->nom),
            'role' => $utilisateur->role->nom,
            'utilisateur' => $utilisateur->only(['id', 'nom', 'prenom']),
        ]);
    }

    /**
     * Page d'accueil du frontend pour chaque rôle
     */
    private function dashboardPath(string $role): string
    {
        return match (strtolower($role)) {
            'etudiant' => '/dashboard_etudiant',
            'enseignant' => '/dashboard_enseignant',
            'responsable academique' => '/dashboard_responsable',
            default => '/',
        };
    }

    /**
     * Déconnexion : révoque tous les tokens
     */
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Déconnexion réussie.']);
    }

    /**
     * Récupérer les informations de l’utilisateur connecté
     */
    public function infos(Request $request)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'Utilisateur non authentifié'], 401);
        }

        return response()->json([
            'id' => $user->id,
            'nom' => $user->nom,
            'prenom' => $user->prenom,
            'email' => $user->connexion->email,
            'role' => $user->role->nom,
        ]);
    }

}