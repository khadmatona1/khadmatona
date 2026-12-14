<?php

namespace App\Modules\WhatsApp\Application;

use App\Models\User;
use App\Modules\WhatsApp\Domain\Contracts\ConversationRepositoryInterface;
use App\Modules\WhatsApp\Domain\Contracts\MessageRepositoryInterface;
use App\Modules\WhatsApp\Domain\Contracts\WhatsAppGateway;
use App\Modules\WhatsApp\Domain\Enums\MessageDirection;
use App\Modules\WhatsApp\Domain\Enums\MessageSenderType;
use App\Modules\WhatsApp\Domain\Enums\MessageStatus;
use App\Modules\WhatsApp\Domain\Exceptions\ConversationWindowClosedException;
use App\Modules\WhatsApp\Domain\Exceptions\WhatsAppNotConfiguredException;
use App\Modules\WhatsApp\Domain\Exceptions\WhatsAppRequestFailedException;
use App\Modules\WhatsApp\Domain\Models\Conversation;
use App\Modules\WhatsApp\Domain\Models\Message;
use Illuminate\Support\Str;

/**
 * The single place outbound messages are sent from - dashboard replies, the
 * template that opens a new thread, and AI auto-replies all go through here,
 * so every one is stored in the conversation history the same way.
 *
 * The message row is written BEFORE calling Meta (status `queued`) and then
 * updated, so a Meta failure still leaves a visible `failed` message with
 * the reason instead of silently vanishing from the history.
 */
class WhatsAppMessenger
{
    public function __construct(
        private readonly WhatsAppGateway $gateway,
        private readonly MessageRepositoryInterface $messages,
        private readonly ConversationRepositoryInterface $conversations,
    ) {}

    /**
     * Free-form text - only allowed within 24h of the customer's last message.
     *
     * @throws WhatsAppNotConfiguredException
     * @throws ConversationWindowClosedException
     * @throws WhatsAppRequestFailedException
     */
    public function sendText(Conversation $conversation, string $body, MessageSenderType $sender, ?User $user = null): Message
    {
        $this->ensureConfigured($conversation);

        if (! $conversation->isWindowOpen()) {
            throw ConversationWindowClosedException::make();
        }

        return $this->deliver(
            $conversation,
            ['type' => 'text', 'body' => $body, 'payload' => null],
            $sender,
            $user,
            fn () => $this->gatewayFor($conversation)->sendText($conversation->wa_id, $body),
        );
    }

    /**
     * An approved template - the only thing WhatsApp allows outside the 24h
     * window, and the only way to open a conversation with a customer.
     *
     * @param  array<int, string>  $params
     *
     * @throws WhatsAppNotConfiguredException
     * @throws WhatsAppRequestFailedException
     */
    public function sendTemplate(Conversation $conversation, string $name, string $language, array $params, MessageSenderType $sender, ?User $user = null): Message
    {
        $this->ensureConfigured($conversation);

        return $this->deliver(
            $conversation,
            [
                'type' => 'template',
                'body' => trim("[{$name}] ".implode(' | ', $params)),
                'payload' => ['name' => $name, 'language' => $language, 'params' => array_values($params)],
            ],
            $sender,
            $user,
            fn () => $this->gatewayFor($conversation)->sendTemplate($conversation->wa_id, $name, $language, $params),
        );
    }

    /**
     * A photo or video (public HTTPS link Meta downloads), optionally with a
     * caption - like free text, only within the 24h window.
     *
     * @param  'image'|'video'  $kind
     * @param  array<string, mixed>  $media  What the back-office needs to show it again (kind, source, ref, preview_url).
     *
     * @throws WhatsAppNotConfiguredException
     * @throws ConversationWindowClosedException
     * @throws WhatsAppRequestFailedException
     */
    public function sendMedia(Conversation $conversation, string $kind, string $link, ?string $caption, array $media, MessageSenderType $sender, ?User $user = null): Message
    {
        $this->ensureConfigured($conversation);

        if (! $conversation->isWindowOpen()) {
            throw ConversationWindowClosedException::make();
        }

        return $this->deliver(
            $conversation,
            [
                'type' => $kind,
                'body' => (string) ($caption ?? ''),
                'payload' => ['link' => $link, 'caption' => $caption, 'media' => $media],
            ],
            $sender,
            $user,
            fn () => $this->gatewayFor($conversation)->sendMedia($conversation->wa_id, $kind, $link, $caption),
        );
    }

    /**
     * Reply buttons or a list (the lead bot). Stored with a readable body -
     * the question plus its options - so the CRM thread shows what was asked.
     *
     * @param  array<string, mixed>  $interactive
     *
     * @throws WhatsAppNotConfiguredException
     * @throws ConversationWindowClosedException
     * @throws WhatsAppRequestFailedException
     */
    public function sendInteractive(Conversation $conversation, string $preview, array $interactive, MessageSenderType $sender): Message
    {
        $this->ensureConfigured($conversation);

        if (! $conversation->isWindowOpen()) {
            throw ConversationWindowClosedException::make();
        }

        return $this->deliver(
            $conversation,
            ['type' => 'interactive', 'body' => $preview, 'payload' => ['interactive' => $interactive]],
            $sender,
            null,
            fn () => $this->gatewayFor($conversation)->sendInteractive($conversation->wa_id, $interactive),
        );
    }

    /**
     * A file by public link (the bot's PDF) - only within the 24h window.
     *
     * @throws WhatsAppNotConfiguredException
     * @throws ConversationWindowClosedException
     * @throws WhatsAppRequestFailedException
     */
    public function sendDocument(Conversation $conversation, string $link, string $filename, ?string $caption, MessageSenderType $sender): Message
    {
        $this->ensureConfigured($conversation);

        if (! $conversation->isWindowOpen()) {
            throw ConversationWindowClosedException::make();
        }

        return $this->deliver(
            $conversation,
            ['type' => 'document', 'body' => trim('📄 '.$filename."\n".($caption ?? '')), 'payload' => ['link' => $link, 'filename' => $filename]],
            $sender,
            null,
            fn () => $this->gatewayFor($conversation)->sendDocument($conversation->wa_id, $link, $filename, $caption),
        );
    }

    /**
     * A voice note; $text is what it says (shown in the CRM thread).
     *
     * @throws WhatsAppNotConfiguredException
     * @throws ConversationWindowClosedException
     * @throws WhatsAppRequestFailedException
     */
    public function sendVoice(Conversation $conversation, string $link, string $text, MessageSenderType $sender): Message
    {
        $this->ensureConfigured($conversation);

        if (! $conversation->isWindowOpen()) {
            throw ConversationWindowClosedException::make();
        }

        return $this->deliver(
            $conversation,
            ['type' => 'audio', 'body' => $text, 'payload' => ['link' => $link, 'voice' => true, 'media' => ['kind' => 'audio']]],
            $sender,
            null,
            fn () => $this->gatewayFor($conversation)->sendVoice($conversation->wa_id, $link),
        );
    }

    /** Replies go out from the number the customer wrote to. */
    private function gatewayFor(Conversation $conversation): WhatsAppGateway
    {
        return $this->gateway->using($conversation->business_phone_number_id);
    }

    /**
     * @param  array{type: string, body: string, payload: ?array<string, mixed>}  $content
     * @param  callable(): array{id: string}  $send
     */
    private function deliver(Conversation $conversation, array $content, MessageSenderType $sender, ?User $user, callable $send): Message
    {
        /** @var Message $message */
        $message = $this->messages->create([
            'conversation_id' => $conversation->id,
            'direction' => MessageDirection::Outbound,
            'sender_type' => $sender,
            'sender_user_id' => $user?->id,
            'type' => $content['type'],
            'body' => $content['body'],
            'payload' => $content['payload'],
            'status' => MessageStatus::Queued,
            'occurred_at' => now(),
        ]);

        try {
            $result = $send();
        } catch (WhatsAppRequestFailedException $e) {
            $this->messages->update($message, [
                'status' => MessageStatus::Failed,
                'error_code' => $e->metaCode() !== null ? (string) $e->metaCode() : null,
                'error_message' => $e->getMessage(),
            ]);
            $this->touch($conversation, $content);

            throw $e;
        }

        $this->messages->update($message, [
            'wa_message_id' => $result['id'],
            'status' => MessageStatus::Sent,
            'sent_at' => now(),
        ]);
        $this->touch($conversation, $content);

        return $message->refresh();
    }

    /**
     * @param  array{type: string, body: string, payload: ?array<string, mixed>}  $content
     */
    private function touch(Conversation $conversation, array $content): void
    {
        $this->conversations->update($conversation, [
            'last_message_at' => now(),
            'last_message_preview' => Str::limit($content['body'] !== '' ? $content['body'] : '['.$content['type'].']', 100),
        ]);
    }

    private function ensureConfigured(Conversation $conversation): void
    {
        if (! $this->gatewayFor($conversation)->isConfigured()) {
            throw WhatsAppNotConfiguredException::make();
        }
    }
}
