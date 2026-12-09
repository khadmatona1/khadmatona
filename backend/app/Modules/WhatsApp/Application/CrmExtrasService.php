<?php

namespace App\Modules\WhatsApp\Application;

use App\Core\Notification\Notifications\WhatsAppUnanswered;
use App\Core\Support\Contracts\PropertyDirectory;
use App\Models\User;
use App\Modules\WhatsApp\Domain\Enums\CrmStatus;
use App\Modules\WhatsApp\Domain\Enums\MessageSenderType;
use App\Modules\WhatsApp\Domain\Models\BlacklistedNumber;
use App\Modules\WhatsApp\Domain\Models\Conversation;
use App\Modules\WhatsApp\Domain\Models\Message;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/** CRM extras: blacklist, property card, unanswered alerts, team stats, export. */
class CrmExtrasService
{
    /** A customer waiting longer than this gets the admins alerted. */
    public const UNANSWERED_MINUTES = 15;

    public function __construct(
        private readonly PropertyDirectory $properties,
        private readonly WhatsAppMessenger $messenger,
    ) {}

    public function block(Conversation $conversation, ?string $reason, User $user): void
    {
        BlacklistedNumber::updateOrCreate(['wa_id' => $conversation->wa_id], ['reason' => $reason, 'user_id' => $user->id]);
        Conversation::where('wa_id', $conversation->wa_id)->update(['blocked_at' => now()]);
    }

    public function unblock(string $waId): void
    {
        BlacklistedNumber::where('wa_id', $waId)->delete();
        Conversation::where('wa_id', $waId)->update(['blocked_at' => null]);
    }

    /**
     * Sends the property's photos (up to 3, the text as caption of the first)
     * then its title, price and link.
     *
     * @return array<int, Message>
     */
    public function sendPropertyCard(Conversation $conversation, int $propertyId, User $user): array
    {
        $listing = $this->properties->socialListing($propertyId);
        if ($listing === null) {
            throw ValidationException::withMessages(['property_id' => 'Bien introuvable.']);
        }

        $text = $this->propertyText($listing);
        $images = array_values(array_filter(
            array_slice($listing['image_urls'], 0, 3),
            fn ($url) => is_string($url) && str_starts_with($url, 'https://'),
        ));

        $sent = [];
        foreach ($images as $i => $url) {
            $sent[] = $this->messenger->sendMedia(
                $conversation, 'image', $url, $i === 0 ? $text : null,
                ['kind' => 'image', 'source' => 'url', 'ref' => $url, 'preview_url' => $url],
                MessageSenderType::Agent, $user,
            );
        }
        if ($images === []) {
            $sent[] = $this->messenger->sendText($conversation, $text, MessageSenderType::Agent, $user);
        }

        if ($conversation->property_id !== $propertyId) {
            $conversation->forceFill(['property_id' => $propertyId])->save();
        }

        return $sent;
    }

    /** @param  array<string, mixed>  $listing */
    public function propertyText(array $listing): string
    {
        $price = number_format(((int) $listing['price_cents']) / 100, 0, ',', ' ').' DH';
        if (($listing['transaction_type'] ?? null) === 'rental' && ! empty($listing['price_period'])) {
            $price .= match ($listing['price_period']) {
                'month', 'monthly' => ' / mois',
                'night', 'nightly' => ' / nuit',
                'week', 'weekly' => ' / semaine',
                default => '',
            };
        }
        $where = trim(implode(', ', array_filter([$listing['district'] ?? null, $listing['city'] ?? null])));
        $facts = array_filter([
            $listing['surface'] ? $listing['surface'].' m²' : null,
            $listing['bedrooms'] ? $listing['bedrooms'].' ch.' : null,
            $listing['bathrooms'] ? $listing['bathrooms'].' sdb' : null,
        ]);

        return trim(implode("\n", array_filter([
            '🏠 '.$listing['title'],
            $where !== '' ? '📍 '.$where : null,
            '💰 '.$price,
            $facts ? implode(' · ', $facts) : null,
            '👉 '.$listing['url'],
        ])));
    }

    /**
     * Customers waiting more than 15 minutes for a reply (last 24 h): the
     * admins get one notification per wait.
     */
    public function alertUnanswered(): int
    {
        $limit = now()->subMinutes(self::UNANSWERED_MINUTES);
        $count = 0;

        Conversation::query()
            ->whereNull('blocked_at')
            ->whereNotNull('last_inbound_at')
            ->where('last_inbound_at', '<=', $limit)
            ->where('last_inbound_at', '>=', now()->subDay())
            ->whereColumn('last_inbound_at', '>=', 'last_message_at')
            ->where(fn ($q) => $q->whereNull('unanswered_alerted_at')->orWhereColumn('unanswered_alerted_at', '<', 'last_inbound_at'))
            ->whereNotIn('crm_status', [CrmStatus::Disqualifie->value])
            ->with('assignedUser')
            ->chunkById(100, function ($conversations) use (&$count) {
                $admins = User::role('Admin')->where('is_active', true)->get();
                foreach ($conversations as $conversation) {
                    $claimed = Conversation::whereKey($conversation->id)
                        ->where(fn ($q) => $q->whereNull('unanswered_alerted_at')->orWhereColumn('unanswered_alerted_at', '<', 'last_inbound_at'))
                        ->update(['unanswered_alerted_at' => now()]);
                    if ($claimed !== 1 || $admins->isEmpty()) {
                        continue;
                    }
                    Notification::send($admins, new WhatsAppUnanswered($conversation));
                    $count++;
                }
            });

        return $count;
    }

    /**
     * Per commercial over the period: conversations, statuses, how fast she
     * answers a new customer, and who is waiting right now.
     *
     * @return array<int, array<string, mixed>>
     */
    public function team(Carbon $from, Carbon $to): array
    {
        $conversations = Conversation::query()
            ->whereNull('blocked_at')
            ->whereNotNull('assigned_user_id')
            ->whereBetween('created_at', [$from, $to])
            ->get(['id', 'assigned_user_id', 'crm_status']);

        $firstReplies = $this->firstReplyMinutes($conversations->pluck('id'));

        $waiting = Conversation::query()
            ->whereNull('blocked_at')->whereNotNull('assigned_user_id')->whereNotNull('last_inbound_at')
            ->whereColumn('last_inbound_at', '>=', 'last_message_at')
            ->where('last_inbound_at', '>=', now()->subDay())
            ->selectRaw('assigned_user_id, COUNT(*) as n')->groupBy('assigned_user_id')->pluck('n', 'assigned_user_id');

        $users = User::whereIn('id', $conversations->pluck('assigned_user_id')->merge($waiting->keys())->unique())->pluck('name', 'id');

        return $users->map(function (string $name, int $id) use ($conversations, $firstReplies, $waiting) {
            $mine = $conversations->where('assigned_user_id', $id);
            $minutes = $mine->pluck('id')->map(fn ($c) => $firstReplies[$c] ?? null)->filter(fn ($m) => $m !== null);
            $statuses = collect(CrmStatus::values())->mapWithKeys(fn ($s) => [$s => $mine->filter(fn ($c) => ($c->crm_status?->value ?? 'nouveau') === $s)->count()]);

            return [
                'user_id' => $id,
                'name' => $name,
                'conversations' => $mine->count(),
                'statuses' => $statuses->all(),
                'avg_first_reply_minutes' => $minutes->isEmpty() ? null : (int) round($minutes->avg()),
                'replied_within_15' => $minutes->isEmpty() ? null : (int) round(100 * $minutes->filter(fn ($m) => $m <= self::UNANSWERED_MINUTES)->count() / $minutes->count()),
                'waiting_now' => (int) ($waiting[$id] ?? 0),
            ];
        })->values()->sortByDesc('conversations')->values()->all();
    }

    /** @return array<int, float> minutes between the first customer message and the first answer, by conversation */
    private function firstReplyMinutes(Collection $ids): array
    {
        if ($ids->isEmpty()) {
            return [];
        }

        $result = [];
        foreach ($ids->chunk(500) as $chunk) {
            $rows = DB::table('whatsapp_messages')
                ->whereIn('conversation_id', $chunk)
                ->selectRaw("conversation_id,
                    MIN(CASE WHEN direction = 'inbound' THEN occurred_at END) as first_in")
                ->groupBy('conversation_id')->pluck('first_in', 'conversation_id');

            foreach ($rows as $conversationId => $firstIn) {
                if (! $firstIn) {
                    continue;
                }
                $reply = DB::table('whatsapp_messages')
                    ->where('conversation_id', $conversationId)->where('direction', 'outbound')
                    ->where('occurred_at', '>=', $firstIn)->min('occurred_at');
                if ($reply) {
                    $result[$conversationId] = Carbon::parse($firstIn)->diffInSeconds(Carbon::parse($reply)) / 60;
                }
            }
        }

        return $result;
    }
}
