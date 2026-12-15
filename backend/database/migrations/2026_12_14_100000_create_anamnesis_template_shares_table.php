<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('anamnesis_template_shares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('anamnesis_template_id')->constrained()->onDelete('cascade');
            $table->foreignId('trainer_id')->constrained('users')->onDelete('cascade');
            $table->timestamps();

            // Laravel's default auto-generated index name
            // ("anamnesis_template_shares_anamnesis_template_id_trainer_id_unique")
            // exceeds MySQL's 64-character identifier limit (errors with
            // "Identifier name ... is too long" on MySQL, though it is
            // accepted on Postgres). Explicit short name keeps the
            // migration MySQL- and Postgres-compatible (CLAUDE.md 4.2).
            $table->unique(
                ['anamnesis_template_id', 'trainer_id'],
                'anamnesis_template_shares_template_trainer_unique'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('anamnesis_template_shares');
    }
};
