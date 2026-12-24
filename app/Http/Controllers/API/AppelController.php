<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Appel;
use App\Models\Cours;
use App\Models\Utilisateur;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class AppelController extends Controller
{
    private const RELATIONS = [
        'cours.matiere',
        'cours.enseignant.utilisateur',
        'cours.salle',
        'cours.semestre',
        'cours.anneeAcademique',
        'enseignant.utilisateur',
        'presences.etudiant.utilisateur',
    ];

    /** Responsable : tous les appels. Enseignant : les siens. */
    private function appelsVisibles(Utilisateur $user): Builder
    {
        return Appel::with(self::RELATIONS)
            ->when(
                !$user->hasRole('responsable academique'),
                fn ($query) => $query->where('enseignant_id', $user->enseignant?->id)
            )
            ->latest('date_heure');
    }

    public function index(Request $request)
    {
        return response()->json($this->appelsVisibles($request->user())->get());
    }

    public function appelsParCours(Request $request, $coursId)
    {
        return response()->json($this->appelsVisibles($request->user())->where('cours_id', $coursId)->get());
    }

    public function show(Request $request, $id)
    {
        return response()->json($this->appelsVisibles($request->user())->findOrFail($id));
    }

    /** Un appel naît toujours en brouillon : seul le responsable académique le valide. */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'cours_id' => 'required|exists:cours,id',
            'date_heure' => 'required|date',
            'commentaire' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $enseignantId = $request->user()->enseignant?->id;
        if (!$enseignantId || Cours::find($request->cours_id)->enseignant_id !== $enseignantId) {
            return response()->json(['message' => 'Vous n\'êtes pas l\'enseignant de ce cours'], 403);
        }

        $appel = Appel::create([
            'cours_id' => $request->cours_id,
            'enseignant_id' => $enseignantId,
            'date_heure' => $request->date_heure,
            'commentaire' => $request->commentaire,
            'etat' => 'brouillon',
        ]);

        return response()->json(['message' => 'Appel créé', 'appel' => $appel->load(self::RELATIONS)], 201);
    }

    public function update(Request $request, $id)
    {
        $appel = Appel::findOrFail($id);
        $validator = Validator::make($request->all(), [
            'date_heure' => 'required|date',
            'commentaire' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        if ($appel->enseignant_id !== $request->user()->enseignant?->id) {
            return response()->json(['message' => 'Non autorisé'], 403);
        }

        if ($appel->etat !== 'brouillon') {
            return response()->json(['message' => 'Un appel validé ne peut plus être modifié'], 422);
        }

        $appel->update($request->only(['date_heure', 'commentaire']));

        return response()->json(['message' => 'Appel mis à jour', 'appel' => $appel->load(self::RELATIONS)]);
    }

    public function valider(Request $request, $id)
    {
        if (!$request->user()->hasRole('responsable academique')) {
            return response()->json(['message' => 'Vous n\'êtes pas autorisé à valider cet appel'], 403);
        }

        $appel = Appel::findOrFail($id);
        if ($appel->etat !== 'brouillon') {
            return response()->json(['message' => 'Appel déjà validé ou verrouillé'], 422);
        }

        if ($appel->presences()->doesntExist()) {
            return response()->json(['message' => 'Aucune présence saisie : l\'appel ne peut pas être validé'], 422);
        }

        $appel->update(['etat' => 'valide']);

        return response()->json(['message' => 'Appel validé', 'appel' => $appel->load(self::RELATIONS)]);
    }
}
