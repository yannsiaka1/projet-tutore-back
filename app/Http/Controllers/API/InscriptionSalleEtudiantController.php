<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\AnneeAcademique;
use App\Models\InscriptionSalleEtudiant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class InscriptionSalleEtudiantController extends Controller
{
    /** Étudiants d'une classe pour une année donnée, ou pour l'année en cours par défaut. */
    public function getStudentsBySalleAndAnnee(Request $request)
    {
        $validator = Validator::make($request->query(), [
            'salle_id' => 'required|exists:salles_de_classe,id',
            'annee_academique_id' => 'nullable|exists:annees_academiques,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $anneeId = $request->query('annee_academique_id') ?? AnneeAcademique::courante()?->id;
        if (!$anneeId) {
            return response()->json(['message' => 'Aucune année académique en cours'], 422);
        }

        $inscriptions = InscriptionSalleEtudiant::with('etudiant.utilisateur.connexion')
            ->where('salle_de_classe_id', $request->query('salle_id'))
            ->where('annee_academique_id', $anneeId)
            ->get();

        if ($inscriptions->isEmpty()) {
            return response()->json(['message' => 'Aucun étudiant inscrit dans cette salle pour cette année académique'], 404);
        }

        return response()->json($inscriptions->map(fn ($inscription) => [
            'id' => $inscription->etudiant->id,
            'nom' => $inscription->etudiant->utilisateur->nom,
            'prenom' => $inscription->etudiant->utilisateur->prenom,
            'email' => $inscription->etudiant->utilisateur->connexion?->email,
        ])->sortBy('nom')->values());
    }
}
