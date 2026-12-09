<?php

use App\Models\Legislation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Endereço público de cada lei (/leis/{slug}).
 *
 * As leis que já existiam no sistema antigo (legal_references) herdam o slug de lá, para as
 * páginas que o Google já conhece continuarem no mesmo endereço.
 */
return new class extends Migration
{
    /** Str::slug do título => slug antigo (legal_references.slug), ou um mais claro que a sigla */
    private const LEGACY = [
        'constituicao-federal-de-1988' => 'constituicao-federal-1988',
        'lei-de-introducao-as-normas-do-direito-brasileiro' => 'lei-introducao-normas-direito-brasileiro',
        'codigo-de-processo-penal' => 'codigo-processo-penal',
        'codigo-penal' => 'codigo-penal',
        'codigo-de-defesa-do-consumidor' => 'codigo-defesa-consumidor',
        'lei-de-improbidade-administrativa' => 'lei-improbidade-administrativa',
        'codigo-civil-2002' => 'codigo-civil-2002',
        'lei-de-execucoes-penais' => 'lei-execucao-penal',
        'codigo-de-processo-civil' => 'codigo-processo-civil-cpc',
        'consolidacao-das-leis-do-trabalho' => 'consolidacao-das-leis-trabalho',
        'eca' => 'estatuto-da-crianca-e-do-adolescente',
    ];

    public function up(): void
    {
        Schema::table('legislations', function (Blueprint $table) {
            $table->string('slug')->nullable()->unique()->after('title');
        });

        DB::table('legislations')->orderBy('id')->get(['id', 'title'])->each(function ($row) {
            $base = Str::slug($row->title);
            DB::table('legislations')->where('id', $row->id)->update([
                'slug' => Legislation::uniqueSlug(self::LEGACY[$base] ?? $base, $row->id),
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('legislations', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->dropColumn('slug');
        });
    }
};
