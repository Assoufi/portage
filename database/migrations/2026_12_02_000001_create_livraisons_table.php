<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Une clé étrangère exige que la table référencée soit en InnoDB.
        $engine = DB::selectOne(
            'SELECT ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            ['factures']
        )?->engine;

        if ($engine && strcasecmp($engine, 'InnoDB') !== 0) {
            DB::statement('ALTER TABLE `factures` ENGINE=InnoDB');
        }

        Schema::create('livraisons', function (Blueprint $table) {
            $table->id();
            // Un bon de livraison est rattaché à une seule facture (relation 1:1).
            $table->foreignId('facture_id')
                ->unique()
                ->constrained('factures')
                ->onDelete('restrict')
                ->onUpdate('cascade');
            $table->string('numero_bl', 50)->unique();
            $table->date('date_bl');
            $table->boolean('statut')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index('date_bl');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('livraisons');
    }
};
