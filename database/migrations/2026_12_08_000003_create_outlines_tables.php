<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // O sumário do site, um só: uma árvore de assuntos com a disciplina na raiz, no modelo do
        // QConcursos (Direito Civil > 4. Contratos em Geral > 4.6 Contrato Aleatório...).
        // Cadastrada pelo agente, uma disciplina por vez. A disciplina nasce oculta (is_visible).
        Schema::create('outline_topics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('outline_topics')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->unsignedTinyInteger('depth');
            $table->string('number', 20)->nullable();
            $table->string('title', 300);
            // Nível de incidência: quantas questões o QConcursos (o site de fora) tem no assunto, copiado
            // da página dele. Não é contagem das questões deste site (study_questions).
            $table->unsignedInteger('incidence_level')->nullable();
            // Só na disciplina (a raiz)
            $table->string('source', 300)->nullable();
            $table->boolean('is_visible')->default(false);
            $table->string('skill_version', 30)->nullable();
            $table->timestamps();

            $table->index(['parent_id', 'position']);
        });

        // A classificação: cada artigo (o bloco caput), questão, aula ou fichamento revisado, com
        // um assunto por linha. Sem assunto (outline_topic_id nulo) = revisado, não cabe em nenhum.
        Schema::create('outline_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('outline_topic_id')->nullable()->constrained('outline_topics')->cascadeOnDelete();
            $table->foreignId('legislation_id')->constrained('legislations')->cascadeOnDelete();
            $table->string('item_type', 20);
            $table->unsignedBigInteger('item_id');
            $table->timestamps();

            $table->index(['legislation_id', 'item_type']);
            $table->index(['outline_topic_id', 'item_type']);
            $table->index(['item_type', 'item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outline_items');
        Schema::dropIfExists('outline_topics');
    }
};
