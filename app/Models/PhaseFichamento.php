<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * O fichamento de uma fase de lei seca: o resumo curto dos 10 blocos dela (publicado ou
 * rascunho), ou a fase pulada pelo agente. Ver FichamentoService.
 */
class PhaseFichamento extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_SKIPPED = 'skipped';

    protected $fillable = [
        'uuid',
        'legislation_id',
        'study_material_id',
        'first_block_id',
        'last_block_id',
        'block_ids',
        'content_hash',
        'title',
        'summary',
        'status',
        'skip_reason',
        'generated_by_model',
        'skill_version',
        'published_at',
    ];

    protected $casts = [
        'block_ids' => 'array',
        'published_at' => 'datetime',
    ];

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function ($model) {
            $model->uuid = $model->uuid ?? (string) Str::uuid();
        });

        // Endereço público (/estudos/{lei}/{slug}): nasce com o título e fica fixo depois
        static::saving(function ($model) {
            if (! $model->slug && $model->title) {
                $model->slug = \App\Services\PublicStudyService::uniqueSlug($model->title);
            }
        });
    }

    public function legislation(): BelongsTo
    {
        return $this->belongsTo(Legislation::class);
    }

    public function studyMaterial(): BelongsTo
    {
        return $this->belongsTo(StudyMaterial::class);
    }

    public function userFichamentos(): HasMany
    {
        return $this->hasMany(UserFichamento::class);
    }

    public function isSkipped(): bool
    {
        return $this->status === self::STATUS_SKIPPED;
    }

    /** @return array<int, int> */
    public function coveredBlockIds(): array
    {
        return array_map('intval', $this->block_ids ?? []);
    }
}
