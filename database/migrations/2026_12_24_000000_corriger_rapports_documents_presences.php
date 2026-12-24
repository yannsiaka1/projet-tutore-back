<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rapports_stage', function (Blueprint $table) {
            $table->text('commentaire')->nullable();
            $table->foreignId('matiere_id')->nullable()->constrained('matieres')->nullOnDelete();
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->boolean('approved')->default(false);
        });
        // Les documents déjà en ligne étaient visibles de tous : ils le restent.
        DB::table('documents')->update(['approved' => true]);

        // Un étudiant n'a qu'une présence par appel : on garde la dernière saisie.
        DB::table('presences')
            ->whereNotIn('id', DB::table('presences')->selectRaw('MAX(id)')->groupBy('appel_id', 'etudiant_id'))
            ->delete();
        Schema::table('presences', function (Blueprint $table) {
            $table->unique(['appel_id', 'etudiant_id']);
        });
    }

    public function down(): void
    {
        Schema::table('presences', function (Blueprint $table) {
            $table->dropUnique(['appel_id', 'etudiant_id']);
        });
        Schema::table('documents', function (Blueprint $table) {
            $table->dropColumn('approved');
        });
        Schema::table('rapports_stage', function (Blueprint $table) {
            $table->dropConstrainedForeignId('matiere_id');
            $table->dropColumn('commentaire');
        });
    }
};
