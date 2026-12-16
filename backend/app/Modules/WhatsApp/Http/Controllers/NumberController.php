<?php

namespace App\Modules\WhatsApp\Http\Controllers;

use App\Core\Support\Http\ApiResponse;
use App\Core\Support\Phone\PhoneNumber;
use App\Modules\Orders\Domain\Models\ShopOrder;
use App\Modules\WhatsApp\Application\Shop\ShopBrands;
use App\Modules\WhatsApp\Domain\Exceptions\WhatsAppRequestFailedException;
use App\Modules\WhatsApp\Domain\Models\WhatsAppNumber;
use App\Modules\WhatsApp\Infrastructure\RoutingWhatsAppGateway;
use App\Modules\WhatsApp\Infrastructure\YCloudGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Admin: the WhatsApp numbers of the CRM and the commercial who answers on
 * each. A Meta Cloud API number is identified by its Phone Number ID; a
 * YCloud or 360dialog number by its API key (typed by the admin, stored encrypted,
 * never sent back), and its webhook is pointed at us automatically.
 */
class NumberController
{
    public function index(): JsonResponse
    {
        return ApiResponse::success(WhatsAppNumber::with(['user:id,name', 'members:id,name'])->orderBy('id')->get()->map(fn (WhatsAppNumber $n) => $this->resource($n))->values());
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $number = WhatsAppNumber::create(Arr::except($data, ['member_ids']));
        ShopBrands::forget($number->phone_number_id);
        $this->syncMembers($number, $data);
        $this->pointWebhook($number);

        return ApiResponse::success($this->resource($number->load(['user:id,name', 'members:id,name'])), status: 201);
    }

    public function update(Request $request, WhatsAppNumber $number): JsonResponse
    {
        $data = $this->validated($request, $number);
        $number->fill(Arr::except($data, ['member_ids']));
        $keyChanged = $number->isDirty('api_key') || $number->isDirty('provider');
        $number->save();
        ShopBrands::forget($number->phone_number_id);

        $this->syncMembers($number, $data);

        if ($keyChanged) {
            $this->pointWebhook($number);
        }

        return ApiResponse::success($this->resource($number->load(['user:id,name', 'members:id,name'])));
    }

    public function destroy(WhatsAppNumber $number): JsonResponse
    {
        ShopBrands::forget($number->phone_number_id);
        $number->delete();

        return ApiResponse::success(null);
    }

    /** "Configurer le webhook" button: (re)points the 360dialog webhook at us. */
    public function configureWebhook(WhatsAppNumber $number): JsonResponse
    {
        $this->pointWebhook($number);

        return ApiResponse::success($this->resource($number->refresh()->load(['user:id,name', 'members:id,name'])));
    }

    /**
     * Commercials who share the number with its owner (they see and answer
     * all of its conversations). Omitted from the request = unchanged.
     *
     * @param  array<string, mixed>  $data
     */
    private function syncMembers(WhatsAppNumber $number, array $data): void
    {
        if (! array_key_exists('member_ids', $data)) {
            return;
        }

        $ids = collect($data['member_ids'] ?? [])->map(fn ($id) => (int) $id)
            ->reject(fn (int $id) => $id === (int) $number->user_id)->unique()->values()->all();

        $number->members()->sync($ids);
    }

    private function pointWebhook(WhatsAppNumber $number): void
    {
        if (! $number->viaBsp() || blank($number->api_key)) {
            return;
        }

        try {
            $gateway = RoutingWhatsAppGateway::forNumber($number);

            if ($gateway instanceof YCloudGateway) {
                $endpoint = $gateway->configureWebhook($this->webhookUrl($number), $number->webhook_endpoint_id);
                $number->forceFill([
                    'webhook_endpoint_id' => $endpoint['id'],
                    'webhook_secret' => filled($endpoint['secret']) ? $endpoint['secret'] : $number->webhook_secret,
                ]);
            } else {
                $gateway->configureWebhook($this->webhookUrl($number));
            }

            $number->forceFill(['webhook_configured_at' => now(), 'webhook_error' => null])->save();
        } catch (WhatsAppRequestFailedException $e) {
            $number->forceFill(['webhook_configured_at' => null, 'webhook_error' => mb_substr($e->getMessage(), 0, 250)])->save();
        }
    }

    private function webhookUrl(WhatsAppNumber $number): string
    {
        $base = config('services.whatsapp.webhook_base_url') ?: config('app.url');

        $route = $number->isYCloud() ? 'webhooks.whatsapp.ycloud' : 'webhooks.whatsapp.360dialog';

        return rtrim((string) $base, '/').route($route, ['token' => $number->webhook_token], false);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?WhatsAppNumber $number = null): array
    {
        $provider = $request->input('provider', $number?->provider ?? WhatsAppNumber::PROVIDER_META);
        $isYCloud = $provider === WhatsAppNumber::PROVIDER_YCLOUD;
        $is360 = $provider === WhatsAppNumber::PROVIDER_360DIALOG || $isYCloud; // own API key

        $data = $request->validate([
            'provider' => ['sometimes', Rule::in([WhatsAppNumber::PROVIDER_META, WhatsAppNumber::PROVIDER_360DIALOG, WhatsAppNumber::PROVIDER_YCLOUD])],
            'phone_number_id' => [$is360 ? 'nullable' : 'required', 'string', 'regex:/^\d{6,30}$/', Rule::unique('whatsapp_numbers', 'phone_number_id')->ignore($number?->id)],
            // Required for a new 360dialog number; left empty on edit = keep the saved key.
            'api_key' => [$is360 && ($number === null || blank($number->api_key)) ? 'required' : 'nullable', 'string', 'min:10', 'max:255'],
            'display_phone' => [$isYCloud ? 'required' : 'nullable', 'string', 'max:32'],
            'label' => ['nullable', 'string', 'max:80'],
            // Shop brand sold on this number (its own AI bot and orders); empty = Khadmatona.
            'brand' => ['sometimes', 'nullable', Rule::in(ShopOrder::BRANDS)],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'member_ids' => ['sometimes', 'nullable', 'array', 'max:20'],
            'member_ids.*' => ['integer', 'distinct', 'exists:users,id'],
        ], [
            'phone_number_id.regex' => 'Le Phone Number ID est un nombre (Meta › WhatsApp › Configuration de l’API).',
            'phone_number_id.required' => 'Le Phone Number ID est obligatoire pour un numéro Meta.',
            'api_key.required' => $isYCloud
                ? 'Colle la clé API YCloud (YCloud › Developers › API Keys).'
                : 'Colle la clé API 360dialog (Hub 360dialog › ton numéro › API key).',
            'display_phone.required' => 'Indique le numéro WhatsApp (ex. +212 6 60 62 86 93).',
        ]);

        if ($isYCloud) {
            // YCloud addresses the number by E.164: its digits are its id here.
            $digits = PhoneNumber::toE164((string) $data['display_phone']);
            $digits = $digits ? ltrim($digits, '+') : preg_replace('/\D/', '', (string) $data['display_phone']);

            if (! preg_match('/^\d{8,15}$/', (string) $digits)) {
                throw ValidationException::withMessages(['display_phone' => 'Numéro WhatsApp invalide (ex. +212 6 60 62 86 93).']);
            }

            if (WhatsAppNumber::where('phone_number_id', $digits)->when($number, fn ($q) => $q->whereKeyNot($number->id))->exists()) {
                throw ValidationException::withMessages(['display_phone' => 'Ce numéro est déjà ajouté.']);
            }

            $data['phone_number_id'] = $digits;
        }

        $data['provider'] = $provider;

        if (! $is360) {
            $data['api_key'] = null;
        } elseif (blank($data['api_key'] ?? null)) {
            unset($data['api_key']);
        } else {
            $data['api_key'] = trim((string) $data['api_key']);
        }

        if ($is360 && ! $isYCloud && array_key_exists('phone_number_id', $data) && blank($data['phone_number_id'])) {
            // Keep the id learned from the webhook when the form leaves it empty.
            $data = Arr::except($data, ['phone_number_id']);
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function resource(WhatsAppNumber $n): array
    {
        return [
            'id' => $n->id,
            'provider' => $n->provider ?? WhatsAppNumber::PROVIDER_META,
            'phone_number_id' => $n->phone_number_id,
            'display_phone' => $n->display_phone,
            'label' => $n->label,
            'brand' => $n->brand,
            'user_id' => $n->user_id,
            'user_name' => $n->user?->name,
            'member_ids' => $n->relationLoaded('members') ? $n->members->pluck('id')->map(fn ($id) => (int) $id)->values()->all() : [],
            'member_names' => $n->relationLoaded('members') ? $n->members->pluck('name')->values()->all() : [],
            'has_api_key' => filled($n->api_key),
            'webhook_configured_at' => $n->webhook_configured_at?->toIso8601String(),
            'webhook_error' => $n->webhook_error,
            'last_webhook_at' => $n->last_webhook_at?->toIso8601String(),
        ];
    }
}
