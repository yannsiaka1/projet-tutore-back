<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Document extends Model
{
    protected $fillable = [
        'nom',
        'type',
        'extension',
        'url',
        'date_upload',
        'uploader_id',
        'annee_academique_id',
        'matiere_id',
        'salle_ids',
        'raison',
        'restrict_to_role',
        'approved',
    ];

    protected $casts = [
        'salle_ids' => 'array',
        'approved' => 'boolean',
    ];

    public function uploader()
    {
        return $this->belongsTo(Utilisateur::class, 'uploader_id');
    }

    public function anneeAcademique()
    {
        return $this->belongsTo(AnneeAcademique::class);
    }

    public function matiere()
    {
        return $this->belongsTo(Matiere::class);
    }

    public function salleDeClasse()
    {
        return $this->belongsToMany(SalleDeClasse::class, 'document_salle_de_classe', 'document_id', 'salle_de_classe_id');
    }

    /** Documents publiés par un responsable académique ou réservés aux enseignants. */
    public function scopePourEnseignants(Builder $query): void
    {
        $query->where(function (Builder $query) {
            $query->where('restrict_to_role', 'enseignant')
                ->orWhereHas('uploader.role', fn (Builder $role) => $role->where('nom', 'responsable academique'));
        });
    }

    public function scopeVisiblePar(Builder $query, Utilisateur $user): void
    {
        if ($user->hasRole('responsable academique')) {
            return;
        }

        $query->where(function (Builder $query) use ($user) {
            $query->where('uploader_id', $user->id);

            if ($user->hasRole('enseignant')) {
                $query->orWhere(fn (Builder $query) => $query->pourEnseignants());
                return;
            }

            // Étudiant : document approuvé, non réservé, sans classe précise ou destiné à une de ses classes.
            $query->orWhere(function (Builder $query) use ($user) {
                $query->where('approved', true)
                    ->where(fn (Builder $query) => $query->whereNull('restrict_to_role')->orWhere('restrict_to_role', 'etudiant'))
                    ->where(function (Builder $query) use ($user) {
                        $query->whereDoesntHave('salleDeClasse')
                            ->orWhereHas('salleDeClasse.etudiants', fn (Builder $etudiant) => $etudiant->where('etudiants.utilisateur_id', $user->id));
                    });
            });
        });
    }
}
