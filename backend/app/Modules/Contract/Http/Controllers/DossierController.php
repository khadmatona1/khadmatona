<?php

namespace App\Modules\Contract\Http\Controllers;

use App\Core\Support\Contracts\PropertyDirectory;
use App\Core\Support\Http\ApiResponse;
use App\Modules\Contract\Application\ContractService;
use App\Modules\Contract\Domain\Models\Contract;
use App\Modules\Contract\Domain\Models\ContractDocument;
use App\Modules\Contract\Domain\Templates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** The property file: its contracts plus the papers of each party. */
class DossierController
{
    public const EXPECTED = [
        'vente' => [['owner', 'CIN du vendeur'], ['property', 'Certificat de propriété'], ['property', 'Plan cadastral'], ['property', 'Quitus fiscal'], ['client', 'CIN de l’acheteur']],
        'location' => [['owner', 'CIN du bailleur'], ['property', 'Certificat de propriété'], ['client', 'CIN du locataire'], ['client', 'Justificatif de revenus'], ['property', 'Photos de l’état des lieux']],
    ];

    public function __construct(private readonly ContractService $contracts, private readonly PropertyDirectory $properties) {}

    public function index(Request $request): JsonResponse
    {
        $rows = $this->contracts->scope(Contract::query(), $request->user())->whereNotNull('property_id')
            ->selectRaw('property_id, COUNT(*) as contracts, MAX(created_at) as last_at')->groupBy('property_id')->orderByDesc('last_at')->limit(200)->get();
        $docIds = ContractDocument::query()->whereNotNull('property_id')
            ->when(! ContractService::seesAll($request->user()), fn ($q) => $q->whereIn('property_id', $rows->pluck('property_id')))
            ->selectRaw('property_id, COUNT(*) as docs')->groupBy('property_id')->pluck('docs', 'property_id');
        $ids = $rows->pluck('property_id')->merge($docIds->keys())->unique()->values()->all();
        $titles = $this->properties->titles($ids);

        return ApiResponse::success(collect($ids)->map(fn ($id) => [
            'property_id' => (int) $id, 'title' => $titles[$id] ?? 'Bien #'.$id,
            'contracts' => (int) ($rows->firstWhere('property_id', $id)?->contracts ?? 0), 'documents' => (int) ($docIds[$id] ?? 0),
        ])->values()->all());
    }

    public function show(Request $request, int $property): JsonResponse
    {
        $contracts = $this->contracts->scope(Contract::query(), $request->user())->where('property_id', $property)->latest('id')->get();
        $this->assertPropertyAccess($request, $property);
        $docs = ContractDocument::query()->where('property_id', $property)->latest('id')->get();
        $kind = $contracts->contains(fn ($c) => (Templates::ALL[$c->template]['category'] ?? '') === 'vente') ? 'vente' : 'location';
        $parties = [];
        foreach ($contracts as $c) {
            foreach (Templates::parties($c->template) as $slot => $label) {
                if ($c->value($slot.'_nom')) {
                    $parties[$label] ??= $c->value($slot.'_nom');
                }
            }
        }
        $labels = $docs->pluck('label')->map(fn ($l) => mb_strtolower($l))->all();

        return ApiResponse::success([
            'property_id' => $property,
            'title' => $this->properties->titles([$property])[$property] ?? 'Bien #'.$property,
            'kind' => $kind,
            'parties' => collect($parties)->map(fn ($name, $label) => ['label' => $label, 'name' => $name])->values()->all(),
            'expected' => collect(self::EXPECTED[$kind])->map(fn ($e) => ['category' => $e[0], 'label' => $e[1], 'received' => in_array(mb_strtolower($e[1]), $labels, true)])->all(),
            'documents' => $docs->map(fn ($d) => ['id' => $d->id, 'category' => $d->category, 'label' => $d->label, 'mime' => $d->mime, 'size' => $d->size, 'contract_id' => $d->contract_id, 'created_at' => $d->created_at?->toIso8601String()])->all(),
            'contracts' => $contracts->map(fn ($c) => ['id' => $c->id, 'reference' => $c->reference, 'template' => $c->template, 'template_name' => Templates::name($c->template), 'status' => $c->status, 'created_at' => $c->created_at?->toIso8601String()])->all(),
        ]);
    }

    public function upload(Request $request, int $property): JsonResponse
    {
        $this->assertPropertyAccess($request, $property);
        $data = $request->validate([
            'label' => ['required', 'string', 'max:150'],
            'category' => ['required', Rule::in(ContractDocument::CATEGORIES)],
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf,webp', 'max:10240'],
        ]);
        $file = $request->file('file');
        $doc = ContractDocument::create([
            'property_id' => $property, 'category' => $data['category'], 'label' => $data['label'],
            'path' => $file->store('contract-files/'.$property, 'local'), 'mime' => $file->getMimeType(), 'size' => $file->getSize(), 'uploaded_by' => $request->user()->id,
        ]);

        return ApiResponse::success(['id' => $doc->id, 'label' => $doc->label], status: 201);
    }

    public function download(Request $request, ContractDocument $document): Response
    {
        $this->assertPropertyAccess($request, (int) $document->property_id);
        abort_unless(Storage::disk('local')->exists($document->path), 404);

        return Storage::disk('local')->response($document->path);
    }

    public function destroy(Request $request, ContractDocument $document): JsonResponse
    {
        $this->assertPropertyAccess($request, (int) $document->property_id);
        abort_unless($request->user()->hasRole('Admin') || $document->uploaded_by === $request->user()->id, 403);
        Storage::disk('local')->delete($document->path);
        $document->delete();

        return ApiResponse::success(null);
    }

    private function assertPropertyAccess(Request $request, int $property): void
    {
        if (ContractService::seesAll($request->user())) {
            return;
        }
        $own = $this->contracts->scope(Contract::query(), $request->user())->where('property_id', $property)->exists()
            || DB::table('properties')->where('id', $property)->value('commercial_id') === $request->user()->id;
        abort_unless($own, 403);
    }
}
