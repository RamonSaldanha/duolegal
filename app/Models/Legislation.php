<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Legislation extends Model
{
    use HasFactory;

    protected $fillable = [
        'uuid',
        'legal_reference_id',
        'title',
        'slug',
        'source_url',
        'raw_text',
        'status',
        'created_by',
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
            // Endereço público (/leis/{slug}); fica fixo mesmo se o título mudar depois
            $model->slug = $model->slug ?? static::uniqueSlug(Str::slug($model->title) ?: 'lei');
        });
    }

    /** O slug pedido, ou com -2, -3... se outra lei já o usa. */
    public static function uniqueSlug(string $base, ?int $ignoreId = null): string
    {
        $slug = $base;
        for ($n = 2; static::where('slug', $slug)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists(); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }

    public function segments(): HasMany
    {
        return $this->hasMany(LegislationSegment::class);
    }

    public function legalReference(): BelongsTo
    {
        return $this->belongsTo(LegalReference::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function disciplines(): BelongsToMany
    {
        return $this->belongsToMany(Discipline::class, 'discipline_legislation');
    }
}
