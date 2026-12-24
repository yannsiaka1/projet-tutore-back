<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use App\Models\Cours;
use App\Models\InscriptionSalleEtudiant;
use App\Models\Semestre;
use App\Models\InscriptionCours;

class CoursController extends Controller
{
    private const RELATIONS = ['matiere', 'enseignant.utilisateur', 'salle', 'semestre', 'anneeAcademique'];

    public function index()
    {
        $cours = Cours::with(self::RELATIONS)->get();
        return response()->json($cours);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'matiere_id' => 'required|exists:matieres,id',
            'enseignant_id' => 'required|exists:enseignants,id',
            'salle_id' => 'required|exists:salles_de_classe,id',
            'semestre_id' => 'required|exists:semestres,id',
            'annee_academique_id' => 'required|exists:annees_academiques,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $user = $request->user();
        if (!$user->hasRole('responsable academique')) {
            return response()->json(['message' => 'Non autorisé'], 403);
        }

        if (Semestre::find($request->semestre_id)->annee_academique_id !== (int) $request->annee_academique_id) {
            return response()->json(['message' => 'Ce semestre n\'appartient pas à l\'année académique choisie'], 422);
        }

        $cours = Cours::create($request->all());
        return response()->json(['message' => 'Cours créé', 'cours' => $cours->load(self::RELATIONS)], 201);
    }

    public function show($id)
    {
        $cours = Cours::with(self::RELATIONS)->findOrFail($id);
        return response()->json($cours);
    }

    public function update(Request $request, $id)
    {
        $cours = Cours::findOrFail($id);
        $validator = Validator::make($request->all(), [
            'matiere_id' => 'required|exists:matieres,id',
            'enseignant_id' => 'required|exists:enseignants,id',
            'salle_id' => 'required|exists:salles_de_classe,id',
            'semestre_id' => 'required|exists:semestres,id',
            'annee_academique_id' => 'required|exists:annees_academiques,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $user = $request->user();
        if (!$user->hasRole('responsable academique')) {
            return response()->json(['message' => 'Non autorisé'], 403);
        }

        if (Semestre::find($request->semestre_id)->annee_academique_id !== (int) $request->annee_academique_id) {
            return response()->json(['message' => 'Ce semestre n\'appartient pas à l\'année académique choisie'], 422);
        }

        $cours->update($request->all());
        return response()->json(['message' => 'Cours mis à jour', 'cours' => $cours->load(self::RELATIONS)]);
    }

    public function destroy($id)
    {
        $cours = Cours::findOrFail($id);
        $user = request()->user();

        if (!$user->hasRole('responsable academique')) {
            return response()->json(['message' => 'Non autorisé'], 403);
        }

        if ($cours->appels()->exists()) {
            return response()->json(['message' => 'Impossible de supprimer : des appels ont été faits pour ce cours'], 409);
        }

        $cours->delete();
        return response()->json(['message' => 'Cours supprimé']);
    }

    /** Un étudiant suit les cours des classes où il est affecté, pour la même année académique. */
    public function etudiantCours(Request $request)
    {
        $user = $request->user();

        if (!$user->hasRole('etudiant')) {
            return response()->json(['message' => 'Non autorisé'], 403);
        }

        $inscriptions = InscriptionSalleEtudiant::where('etudiant_id', $user->etudiant?->id)
            ->whereColumn('salle_de_classe_id', 'cours.salle_id')
            ->whereColumn('annee_academique_id', 'cours.annee_academique_id');
        $cours = Cours::with(self::RELATIONS)->whereExists($inscriptions)->get();

        return response()->json($cours);
    }
}
