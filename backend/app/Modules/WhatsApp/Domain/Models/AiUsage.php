<?php

namespace App\Modules\WhatsApp\Domain\Models;

use Illuminate\Database\Eloquent\Model;

/** One paid AI call (Claude turn or voice-note transcription) and its estimated cost. */
class AiUsage extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'whatsapp_ai_usage';

    protected $fillable = ['conversation_id', 'brand', 'kind', 'model', 'input_tokens', 'output_tokens', 'cache_read_tokens', 'cache_write_tokens', 'seconds', 'cost_micro_usd'];

    protected function casts(): array
    {
        return ['cost_micro_usd' => 'integer', 'created_at' => 'datetime'];
    }
}
