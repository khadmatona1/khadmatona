<?php

namespace App\Modules\WhatsApp\Application\Shop;

use App\Modules\Orders\Application\OrderService;
use App\Modules\Orders\Domain\Models\ShopOrder;
use App\Modules\WhatsApp\Domain\Enums\CrmStatus;
use App\Modules\WhatsApp\Domain\Enums\MessageDirection;
use App\Modules\WhatsApp\Domain\Models\Conversation;
use App\Modules\WhatsApp\Domain\Models\ConversationNote;
use App\Modules\WhatsApp\Domain\Models\ShopBotSettings;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** What the shop agent can do besides talking: register the order, and call the team. */
class ShopTools
{
    public function __construct(private readonly OrderService $orders) {}

    /** @return list<array<string, mixed>> */
    public function definitions(string $brand): array
    {
        $codes = array_column(ShopBotSettings::forBrand($brand)->packs(), 'code');

        return [
            [
                'name' => 'save_order',
                'description' => 'Register (or correct) the customer\'s order in the shop\'s order list, for the team to confirm by phone and ship. Call it once you have the pack(s), the full name, the city and the address; call it again with the complete order if anything changes.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'items' => [
                            'type' => 'array',
                            'description' => 'The packs ordered',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'code' => $codes !== [] ? ['type' => 'string', 'enum' => $codes] : ['type' => 'string'],
                                    'qty' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10],
                                ],
                                'required' => ['code', 'qty'],
                            ],
                        ],
                        'customer_name' => ['type' => 'string'],
                        'city' => ['type' => 'string'],
                        'address' => ['type' => 'string', 'description' => 'Neighbourhood, street, number, landmark'],
                        'phone' => ['type' => 'string', 'description' => 'Only if the customer gave a number other than this WhatsApp'],
                        'notes' => ['type' => 'string', 'description' => 'Anything useful for the team: best time to call, questions, hesitation'],
                    ],
                    'required' => ['items', 'customer_name', 'city', 'address'],
                ],
            ],
            [
                'name' => 'hand_off',
                'description' => 'Ask a team member to contact the customer (they asked for a person, are upset, complain about an order, or need something only the team can do). You keep answering until a team member writes.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => ['reason' => ['type' => 'string']],
                    'required' => ['reason'],
                ],
            ],
        ];
    }

    /** @param  array<string, mixed>  $input */
    public function run(Conversation $conversation, string $brand, string $name, array $input): string
    {
        return match ($name) {
            'save_order' => $this->saveOrder($conversation, $brand, $input),
            'hand_off' => $this->handOff($conversation, (string) ($input['reason'] ?? '')),
            default => 'Unknown tool.',
        };
    }

    /** @param  array<string, mixed>  $input */
    private function saveOrder(Conversation $conversation, string $brand, array $input): string
    {
        $packs = collect(ShopBotSettings::forBrand($brand)->packs())->keyBy('code');
        $items = [];
        foreach ((array) ($input['items'] ?? []) as $item) {
            $code = (string) ($item['code'] ?? '');
            $pack = $packs->get($code);
            $qty = max(1, min(10, (int) ($item['qty'] ?? 1)));
            $items[] = $pack
                ? ['label' => $pack['label'], 'qty' => $qty, 'price_mad' => $pack['price_mad']]
                : ['label' => Str::limit($code, 100, ''), 'qty' => $qty, 'price_mad' => 0];
        }
        if ($items === []) {
            return 'No pack given: ask the customer which pack they want, then call save_order again.';
        }

        $phone = filled($input['phone'] ?? null) && OrderService::normalizePhone((string) $input['phone'])
            ? (string) $input['phone']
            : (string) ($conversation->phone ?: $conversation->wa_id);

        try {
            $order = $this->orders->create([
                'brand' => $brand,
                'source' => 'whatsapp',
                'phone' => $phone,
                'customer_name' => $input['customer_name'] ?? null,
                'city' => $input['city'] ?? null,
                'address' => $input['address'] ?? null,
                'items' => $items,
                'notes' => $input['notes'] ?? null,
                'conversation_id' => $conversation->id,
                'attribution' => $this->attribution($conversation),
            ]);
        } catch (InvalidArgumentException $e) {
            return 'Could not save: '.$e->getMessage().' Ask the customer for a valid phone number.';
        }

        $changes = [
            'crm_status' => CrmStatus::Qualifie,
            'crm_status_changed_at' => now(),
        ];
        if (blank($conversation->contact_name) && filled($order->customer_name)) {
            $changes['contact_name'] = $order->customer_name;
        }
        $conversation->forceFill($changes)->save();

        $summary = implode(' + ', array_map(fn ($i) => $i['qty'].' × '.$i['label'], $order->items ?? []));
        ConversationNote::create(['conversation_id' => $conversation->id, 'user_id' => null,
            'body' => "🛒 طلبية #{$order->id} من البوت\n{$summary}\nالمجموع: {$order->total_mad} DH\n{$order->customer_name} · {$order->city}\n{$order->address}"]);

        $unknown = collect($order->items ?? [])->contains(fn ($i) => (int) $i['price_mad'] === 0);

        return "Order #{$order->id} saved: {$summary}, total {$order->total_mad} DH, {$order->city}."
            .($unknown ? ' One pack has no price in the catalog: do not state a total; say the team will confirm the price.' : '')
            .' Confirm it to the customer in one or two short lines and say a team member will call to confirm before shipping.';
    }

    /** @return array<string, mixed> */
    private function attribution(Conversation $conversation): array
    {
        $first = $conversation->messages()
            ->where('direction', MessageDirection::Inbound->value)
            ->orderBy('id')->limit(5)->get()
            ->first(fn ($m) => is_array($m->payload['referral'] ?? null));
        $ref = $first?->payload['referral'] ?? [];

        return array_filter([
            'channel' => $conversation->lead_source,
            'ctwa_clid' => $ref['ctwa_clid'] ?? null,
            'ad_id' => ($ref['source_type'] ?? null) === 'ad' ? ($ref['source_id'] ?? null) : null,
            'ad_url' => $ref['source_url'] ?? null,
            'ad_headline' => $ref['headline'] ?? null,
        ]);
    }

    private function handOff(Conversation $conversation, string $reason): string
    {
        $answers = $conversation->bot_answers ?? [];
        $first = empty($answers['_handed_off']);
        $answers['_handed_off'] = true;
        $conversation->forceFill(['bot_answers' => $answers, 'crm_status' => CrmStatus::Suivi, 'crm_status_changed_at' => now()])->save();
        ConversationNote::create(['conversation_id' => $conversation->id, 'user_id' => null,
            'body' => "🤖 البوت طلب الفريق يتصل بالكليان\nالسبب: ".Str::limit($reason, 300, '')]);

        return ($first ? 'Done: the team is alerted.' : 'The team was already alerted; this adds a note.')
            .' Tell the customer in one short sentence that a team member will contact them (unless you just said it), and keep answering kindly.';
    }
}
