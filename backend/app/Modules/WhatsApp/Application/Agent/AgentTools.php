<?php

namespace App\Modules\WhatsApp\Application\Agent;

use App\Core\Support\Contracts\PropertyDirectory;
use App\Modules\WhatsApp\Application\CrmExtrasService;
use App\Modules\WhatsApp\Application\CrmService;
use App\Modules\WhatsApp\Application\WhatsAppMessenger;
use App\Modules\WhatsApp\Domain\Enums\CrmStatus;
use App\Modules\WhatsApp\Domain\Enums\MessageSenderType;
use App\Modules\WhatsApp\Domain\Exceptions\ConversationWindowClosedException;
use App\Modules\WhatsApp\Domain\Exceptions\WhatsAppNotConfiguredException;
use App\Modules\WhatsApp\Domain\Exceptions\WhatsAppRequestFailedException;
use App\Modules\WhatsApp\Domain\Models\Conversation;
use App\Modules\WhatsApp\Domain\Models\ConversationNote;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * What the AI agent can do besides talking: search the site's listings,
 * send a listing's photos, save the customer's details, book a visit or a
 * call (a "Reporté" callback the commercial is reminded of), and hand the
 * conversation to a person.
 */
class AgentTools
{
    public const TYPES = ['appartement', 'villa', 'riad', 'maison', 'terrain', 'bureau', 'local'];

    public function __construct(
        private readonly PropertyDirectory $properties,
        private readonly WhatsAppMessenger $messenger,
        private readonly CrmExtrasService $crmExtras,
        private readonly CrmService $crm,
    ) {}

    /** @return list<array<string, mixed>> */
    public function definitions(): array
    {
        return [
            [
                'name' => 'search_listings',
                'description' => 'Search the properties published on khadmatona.com (available and approved only). Use it before talking about any property, price or availability. Budgets are in dirhams (DH): 1 مليون (million de centimes) = 10,000 DH, 1 مليار = 10,000,000 DH. For buying, search from the budget to budget + 100,000 DH (e.g. "50 مليون" = 500,000 to 600,000 DH). For renting, search about ±20% around the price and set period night or month.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'transaction' => ['type' => 'string', 'enum' => ['sale', 'rent'], 'description' => 'sale = the customer buys, rent = the customer rents'],
                        'type' => ['type' => 'string', 'enum' => self::TYPES],
                        'district' => ['type' => 'string', 'description' => 'Neighbourhood in Latin letters as on the site, e.g. Guéliz, Hivernage, Targa, M’hamid, Palmeraie, Médina, Route de Casa, Route de l’Ourika, Tamansourt'],
                        'min_dh' => ['type' => 'integer'],
                        'max_dh' => ['type' => 'integer'],
                        'period' => ['type' => 'string', 'enum' => ['night', 'month'], 'description' => 'Only for rent'],
                    ],
                    'required' => ['transaction'],
                ],
            ],
            [
                'name' => 'send_listing_photos',
                'description' => 'Send the customer the photos of one property (up to 4) with its title, price and link. Use when they ask for pictures or to see a property. There are no videos on the site: if they ask for a video, send the photos and offer a visit.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => ['property_id' => ['type' => 'integer']],
                    'required' => ['property_id'],
                ],
            ],
            [
                'name' => 'save_customer_details',
                'description' => 'Save what the customer told you (only fields you learned) so the team sees it in the CRM.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'name' => ['type' => 'string'],
                        'phone' => ['type' => 'string'],
                        'intent' => ['type' => 'string', 'enum' => ['buy', 'rent', 'sell', 'other']],
                        'property_type' => ['type' => 'string'],
                        'zone' => ['type' => 'string'],
                        'budget' => ['type' => 'string', 'description' => 'As the customer said it'],
                        'notes' => ['type' => 'string'],
                    ],
                ],
            ],
            [
                'name' => 'book_appointment',
                'description' => 'Book a visit of a property or a phone call with the team, once the customer agreed on a day and time. The commercial is reminded one hour before. Office hours: every day 09:00-19:00 Marrakech time.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'kind' => ['type' => 'string', 'enum' => ['visit', 'call']],
                        'datetime' => ['type' => 'string', 'description' => 'Local Marrakech time, format YYYY-MM-DD HH:MM'],
                        'name' => ['type' => 'string'],
                        'phone' => ['type' => 'string', 'description' => 'If different from this WhatsApp number'],
                        'property_id' => ['type' => 'integer'],
                        'note' => ['type' => 'string'],
                    ],
                    'required' => ['kind', 'datetime'],
                ],
            ],
            [
                'name' => 'hand_off',
                'description' => 'Alert the team that this customer needs a person: they clearly ask for a human, are upset, want to sell or rent out their own property, or need something only the team can do (final price, papers, contracts, exact fees, a specific loan question). You keep answering their next messages until a team member writes. After it, tell the customer in one short sentence that a team member will contact them.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => ['reason' => ['type' => 'string']],
                    'required' => ['reason'],
                ],
            ],
        ];
    }

    /**
     * Runs one tool call and returns the text result the model reads.
     *
     * @param  array<string, mixed>  $input
     */
    public function run(Conversation $conversation, string $name, array $input): string
    {
        try {
            return match ($name) {
                'search_listings' => $this->search($input),
                'send_listing_photos' => $this->sendPhotos($conversation, (int) ($input['property_id'] ?? 0)),
                'save_customer_details' => $this->saveDetails($conversation, $input),
                'book_appointment' => $this->book($conversation, $input),
                'hand_off' => $this->handOff($conversation, (string) ($input['reason'] ?? '')),
                default => 'Unknown tool.',
            };
        } catch (Throwable $e) {
            Log::warning('whatsapp.ai_agent.tool_failed', ['conversation_id' => $conversation->id, 'tool' => $name, 'error' => $e->getMessage()]);

            return 'Error: this did not work. Do not retry; continue the conversation.';
        }
    }

    /** @param  array<string, mixed>  $input */
    private function search(array $input): string
    {
        $type = in_array($input['type'] ?? null, self::TYPES, true) ? [$input['type']] : [];
        $min = isset($input['min_dh']) ? max(0, (int) $input['min_dh']) : null;
        $max = isset($input['max_dh']) ? max(0, (int) $input['max_dh']) : null;
        $transaction = ($input['transaction'] ?? 'sale') === 'rent' ? 'rent' : 'sale';
        $period = $transaction === 'rent' && in_array($input['period'] ?? null, ['night', 'month'], true) ? $input['period'] : null;

        $listings = $this->properties->matchListings([
            'transaction' => $transaction,
            'period' => $period,
            'types' => $type,
            'min_cents' => $min !== null ? $min * 100 : null,
            'max_cents' => $max !== null ? $max * 100 : null,
            'target_cents' => $min !== null && $max !== null ? intdiv(($min + $max) * 100, 2) : null,
            'district' => filled($input['district'] ?? null) ? (string) $input['district'] : null,
        ], 5);

        if ($listings === []) {
            return 'No matching property. Say so honestly, and offer to widen the search (other area or budget) or to have the team look for one.';
        }

        return json_encode(array_map(fn (array $l) => [
            'id' => $l['id'],
            'title' => $l['title'],
            'type' => $l['type'],
            'district' => $l['district'],
            'city' => $l['city'],
            'price_dh' => intdiv((int) $l['price_cents'], 100),
            'per' => $l['price_period'],
            'surface_m2' => $l['surface'] ?: null,
            'bedrooms' => $l['bedrooms'] ?: null,
            'url' => $l['url'],
        ], $listings), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function sendPhotos(Conversation $conversation, int $propertyId): string
    {
        $listing = $this->properties->socialListing($propertyId);
        if ($listing === null) {
            return 'Property not found.';
        }

        $text = $this->crmExtras->propertyText($listing);
        $images = array_values(array_filter(
            array_slice($listing['image_urls'] ?? [], 0, 4),
            fn ($url) => is_string($url) && str_starts_with($url, 'https://'),
        ));

        try {
            foreach ($images as $i => $url) {
                $this->messenger->sendMedia(
                    $conversation, 'image', $url, $i === 0 ? $text : null,
                    ['kind' => 'image', 'source' => 'url', 'ref' => $url, 'preview_url' => $url],
                    MessageSenderType::Ai,
                );
            }
            if ($images === []) {
                $this->messenger->sendText($conversation, $text, MessageSenderType::Ai);
            }
        } catch (WhatsAppNotConfiguredException|ConversationWindowClosedException|WhatsAppRequestFailedException $e) {
            return 'Sending failed.';
        }

        $answers = $conversation->bot_answers ?? [];
        $answers['_proposed'] = array_values(array_unique([...($answers['_proposed'] ?? []), $propertyId]));
        $conversation->forceFill(['bot_answers' => $answers, 'property_id' => $propertyId])->save();

        return $images === []
            ? 'This property has no photos; its details and link were sent. Do not repeat them.'
            : count($images).' photo(s) sent with the details and link. Do not repeat them; ask what they think or offer a visit.';
    }

    /** @param  array<string, mixed>  $input */
    private function saveDetails(Conversation $conversation, array $input): string
    {
        $answers = $conversation->bot_answers ?? [];
        foreach (['name', 'phone', 'intent', 'property_type', 'zone', 'budget', 'notes'] as $key) {
            if (filled($input[$key] ?? null)) {
                $answers[$key] = Str::limit(trim((string) $input[$key]), 200, '');
            }
        }
        $changes = ['bot_answers' => $answers];
        if (filled($input['name'] ?? null) && blank($conversation->contact_name)) {
            $changes['contact_name'] = Str::limit(trim((string) $input['name']), 120, '');
        }
        $conversation->forceFill($changes)->save();

        return 'Saved.';
    }

    /** @param  array<string, mixed>  $input */
    private function book(Conversation $conversation, array $input): string
    {
        $tz = (string) config('services.whatsapp.lead_bot.timezone', '+01:00');
        try {
            $at = Carbon::createFromFormat('Y-m-d H:i', trim((string) ($input['datetime'] ?? '')), $tz);
        } catch (Throwable) {
            $at = null;
        }
        if (! $at || $at->isPast()) {
            return 'Invalid or past date. Ask the customer for a day and time again.';
        }

        $kind = ($input['kind'] ?? 'call') === 'visit' ? 'visit' : 'call';
        $propertyId = isset($input['property_id']) ? (int) $input['property_id'] : null;
        $title = $propertyId ? ($this->properties->titles([$propertyId])[$propertyId] ?? null) : null;

        $lines = array_filter([
            $kind === 'visit' ? '📅 زيارة' : '📞 مكالمة',
            'الوقت: '.$at->format('Y-m-d H:i'),
            filled($input['name'] ?? null) ? 'السمية: '.$input['name'] : null,
            filled($input['phone'] ?? null) ? 'التيليفون: '.$input['phone'] : null,
            $propertyId ? 'العقار: #'.$propertyId.($title ? ' '.$title : '') : null,
            filled($input['note'] ?? null) ? 'ملاحظة: '.$input['note'] : null,
        ]);
        $note = Str::limit(implode("\n", $lines), 1000, '');

        $conversation->forceFill([
            'crm_status' => CrmStatus::Reporte,
            'crm_status_changed_at' => now(),
            'callback_at' => $at->copy()->utc(),
            'remind_mode' => 'heure',
            'remind_at' => $this->crm->remindAt($at->copy()->utc(), 'heure'),
            'reminded_at' => null,
            'callback_note' => $note,
            'property_id' => $propertyId ?? $conversation->property_id,
        ])->save();
        if (filled($input['name'] ?? null)) {
            $answers = $conversation->bot_answers ?? [];
            $answers['name'] = (string) $input['name'];
            $conversation->forceFill(['bot_answers' => $answers])->save();
        }

        ConversationNote::create(['conversation_id' => $conversation->id, 'user_id' => null, 'body' => "🤖 موعد من الإيجنت\n".$note]);

        return 'Booked for '.$at->format('Y-m-d H:i').' (Marrakech time). Confirm it to the customer in one short sentence.';
    }

    /**
     * Alerts the team (a note), but the agent keeps answering until a
     * commercial writes: a customer is never left alone with no reply.
     */
    private function handOff(Conversation $conversation, string $reason): string
    {
        $answers = $conversation->bot_answers ?? [];
        $first = empty($answers['_handed_off']);
        $answers['_handed_off'] = true;
        $conversation->forceFill(['bot_answers' => $answers])->save();
        ConversationNote::create(['conversation_id' => $conversation->id, 'user_id' => null, 'body' => "🤖 الإيجنت طلب الفريق يتصل بالكليان\nالسبب: ".Str::limit($reason, 300, '')]);

        return ($first ? 'Done: the team is alerted and will contact them.' : 'The team was already alerted; this adds a note.')
            .' Tell the customer in one short sentence that a team member will contact them (unless you just said it), and keep answering their next messages kindly until a team member writes.';
    }
}
