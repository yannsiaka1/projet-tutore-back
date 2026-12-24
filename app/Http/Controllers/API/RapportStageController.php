<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\RapportStage;
use App\Models\Utilisateur;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class RapportStageController extends Controller
{
    private const RELATIONS = ['etudiant.utilisateur', 'etudiant.anneeAcademique', 'matiere'];

    public function index(Request $request)
    {
        $rapports = $this->rapportsVisibles($request->user())->with(self::RELATIONS)->latest('id')->get();

        return response()->json($rapports->map(fn (RapportStage $rapport) => $this->presenter($rapport)));
    }

    public function download(Request $request, $id)
    {
        $rapport = $this->rapportsVisibles($request->user())->findOrFail($id);

        if (!$rapport->file || !Storage::disk('local')->exists($rapport->file)) {
            return response()->json(['message' => 'Fichier non trouvé'], 404);
        }

        $nom = str_replace(['/', '\\'], '-', $rapport->titre);

        return Storage::disk('local')->download($rapport->file, $nom . '.' . pathinfo($rapport->file, PATHINFO_EXTENSION));
    }

    /** Responsable : tous les rapports. Étudiant : les siens. Enseignant : ceux de ses classes. */
    private function rapportsVisibles(Utilisateur $user): Builder
    {
        $rapports = RapportStage::query();

        if ($user->hasRole('etudiant')) {
            $rapports->where('etudiant_id', $user->etudiant?->id);
        } elseif (!$user->hasRole('responsable academique')) {
            $rapports->whereHas('etudiant.salles.enseignants', function ($query) use ($user) {
                $query->where('enseignants.id', $user->enseignant?->id);
            });
        }

        return $rapports;
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'titre' => 'required|string|max:255',
            'matiere_id' => 'nullable|exists:matieres,id',
            'file' => 'nullable|file|mimes:pdf,doc,docx|max:10240', // 10 Mo
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $user = $request->user();
        if (!$user->hasRole('etudiant') || !$user->etudiant) {
            return response()->json(['message' => 'Non autorisé'], 403);
        }

        $rapport = RapportStage::create([
            'etudiant_id' => $user->etudiant->id,
            'file' => $request->file('file')?->store('rapports', 'local'),
            'titre' => $request->titre,
            'statut' => 'soumis',
            'date_soumission' => now()->toDateString(),
            'matiere_id' => $request->matiere_id,
        ]);

        return response()->json([
            'message' => 'Rapport soumis',
            'rapport' => $this->presenter($rapport->load(self::RELATIONS)),
        ], 201);
    }

    public function valider(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'statut' => 'required|in:valide,rejete',
            'commentaire' => 'nullable|string|max:500',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        if (!$request->user()->hasRole('responsable academique')) {
            return response()->json(['message' => 'Non autorisé'], 403);
        }

        $rapport = RapportStage::with(self::RELATIONS)->findOrFail($id);
        if ($rapport->statut !== 'soumis') {
            return response()->json(['message' => 'Ce rapport a déjà été traité'], 422);
        }

        $rapport->update($request->only(['statut', 'commentaire']));

        return response()->json(['message' => 'Rapport mis à jour', 'rapport' => $this->presenter($rapport)]);
    }

    private function presenter(RapportStage $rapport): array
    {
        $etudiant = $rapport->etudiant;

        return [
            'id' => $rapport->id,
            'titre' => $rapport->titre,
            'statut' => $rapport->statut,
            'commentaire' => $rapport->commentaire,
            'date_soumission' => $rapport->date_soumission,
            'file' => $rapport->file,
            'etudiant' => [
                'id' => $etudiant->id,
                'nom' => $etudiant->utilisateur->nom,
                'prenom' => $etudiant->utilisateur->prenom,
            ],
            'matiere' => $rapport->matiere?->only(['id', 'nom']),
            'annee_academique' => $etudiant->anneeAcademique?->only(['id', 'annee']),
        ];
    }
}
