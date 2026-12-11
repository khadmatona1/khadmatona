<?php

namespace App\Modules\Contract\Http\Controllers;

use App\Core\Support\Http\ApiResponse;
use App\Modules\Contract\Application\ContractService;
use App\Modules\Contract\Domain\Models\Contract;
use App\Modules\Contract\Domain\Models\ContractSetting;
use App\Modules\Contract\Domain\Models\ContractSigner;
use App\Modules\Contract\Domain\Templates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** What the client sees: the signing page (by secret link) and the QR check. */
class PublicContractController
{
    public function __construct(private readonly ContractService $contracts) {}

    public function show(string $token): JsonResponse
    {
        $signer = $this->contracts->findSigner($token);
        if (! $signer->signed_at) {
            abort_if($signer->expires_at->isPast(), 410, 'Ce lien a expiré. Demandez un nouveau lien à votre conseiller.');
            abort_if($signer->contract->status === 'cancelled', 410, 'Ce contrat a été annulé.');
            $signer->forceFill(['opened_at' => $signer->opened_at ?? now(), 'open_count' => $signer->open_count + 1])->save();
        }

        return ApiResponse::success($this->present($signer));
    }

    public function sign(Request $request, string $token): JsonResponse
    {
        $signer = $this->contracts->findSigner($token);
        abort_if(! $signer->signed_at && $signer->expires_at->isPast(), 410, 'Ce lien a expiré.');
        $request->validate([
            'signature' => ['required', 'string', 'max:2000000', 'regex:/^data:image\/png;base64,/'],
            'identity_front' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf,webp,heic', 'max:15360'],
            'identity_back' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf,webp,heic', 'max:15360'],
            'accept_terms' => ['accepted'],
        ]);
        $signer = $this->contracts->sign($signer, $request->string('signature')->toString(), $request->file('identity_front'), $request->file('identity_back'), $request->ip(), $request->userAgent());

        return ApiResponse::success($this->present($signer->fresh('contract')));
    }

    public function verify(string $code): JsonResponse
    {
        $contract = Contract::query()->where('verification_code', strtoupper($code))->firstOrFail();
        $mask = fn (string $name) => $name === '' ? null : collect(preg_split('/\s+/', $name))->map(fn ($part, $i) => $i === 0 ? $part : mb_substr($part, 0, 1).'.')->implode(' ');
        $parties = [];
        foreach (Templates::parties($contract->template) as $slot => $label) {
            $parties[] = ['label' => $label, 'name' => $mask($contract->value($slot.'_nom'))];
        }

        return ApiResponse::success([
            'reference' => $contract->reference, 'template_name' => Templates::name($contract->template), 'status' => $contract->status,
            'created_at' => $contract->created_at?->toIso8601String(), 'signed_at' => $contract->signed_at?->toIso8601String(), 'signed_via' => $contract->signed_via,
            'parties' => $parties, 'agency' => ContractSetting::current()['agency_name'],
        ]);
    }

    private function present(ContractSigner $signer): array
    {
        $contract = $signer->contract;
        $signatures = ContractSigner::query()->where('contract_id', $contract->id)->get()->mapWithKeys(fn (ContractSigner $s) => [$s->slot => [
            'slot' => $s->slot, 'name' => $s->name, 'signed_at' => $s->signed_at?->toIso8601String(),
            'signature' => $s->signature_path && Storage::disk('local')->exists($s->signature_path) ? 'data:image/png;base64,'.base64_encode(Storage::disk('local')->get($s->signature_path)) : null,
        ]]);

        return [
            'reference' => $contract->reference, 'verification_code' => $contract->verification_code, 'template' => $contract->template,
            'template_name' => Templates::name($contract->template), 'language' => $contract->language, 'status' => $contract->status,
            'data' => $contract->data, 'settings' => ContractSetting::current(), 'created_at' => $contract->created_at?->toIso8601String(),
            'signer' => ['slot' => $signer->slot, 'name' => $signer->name, 'signed_at' => $signer->signed_at?->toIso8601String(), 'expires_at' => $signer->expires_at->toIso8601String()],
            'signatures' => $signatures->values()->all(),
        ];
    }
}
