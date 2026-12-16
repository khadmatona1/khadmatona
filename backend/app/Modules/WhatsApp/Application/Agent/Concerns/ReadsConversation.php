<?php

namespace App\Modules\WhatsApp\Application\Agent\Concerns;

use App\Modules\WhatsApp\Domain\Enums\MessageDirection;
use App\Modules\WhatsApp\Domain\Enums\MessageSenderType;
use App\Modules\WhatsApp\Domain\Models\Conversation;
use App\Modules\WhatsApp\Domain\Models\Message;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * How an AI agent reads a WhatsApp conversation: the customer's unread
 * messages, voice notes transcribed, photos attached, the whole chat as
 * alternating turns. Used by AiAgent (Khadmatona) and ShopAgent (Fertiman...).
 * The using class has $speech, $gateway, $budget (hasRoom, recordTranscription)
 * and the HISTORY, IMAGE_TYPES, MAX_IMAGE_BYTES constants.
 */
trait ReadsConversation
{
    /**
     * The customer's messages the agent has not read yet: after the last one
     * it read (so a message sent while it was writing is not lost), or, on a
     * chat it just joined, after our last reply. A team message resets it.
     *
     * @return Collection<int, Message>
     */
    protected function pendingInbound(Conversation $conversation): Collection
    {
        $outbound = fn () => $conversation->messages()->where('direction', MessageDirection::Outbound->value);
        $since = $conversation->ai_last_inbound_id !== null
            ? max((int) $conversation->ai_last_inbound_id, (int) $outbound()->where('sender_type', '!=', MessageSenderType::Ai->value)->max('id'))
            : (int) $outbound()->max('id');

        return $conversation->messages()
            ->where('direction', MessageDirection::Inbound->value)
            ->where('id', '>', $since)
            ->orderBy('id')->get();
    }

    /** Voice notes to text (stored on the message, so the CRM shows it too). @param  Collection<int, Message>  $pending */
    protected function transcribe(Conversation $conversation, Collection $pending): void
    {
        foreach ($pending as $message) {
            if ($message->type !== 'audio' || isset($message->payload['transcript']) || isset($message->payload['transcript_failed'])) {
                continue;
            }

            $result = null;
            if ($this->speech->isConfigured() && $message->mediaId() && $this->budget->hasRoom()) {
                try {
                    $file = $this->gateway->using($conversation->business_phone_number_id)->downloadMedia((string) $message->mediaId());
                    $result = $this->speech->transcribe($file['content'], (string) ($message->payload['mime_type'] ?? $file['mime']));
                } catch (Throwable $e) {
                    Log::warning('whatsapp.ai_agent.voice_download_failed', ['message_id' => $message->id, 'error' => $e->getMessage()]);
                }
            }

            $payload = $message->payload ?? [];
            if ($result !== null) {
                $this->budget->recordTranscription($conversation->id, $result['seconds']);
                $payload['transcript'] = $result['text'];
            } else {
                $payload['transcript_failed'] = true;
            }
            $message->forceFill(['payload' => $payload])->save();
        }
    }

    /**
     * The conversation as alternating user/assistant turns; the customer's
     * new photos are attached to the last turn.
     *
     * @param  Collection<int, Message>  $pending
     * @return list<array<string, mixed>>
     */
    protected function history(Conversation $conversation, Collection $pending): array
    {
        $pendingIds = $pending->pluck('id')->all();
        // The new messages go last, even if one arrived while we were sending a reply.
        $recent = $conversation->messages()->whereNotIn('id', $pendingIds)->orderByDesc('id')->limit(self::HISTORY)->get()->reverse()->values()
            ->concat($pending);

        $turns = [];
        foreach ($recent as $message) {
            $role = $message->direction === MessageDirection::Inbound ? 'user' : 'assistant';
            $blocks = [['type' => 'text', 'text' => $this->describe($message)]];

            if ($role === 'user' && $message->type === 'image' && in_array($message->id, $pendingIds, true)) {
                $image = $this->image($conversation, $message);
                if ($image !== null) {
                    $blocks[] = $image;
                }
            }

            $last = array_key_last($turns);
            if ($last !== null && $turns[$last]['role'] === $role) {
                $turns[$last]['content'] = [...$turns[$last]['content'], ...$blocks];
            } else {
                $turns[] = ['role' => $role, 'content' => $blocks];
            }
        }

        // The conversation must start with the customer and end with them.
        while ($turns !== [] && $turns[0]['role'] !== 'user') {
            array_shift($turns);
        }
        if ($turns === [] || end($turns)['role'] !== 'user') {
            return [];
        }

        $now = now((string) config('services.whatsapp.lead_bot.timezone', '+01:00'));
        $turns[array_key_last($turns)]['content'][] = ['type' => 'text', 'text' => '[Now in Marrakech: '.$now->format('l Y-m-d H:i').'. Customer name on WhatsApp: '.($conversation->contact_name ?: 'unknown').']'];

        return $turns;
    }

    protected function describe(Message $message): string
    {
        $body = trim((string) $message->body);
        $outbound = $message->direction === MessageDirection::Outbound;

        return match ($message->type) {
            'text', 'button', 'interactive' => $body !== '' ? $body : '…',
            'audio' => $outbound
                ? '[voice reply] '.$body
                : (isset($message->payload['transcript'])
                ? '[🎤] '.$message->payload['transcript']
                : '[🎤 voice note that could not be transcribed: ask them kindly to write, or offer a call]'),
            'image' => ($outbound ? '[photo sent] ' : '[📷 photo] ').$body,
            'video' => ($outbound ? '[video sent] ' : '[🎥 video, you cannot watch it] ').$body,
            'document' => '[📄 document '.($message->payload['filename'] ?? '').'] '.$body,
            'location' => '[📍 location] '.$body,
            'template' => '[template message] '.$body,
            default => $body !== '' ? $body : '['.$message->type.']',
        };
    }

    /** @return array<string, mixed>|null */
    protected function image(Conversation $conversation, Message $message): ?array
    {
        if (! $message->mediaId()) {
            return null;
        }

        try {
            $file = $this->gateway->using($conversation->business_phone_number_id)->downloadMedia((string) $message->mediaId());
        } catch (Throwable $e) {
            Log::warning('whatsapp.ai_agent.image_download_failed', ['message_id' => $message->id, 'error' => $e->getMessage()]);

            return null;
        }

        $mime = strtolower(trim(explode(';', $file['mime'])[0]));
        if (! in_array($mime, self::IMAGE_TYPES, true) || strlen($file['content']) > self::MAX_IMAGE_BYTES) {
            return null;
        }

        return ['type' => 'image', 'source' => ['type' => 'base64', 'mediaType' => $mime, 'data' => base64_encode($file['content'])]];
    }
}
