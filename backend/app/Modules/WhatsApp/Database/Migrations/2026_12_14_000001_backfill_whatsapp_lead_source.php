<?php

use App\Modules\WhatsApp\Domain\Support\LeadSource;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Gives every existing conversation its lead source (Meta ad, Google, TikTok,
 * site or direct) from its inbound messages: an ad referral, or the
 * "REF: XX" tag of our tracking links. Conversations the lead bot already
 * tagged keep their source unless it was "direct" and a better one is found.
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
                    $source = 'direct';

                    $messages = DB::table('whatsapp_messages')
                        ->where('conversation_id', $conversation->id)
                        ->where('direction', 'inbound')
                        ->orderBy('id')
                        ->limit(20)
                        ->get(['body', 'payload']);

                    foreach ($messages as $message) {
                        $payload = is_string($message->payload) ? json_decode($message->payload, true) : null;
                        $referral = is_array($payload) && is_array($payload['referral'] ?? null) ? $payload['referral'] : null;
                        $found = LeadSource::detect($message->body, $referral);
                        if ($found !== 'direct') {
                            $source = $found;
                            break;
                        }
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
