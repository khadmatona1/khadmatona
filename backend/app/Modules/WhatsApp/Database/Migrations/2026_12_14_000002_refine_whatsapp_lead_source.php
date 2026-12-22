<?php

use App\Modules\WhatsApp\Domain\Support\LeadSource;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Second pass on the "direct" conversations: Meta's prefilled ad greeting
 * ("Bonjour ! Puis-je en savoir plus à ce sujet ?"...) now counts as Meta,
 * and a conversation our team started (first message outbound) is "team".
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('whatsapp_conversations')
            ->where(fn ($q) => $q->whereNull('lead_source')->orWhere('lead_source', 'direct'))
            ->orderBy('id')
            ->chunkById(200, function ($conversations) {
                foreach ($conversations as $conversation) {
                    $messages = DB::table('whatsapp_messages')
                        ->where('conversation_id', $conversation->id)
                        ->orderBy('id')
                        ->limit(30)
                        ->get(['direction', 'body', 'payload']);

                    $source = 'direct';
                    foreach ($messages->where('direction', 'inbound') as $message) {
                        $payload = is_string($message->payload) ? json_decode($message->payload, true) : null;
                        $referral = is_array($payload) && is_array($payload['referral'] ?? null) ? $payload['referral'] : null;
                        $found = LeadSource::detect($message->body, $referral);
                        if ($found !== 'direct') {
                            $source = $found;
                            break;
                        }
                    }

                    if ($source === 'direct' && $messages->first()?->direction === 'outbound') {
                        $source = 'team';
                    }

                    if ($source !== $conversation->lead_source) {
                        DB::table('whatsapp_conversations')->where('id', $conversation->id)->update(['lead_source' => $source]);
                    }
                }
            });
    }

    public function down(): void
    {
        // Data only: nothing to undo.
    }
};
