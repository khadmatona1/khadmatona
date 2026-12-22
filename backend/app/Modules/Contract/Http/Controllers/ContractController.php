<?php

namespace App\Modules\Contract\Http\Controllers;

use App\Core\Support\Contracts\PropertyDirectory;
use App\Core\Support\Http\ApiResponse;
use App\Models\User;
use App\Modules\Contract\Application\ContractService;
use App\Modules\Contract\Domain\Models\Contract;
use App\Modules\Contract\Domain\Models\ContractSetting;
use App\Modules\Contract\Domain\Models\ContractSigner;
use App\Modules\Contract\Domain\Templates;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class ContractController
{
    public function __construct(private readonly ContractService $contracts, private readonly PropertyDirectory $properties) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(Contract::STATUSES)],
            'template' => ['nullable', Rule::in(Templates::ids())],
            'property_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
            'signing' => ['nullable', 'boolean'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $query = $this->contracts->scope(Contract::query(), $request->user())->with(['signers', 'commercial:id,name']);
        foreach (['status', 'template', 'property_id'] as $key) {
            if (! empty($filters[$key])) {
                $query->where($key, $filters[$key]);
            }
        }
        if (! empty($filters['signing'])) {
            $query->whereHas('signers');
        }
        if (! empty($filters['search'])) {
            $term = '%'.mb_strtolower($filters['search']).'%';
            $query->where(fn ($q) => $q->whereRaw('LOWER(reference) LIKE ?', [$term])->orWhereRaw('LOWER(data) LIKE ?', [$term]));
        }
        $page = $query->latest('id')->paginate(25);
        $titles = $this->properties->titles(collect($page->items())->pluck('property_id')->filter()->unique()->values()->all());

        return ApiResponse::success(
            collect($page->items())->map(fn (Contract $c) => $this->present($c, false, $titles))->all(),
            ['pagination' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => 25, 'total' => $page->total()]],
        );
    }

    public function show(Request $request, Contract $contract): JsonResponse
    {
        $this->authorize($request, $contract);

        return ApiResponse::success($this->present($contract->load(['signers', 'commercial:id,name']), true));
    }

    public function store(Request $request): JsonResponse
    {
        $contract = $this->contracts->create($request->validate($this->rules(true)), $request->user());

        return ApiResponse::success($this->present($contract->load(['signers', 'commercial:id,name']), true), status: 201);
    }

    public function update(Request $request, Contract $contract): JsonResponse
    {
        $this->authorize($request, $contract);
        $contract = $this->contracts->update($contract, $request->validate($this->rules(false)), $request->user());

        return ApiResponse::success($this->present($contract->load(['signers', 'commercial:id,name']), true));
    }

    public function destroy(Request $request, Contract $contract): JsonResponse
    {
        $this->authorize($request, $contract);
        abort_if($contract->status === 'signed' && ! $request->user()->hasRole('Admin'), 403, 'Seul l’admin peut supprimer un contrat signé.');
        $contract->delete();

        return ApiResponse::success(null);
    }

    public function printed(Request $request, Contract $contract): JsonResponse
    {
        $this->authorize($request, $contract);

        return ApiResponse::success($this->present($this->contracts->markPrinted($contract)->load(['signers', 'commercial:id,name']), true));
    }

    public function send(Request $request, Contract $contract): JsonResponse
    {
        $this->authorize($request, $contract);
        $data = $request->validate([
            'slot' => ['required', 'string', Rule::in(['p1', 'p2'])],
            'channel' => ['required', Rule::in(['whatsapp', 'instagram', 'sms', 'link'])],
            'phone' => ['nullable', 'string', 'max:40'],
        ]);
        $link = $this->contracts->signingLink($contract, $data['slot'], $data['channel'], $data['phone'] ?? null);

        return ApiResponse::success([
            'url' => $link['url'],
            'phone' => $link['signer']->phone,
            'contract' => $this->present($contract->fresh()->load(['signers', 'commercial:id,name']), true),
        ]);
    }

    public function scan(Request $request, Contract $contract): JsonResponse
    {
        $this->authorize($request, $contract);
        $request->validate(['file' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:10240']]);
        $contract = $this->contracts->attachScan($contract, $request->file('file'), $request->user());

        return ApiResponse::success($this->present($contract->load(['signers', 'commercial:id,name']), true));
    }

    public function downloadScan(Request $request, Contract $contract): Response
    {
        $this->authorize($request, $contract);
        abort_unless($contract->scan_path && Storage::disk('local')->exists($contract->scan_path), 404);

        return Storage::disk('local')->response($contract->scan_path);
    }

    public function signerFile(Request $request, Contract $contract, ContractSigner $signer, string $file): Response
    {
        $this->authorize($request, $contract);
        abort_unless($signer->contract_id === $contract->id, 404);
        $path = match ($file) {
            'signature' => $signer->signature_path,
            'identity-front' => $signer->identity_paths[0] ?? null,
            'identity-back' => $signer->identity_paths[1] ?? null,
            default => null,
        };
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path);
    }

    public function alerts(Request $request): JsonResponse
    {
        $this->contracts->expireStale();

        return ApiResponse::success($this->contracts->alerts($request->user()));
    }

    public function stats(Request $request): JsonResponse
    {
        $data = $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $month = CarbonImmutable::parse(($data['month'] ?? now(config('app.business_timezone'))->format('Y-m')).'-01', config('app.business_timezone'));

        return ApiResponse::success($this->contracts->stats($request->user(), $month));
    }

    public function options(Request $request): JsonResponse
    {
        return ApiResponse::success([
            'settings' => ContractSetting::current(),
            'commercials' => ContractService::seesAll($request->user())
                ? User::role(['Commercial', 'SeniorCommercial', 'Admin', 'Manager'])->where('is_active', true)->orderBy('name')->get(['id', 'name'])
                : [['id' => $request->user()->id, 'name' => $request->user()->name]],
            'can_manage' => $request->user()->hasRole('Admin'),
        ]);
    }

    public function saveSettings(Request $request): JsonResponse
    {
        $rules = array_fill_keys(ContractSetting::KEYS, ['nullable', 'string', 'max:255']);
        $rules['stay_identity'] = ['nullable', Rule::in(['0', '1'])];
        $rules['agency_stamp'] = ['nullable', 'string', 'max:3000000', 'regex:/^data:image\/(png|jpeg|webp);base64,/'];
        $data = $request->validate($rules);
        foreach ($data as $key => $value) {
            ContractSetting::updateOrCreate(['key' => $key], ['value' => $value]);
        }

        return ApiResponse::success(ContractSetting::current());
    }

    private function rules(bool $creating): array
    {
        return [
            'template' => [$creating ? 'required' : 'prohibited', Rule::in(Templates::ids())],
            'language' => ['sometimes', Rule::in(['fr', 'ar', 'bi'])],
            'data' => [$creating ? 'required' : 'sometimes', 'array', 'max:80'],
            'data.*' => ['nullable', 'string', 'max:3000'],
            'property_id' => ['nullable', 'integer', 'exists:properties,id'],
            'commercial_id' => ['nullable', 'integer', 'exists:users,id'],
        ];
    }

    private function authorize(Request $request, Contract $contract): void
    {
        abort_unless($this->contracts->canAccess($contract, $request->user()), 403);
    }

    /** @param array<int, string>|null $titles */
    private function present(Contract $c, bool $full, ?array $titles = null): array
    {
        $titles ??= $c->property_id ? $this->properties->titles([$c->property_id]) : [];
        $row = [
            'id' => $c->id, 'reference' => $c->reference, 'verification_code' => $c->verification_code,
            'template' => $c->template, 'template_name' => Templates::name($c->template), 'language' => $c->language, 'status' => $c->status,
            'property_id' => $c->property_id, 'property_title' => $c->property_id ? ($titles[$c->property_id] ?? null) : null,
            'commercial' => $c->commercial ? ['id' => $c->commercial->id, 'name' => $c->commercial->name] : null,
            'client_name' => $c->value('p2_nom') ?: $c->value('p1_nom') ?: null,
            'amount_cents' => $c->amount_cents, 'starts_on' => $c->starts_on?->toDateString(), 'ends_on' => $c->ends_on?->toDateString(),
            'printed_at' => $c->printed_at?->toIso8601String(), 'signed_at' => $c->signed_at?->toIso8601String(), 'signed_via' => $c->signed_via,
            'has_scan' => (bool) $c->scan_path, 'finance_entry_id' => $c->financial_entry_id,
            'created_at' => $c->created_at?->toIso8601String(),
            'signers' => $c->signers->map(fn (ContractSigner $s) => [
                'id' => $s->id, 'slot' => $s->slot, 'name' => $s->name, 'phone' => $s->phone, 'channel' => $s->channel,
                'sent_at' => $s->sent_at?->toIso8601String(), 'expires_at' => $s->expires_at?->toIso8601String(),
                'opened_at' => $s->opened_at?->toIso8601String(), 'open_count' => $s->open_count, 'signed_at' => $s->signed_at?->toIso8601String(),
                'has_identity_back' => count($s->identity_paths ?? []) > 1,
                'signature' => $full && $s->signature_path && Storage::disk('local')->exists($s->signature_path)
                    ? 'data:image/png;base64,'.base64_encode(Storage::disk('local')->get($s->signature_path)) : null,
            ])->values()->all(),
        ];
        if ($full) {
            $row['data'] = $c->data;
        }

        return $row;
    }
}
