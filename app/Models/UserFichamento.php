<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Um fichamento feito: as 2 anotações do aluno, gravadas juntas no fim. */
class UserFichamento extends Model
{
    protected $fillable = ['user_id', 'phase_fichamento_id', 'note_1', 'note_2', 'completed_at'];

    protected $casts = ['completed_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function fichamento(): BelongsTo
    {
        return $this->belongsTo(PhaseFichamento::class, 'phase_fichamento_id');
    }
}
