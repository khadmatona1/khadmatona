<?php

namespace App\Modules\WhatsApp\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Orders\Domain\Models\ShopOrder;
use App\Modules\WhatsApp\Application\Agent\AiBudget;
use App\Modules\WhatsApp\Application\Shop\ShopBrands;
use App\Modules\WhatsApp\Application\Shop\ShopBudget;
use App\Modules\WhatsApp\Domain\Contracts\AgentBrain;
use App\Modules\WhatsApp\Domain\Models\ShopBotSettings;
use App\Modules\WhatsApp\Domain\Models\WhatsAppNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Admin: the shop AI bot of one brand (on/off, model, cap, packs and prices, product facts). */
class ShopBotController extends Controller
{
    public function show(string $brand, AgentBrain $brain): JsonResponse
    {
        abort_unless(in_array($brand, ShopOrder::BRANDS, true), 404);

        return response()->json(['data' => $this->payload($brand, $brain)]);
    }

    public function update(Request $request, string $brand, AgentBrain $brain): JsonResponse
    {
        abort_unless(in_array($brand, ShopOrder::BRANDS, true), 404);

        $data = $request->validate([
            'ai_enabled' => ['sometimes', 'boolean'],
            'ai_model' => ['sometimes', 'nullable', Rule::in(array_keys(AiBudget::MODELS))],
            'ai_cap_mad' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'ai_scope' => ['sometimes', Rule::in(['meta', 'all'])],
            'instructions' => ['sometimes', 'nullable', 'string', 'max:6000'],
            'catalog' => ['sometimes', 'nullable', 'array', 'max:20'],
            'catalog.*.code' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9_-]+$/', 'distinct'],
            'catalog.*.label' => ['required', 'string', 'max:120'],
            'catalog.*.price_mad' => ['required', 'integer', 'min:0', 'max:100000'],
            'catalog.*.details' => ['nullable', 'string', 'max:300'],
        ]);

        ShopBotSettings::editable($brand)->fill($data)->save();

        return response()->json(['data' => $this->payload($brand, $brain)]);
    }

    /** @return array<string, mixed> */
    private function payload(string $brand, AgentBrain $brain): array
    {
        $s = ShopBotSettings::forBrand($brand);
        $budget = new ShopBudget($brand);

        return [
            'brand' => $brand,
            'label' => ShopBrands::label($brand),
            'ai_enabled' => (bool) $s->ai_enabled,
            'ai_model' => $s->ai_model ?: (string) config('services.whatsapp.ai_agent.model', 'claude-opus-5-5'),
            'ai_cap_mad' => (int) $s->ai_cap_mad,
            'ai_scope' => $s->ai_scope ?: 'meta',
            'instructions' => (string) $s->instructions,
            'catalog' => $s->packs(),
            'models' => AiBudget::MODELS,
            'claude_configured' => $brain->isConfigured(),
            'numbers' => WhatsAppNumber::query()->where('brand', $brand)->get(['id', 'display_phone', 'label'])->all(),
            'month' => ['spent_mad' => $budget->spentMad()] + $budget->monthCounts(),
        ];
    }
}
