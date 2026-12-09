<?php

namespace App\Modules\WhatsApp\Http\Controllers;

use App\Core\Support\Http\ApiResponse;
use App\Modules\WhatsApp\Domain\Models\WhatsAppNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Admin: link each commercial's WhatsApp Business number (Meta Phone Number ID) to their user. */
class NumberController
{
    public function index(): JsonResponse
    {
        return ApiResponse::success(WhatsAppNumber::with('user:id,name')->orderBy('id')->get()->map(fn (WhatsAppNumber $n) => $this->resource($n))->values());
    }

    public function store(Request $request): JsonResponse
    {
        $number = WhatsAppNumber::create($this->validated($request));

        return ApiResponse::success($this->resource($number->load('user:id,name')), status: 201);
    }

    public function update(Request $request, WhatsAppNumber $number): JsonResponse
    {
        $number->update($this->validated($request, $number));

        return ApiResponse::success($this->resource($number->load('user:id,name')));
    }

    public function destroy(WhatsAppNumber $number): JsonResponse
    {
        $number->delete();

        return ApiResponse::success(null);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?WhatsAppNumber $number = null): array
    {
        return $request->validate([
            'phone_number_id' => ['required', 'string', 'regex:/^\d{6,30}$/', Rule::unique('whatsapp_numbers', 'phone_number_id')->ignore($number?->id)],
            'display_phone' => ['nullable', 'string', 'max:32'],
            'label' => ['nullable', 'string', 'max:80'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
        ], ['phone_number_id.regex' => 'Le Phone Number ID est un nombre (Meta › WhatsApp › Configuration de l’API).']);
    }

    /** @return array<string, mixed> */
    private function resource(WhatsAppNumber $n): array
    {
        return [
            'id' => $n->id, 'phone_number_id' => $n->phone_number_id, 'display_phone' => $n->display_phone,
            'label' => $n->label, 'user_id' => $n->user_id, 'user_name' => $n->user?->name,
        ];
    }
}
