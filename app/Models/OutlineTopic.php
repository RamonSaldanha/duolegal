<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Um assunto do sumário do site. Na raiz (sem pai) fica a disciplina ("Direito Civil"); abaixo,
 * os assuntos e subassuntos numerados, como no QConcursos ("4. Contratos em Geral", "4.6 Contrato
 * Aleatório e Contrato Preliminar"). A disciplina guarda a fonte e se está visível. Ver
 * OutlineService.
 */
class OutlineTopic extends Model
{
    protected $fillable = ['parent_id', 'position', 'depth', 'number', 'title', 'incidence_level', 'source', 'is_visible', 'skill_version'];

    protected $casts = ['position' => 'integer', 'depth' => 'integer', 'incidence_level' => 'integer', 'is_visible' => 'boolean'];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('position');
    }

    /** As disciplinas (a raiz da árvore). */
    public function scopeDisciplines(Builder $query): Builder
    {
        return $query->whereNull('parent_id')->orderBy('position');
    }

    /** "4. Contratos em Geral", "4.6 Contrato Aleatório" ou "Direito Civil". */
    public function label(): string
    {
        if ($this->number === null || $this->number === '') {
            return $this->title;
        }

        // "4. Contratos em Geral", mas "4.6 Contrato Aleatório"
        return str_contains($this->number, '.') ? "{$this->number} {$this->title}" : "{$this->number}. {$this->title}";
    }
}
