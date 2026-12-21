<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Quantités à 3 décimales (ex. 0,125 jour) sur les lignes de facture.
        Schema::table('detail_factures', function (Blueprint $table) {
            $table->decimal('quantite', 15, 3)->default(1)->change();
        });
    }

    public function down(): void
    {
        Schema::table('detail_factures', function (Blueprint $table) {
            $table->decimal('quantite', 15, 2)->default(1)->change();
        });
    }
};
