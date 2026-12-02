<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Fichamento: o resumo curto de uma fase de lei seca (os 10 blocos dela, contados do início
     * da lei), escrito por um agente de IA, e as 2 anotações que cada aluno faz dele. Fica na
     * bolinha paralela da etapa (ver FichamentoService).
     */
    public function up(): void
    {
        Schema::create('phase_fichamentos', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('legislation_id')->constrained('legislations')->cascadeOnDelete();
            // A Aula do mesmo quadrado, quando existe (só para referência)
            $table->foreignId('study_material_id')->nullable()->constrained('study_materials')->nullOnDelete();
            $table->foreignId('first_block_id')->nullable()->constrained('legislation_segments')->nullOnDelete();
            $table->foreignId('last_block_id')->nullable()->constrained('legislation_segments')->nullOnDelete();
            $table->json('block_ids')->nullable();
            $table->string('content_hash', 64)->nullable();
            $table->string('title')->nullable();
            $table->text('summary')->nullable();
            $table->string('status', 20)->default('published');
            $table->string('skip_reason', 500)->nullable();
            $table->string('generated_by_model', 100)->nullable();
            $table->string('skill_version', 30)->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->index(['legislation_id', 'status']);
            $table->index('last_block_id');
        });

        Schema::create('user_fichamentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('phase_fichamento_id')->constrained('phase_fichamentos')->cascadeOnDelete();
            $table->text('note_1');
            $table->text('note_2');
            $table->timestamp('completed_at');
            $table->timestamps();

            $table->unique(['user_id', 'phase_fichamento_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_fichamentos');
        Schema::dropIfExists('phase_fichamentos');
    }
};
