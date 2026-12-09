<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Um item classificado no sumário: artigo (o bloco caput, em legislation_segments), questão
 * (study_questions), aula (study_materials) ou fichamento (phase_fichamentos). Sem assunto,
 * o item foi revisado e não cabe em nenhum.
 */
class OutlineItem extends Model
{
    public const TYPE_ARTICLE = 'article';

    public const TYPE_QUESTION = 'question';

    public const TYPE_AULA = 'aula';

    public const TYPE_FICHAMENTO = 'fichamento';

    public const TYPES = [self::TYPE_ARTICLE, self::TYPE_QUESTION, self::TYPE_AULA, self::TYPE_FICHAMENTO];

    protected $fillable = ['outline_topic_id', 'legislation_id', 'item_type', 'item_id'];

    public function topic(): BelongsTo
    {
        return $this->belongsTo(OutlineTopic::class, 'outline_topic_id');
    }
}
