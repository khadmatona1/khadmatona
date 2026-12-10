<?php

namespace App\Modules\WhatsApp\Http\Controllers;

use App\Core\Support\Http\ApiResponse;
use App\Modules\WhatsApp\Domain\Exceptions\WhatsAppRequestFailedException;
use App\Modules\WhatsApp\Domain\Models\WhatsAppNumber;
use App\Modules\WhatsApp\Infrastructure\RoutingWhatsAppGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/**
 * Admin: the WhatsApp numbers of the CRM and the commercial who answers on
 * each. A Meta Cloud API number is identified by its Phone Number ID; a
 * 360dialog number by its API key (typed by the admin, stored encrypted,
 * never sent back), and its webhook is pointed at us automatically.
 */
class NumberController
{
    public function index(): JsonResponse
    {
        return ApiResponse::success(WhatsAppNumber::with('user:id,name')->orderBy('id')->get()->map(fn (WhatsAppNumber $n) => $this->resource($n))->values());
    }

    public function store(Request $request): JsonResponse
    {
        $number = WhatsAppNumber::create($this->validated($request));
        $this->pointWebhook($number);

        return ApiResponse::success($this->resource($number->load('user:id,name')), status: 201);
    }

    public function update(Request $request, WhatsAppNumber $number): JsonResponse
    {
        $data = $this->validated($request, $number);
        $number->fill($data);
        $keyChanged = $number->isDirty('api_key') || $number->isDirty('provider');
        $number->save();

        if ($keyChanged) {
            $this->pointWebhook($number);
        }

        return ApiResponse::success($this->resource($number->load('user:id,name')));
    }

    public function destroy(WhatsAppNumber $number): JsonResponse
    {
        $number->delete();

        return ApiResponse::success(null);
    }

    /** "Configurer le webhook" button: (re)points the 360dialog webhook at us. */
    public function configureWebhook(WhatsAppNumber $number): JsonResponse
    {
        $this->pointWebhook($number);

        return ApiResponse::success($this->resource($number->refresh()->load('user:id,name')));
    }

    private function pointWebhook(WhatsAppNumber $number): void
    {
        if (! $number->isDialog360() || blank($number->api_key)) {
            return;
        }

        try {
            RoutingWhatsAppGateway::forNumber($number)->configureWebhook($this->webhookUrl($number));
            $number->forceFill(['webhook_configured_at' => now(), 'webhook_error' => null])->save();
        } catch (WhatsAppRequestFailedException $e) {
            $number->forceFill(['webhook_configured_at' => null, 'webhook_error' => mb_substr($e->getMessage(), 0, 250)])->save();
        }
    }

    private function webhookUrl(WhatsAppNumber $number): string
    {
        $base = config('services.whatsapp.webhook_base_url') ?: config('app.url');

        return rtrim((string) $base, '/').route('webhooks.whatsapp.360dialog', ['token' => $number->webhook_token], false);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?WhatsAppNumber $number = null): array
    {
        $provider = $request->input('provider', $number?->provider ?? WhatsAppNumber::PROVIDER_META);
        $is360 = $provider === WhatsAppNumber::PROVIDER_360DIALOG;

        $data = $request->validate([
            'provider' => ['sometimes', Rule::in([WhatsAppNumber::PROVIDER_META, WhatsAppNumber::PROVIDER_360DIALOG])],
            'phone_number_id' => [$is360 ? 'nullable' : 'required', 'string', 'regex:/^\d{6,30}$/', Rule::unique('whatsapp_numbers', 'phone_number_id')->ignore($number?->id)],
            // Required for a new 360dialog number; left empty on edit = keep the saved key.
            'api_key' => [$is360 && ($number === null || blank($number->api_key)) ? 'required' : 'nullable', 'string', 'min:10', 'max:255'],
            'display_phone' => ['nullable', 'string', 'max:32'],
            'label' => ['nullable', 'string', 'max:80'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
        ], [
            'phone_number_id.regex' => 'Le Phone Number ID est un nombre (Meta › WhatsApp › Configuration de l’API).',
            'phone_number_id.required' => 'Le Phone Number ID est obligatoire pour un numéro Meta.',
            'api_key.required' => 'Colle la clé API 360dialog (Hub 360dialog › ton numéro › API key).',
        ]);

        $data['provider'] = $provider;

        if (! $is360) {
            $data['api_key'] = null;
        } elseif (blank($data['api_key'] ?? null)) {
            unset($data['api_key']);
        } else {
            $data['api_key'] = trim((string) $data['api_key']);
        }

        if ($is360 && array_key_exists('phone_number_id', $data) && blank($data['phone_number_id'])) {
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
            'user_id' => $n->user_id,
            'user_name' => $n->user?->name,
            'has_api_key' => filled($n->api_key),
            'webhook_configured_at' => $n->webhook_configured_at?->toIso8601String(),
            'webhook_error' => $n->webhook_error,
            'last_webhook_at' => $n->last_webhook_at?->toIso8601String(),
        ];
    }
}
