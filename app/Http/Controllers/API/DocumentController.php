<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Document;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class DocumentController extends Controller
{
    private const RELATIONS = ['uploader.role', 'anneeAcademique', 'matiere', 'salleDeClasse.filiere'];

    /** Responsable : tout. Enseignant : ses envois. Étudiant : les documents approuvés de ses classes. */
    public function index(Request $request)
    {
        $user = $request->user();
        $documents = Document::with(self::RELATIONS)->visiblePar($user);

        if ($user->hasRole('enseignant')) {
            $documents->where('uploader_id', $user->id);
        }

        return response()->json($documents->latest('id')->get());
    }

    public function store(Request $request)
    {
        return $this->enregistrer($request, 'documents', [
            'approved' => $request->user()->hasRole('responsable academique'),
        ]);
    }

    public function storeForEnseignants(Request $request)
    {
        if (!$request->user()->hasRole('responsable academique')) {
            return response()->json(['message' => 'Seuls les responsables académiques peuvent téléverser des documents pour les enseignants'], 403);
        }

        return $this->enregistrer($request, 'documents/enseignants', [
            'approved' => true,
            'restrict_to_role' => 'enseignant',
        ]);
    }

    private function enregistrer(Request $request, string $dossier, array $attributs)
    {
        $validator = Validator::make($request->all(), [
            'nom' => 'required|string|max:255',
            'type' => 'required|string|in:cours,rapport,autre',
            'file' => 'required|file|mimes:pdf,doc,docx|max:20480', // 20 Mo, comme deploy/php/uploads.ini
            'annee_academique_id' => 'required|exists:annees_academiques,id',
            'matiere_id' => 'nullable|exists:matieres,id',
            'salle_ids' => 'nullable|array',
            'salle_ids.*' => 'exists:salles_de_classe,id',
            'raison' => 'nullable|string|max:500',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $file = $request->file('file');
        $path = $file->store($dossier, 'public');
        if (!$path) {
            Log::error('Échec du stockage du fichier', ['dossier' => $dossier]);
            return response()->json(['error' => 'Échec du stockage du fichier'], 500);
        }

        $document = Document::create($attributs + [
            'nom' => $request->nom,
            'type' => $request->type,
            'extension' => strtolower($file->getClientOriginalExtension()),
            'url' => $path,
            'date_upload' => now()->toDateString(),
            'uploader_id' => $request->user()->id,
            'annee_academique_id' => $request->annee_academique_id,
            'matiere_id' => $request->matiere_id,
            'salle_ids' => $request->salle_ids,
            'raison' => $request->raison,
        ]);
        $document->salleDeClasse()->sync($request->salle_ids ?? []);

        return response()->json([
            'message' => 'Document téléversé',
            'document' => $document->load(self::RELATIONS),
        ], 201);
    }

    public function approve(Request $request, $id)
    {
        if (!$request->user()->hasRole('responsable academique')) {
            return response()->json(['message' => 'Non autorisé'], 403);
        }

        $document = Document::findOrFail($id);
        $document->update(['approved' => true]);

        return response()->json(['message' => 'Document approuvé', 'document' => $document->load(self::RELATIONS)]);
    }

    /** Documents mis à disposition des enseignants par les responsables académiques. */
    public function getEnseignantDocuments(Request $request)
    {
        if (!$request->user()->hasRole('enseignant')) {
            return response()->json(['message' => 'Seuls les enseignants peuvent accéder à ces documents'], 403);
        }

        $documents = Document::with(self::RELATIONS)->pourEnseignants()->latest('id')->get();

        return response()->json($documents->map(fn (Document $document) => $this->presenter($document)));
    }

    public function show(Request $request, $id)
    {
        $document = Document::with(self::RELATIONS)->visiblePar($request->user())->findOrFail($id);

        return response()->json($this->presenter($document));
    }

    public function download(Request $request, $id)
    {
        $document = Document::visiblePar($request->user())->findOrFail($id);

        if (!Storage::disk('public')->exists($document->url)) {
            return response()->json(['error' => 'Fichier non trouvé'], 404);
        }

        // Un « / » dans le nom ferait échouer l'en-tête de téléchargement.
        $nom = str_replace(['/', '\\'], '-', $document->nom);

        return Storage::disk('public')->download($document->url, $nom . '.' . $document->extension);
    }

    private function presenter(Document $document): array
    {
        return [
            'id' => $document->id,
            'nom' => $document->nom,
            'type' => $document->type,
            'extension' => $document->extension,
            'url' => $document->url,
            'date_upload' => $document->date_upload,
            'uploader' => [
                'id' => $document->uploader->id,
                'nom' => $document->uploader->nom,
                'prenom' => $document->uploader->prenom,
                'role' => $document->uploader->role->nom,
            ],
            'annee_academique' => $document->anneeAcademique?->only(['id', 'annee']),
            'matiere' => $document->matiere?->only(['id', 'nom', 'code']),
            'salle_de_classes' => $document->salleDeClasse->map(fn ($salle) => [
                'id' => $salle->id,
                'nom' => $salle->nom,
                'filiere' => $salle->filiere->nom ?? 'N/A',
            ]),
            'raison' => $document->raison,
            'approved' => $document->approved,
            'restrict_to_role' => $document->restrict_to_role,
        ];
    }
}
