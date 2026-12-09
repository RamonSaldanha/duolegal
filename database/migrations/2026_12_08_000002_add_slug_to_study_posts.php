<?php

use App\Services\PublicStudyService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Endereço público das aulas (study_materials) e dos fichamentos (phase_fichamentos) na área de
 * estudos: /estudos/{lei}/{slug}. O slug não se repete entre as duas tabelas.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['study_materials', 'phase_fichamentos'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->string('slug')->nullable()->unique()->after('title');
            });
        }

        foreach (['study_materials', 'phase_fichamentos'] as $table) {
            DB::table($table)->whereNotNull('title')->orderBy('id')->get(['id', 'title'])->each(function ($row) use ($table) {
                DB::table($table)->where('id', $row->id)->update(['slug' => PublicStudyService::uniqueSlug($row->title)]);
            });
        }
    }

    public function down(): void
    {
        foreach (['study_materials', 'phase_fichamentos'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropUnique(['slug']);
                $blueprint->dropColumn('slug');
            });
        }
    }
};
