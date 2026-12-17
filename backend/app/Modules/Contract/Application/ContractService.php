<?php

namespace App\Modules\Contract\Application;

use App\Core\Support\Contracts\FeeLedger;
use App\Models\User;
use App\Modules\Contract\Domain\Models\Contract;
use App\Modules\Contract\Domain\Models\ContractDocument;
use App\Modules\Contract\Domain\Models\ContractSigner;
use App\Modules\Contract\Domain\Templates;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ContractService
{
    public const LINK_DAYS = 7;

    private const LEASES = ['bail', 'bail_meuble'];

    private const MANDATES = ['mandat_vente', 'mandat_loc', 'conciergerie'];

    public function __construct(private readonly FeeLedger $fees) {}

    public static function seesAll(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Manager']);
    }

    public function scope(Builder $query, User $user): Builder
    {
        if (! self::seesAll($user)) {
            $query->where(fn ($q) => $q->where('commercial_id', $user->id)->orWhere('created_by', $user->id));
        }

        return $query;
    }

    public function canAccess(Contract $contract, User $user): bool
    {
        return self::seesAll($user) || $contract->commercial_id === $user->id || $contract->created_by === $user->id;
    }

    public function create(array $input, User $actor): Contract
    {
        return DB::transaction(function () use ($input, $actor) {
            $contract = new Contract([
                'reference' => 'TMP-'.Str::random(20),
                'verification_code' => $this->newCode(),
                'template' => $input['template'],
                'language' => $input['language'] ?? 'fr',
                'status' => 'draft',
                'data' => $input['data'] ?? [],
                'property_id' => $input['property_id'] ?? null,
                'commercial_id' => self::seesAll($actor) && ! empty($input['commercial_id']) ? (int) $input['commercial_id'] : $actor->id,
                'created_by' => $actor->id,
            ]);
            $this->derive($contract);
            $contract->save();
            $contract->update(['reference' => sprintf('KH-CTR-%s-%04d', now()->year, $contract->id)]);

            return $contract;
        });
    }

    public function update(Contract $contract, array $input, User $actor): Contract
    {
        if ($contract->status === 'signed') {
            throw ValidationException::withMessages(['status' => 'Un contrat signé ne peut plus être modifié.']);
        }
        $contract->fill(array_intersect_key($input, array_flip(['language', 'data', 'property_id'])));
        if (self::seesAll($actor) && ! empty($input['commercial_id'])) {
            $contract->commercial_id = (int) $input['commercial_id'];
        }
        $this->derive($contract);
        $contract->save();

        return $contract;
    }

    /** Copies the dates and the main amount out of the JSON values. */
    public function derive(Contract $contract): void
    {
        $date = function (string $key) use ($contract): ?CarbonImmutable {
            $value = $contract->value($key);

            return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? CarbonImmutable::parse($value) : null;
        };
        $months = (int) self::number($contract->value('duree_mois'));
        $start = $date('date_debut') ?? (in_array($contract->template, self::MANDATES, true) ? $date('date_acte') : null);
        $end = $date('date_fin') ?? ($start && $months > 0 ? $start->addMonthsNoOverflow($months)->subDay() : null);
        $contract->starts_on = $start?->toDateString();
        $contract->ends_on = $end?->toDateString();

        $amount = match (true) {
            $contract->template === 'honoraires' => self::number($contract->value('montant')) ?: self::number($contract->value('prix')) * self::number($contract->value('commission')) / 100,
            in_array($contract->template, ['bail', 'bail_meuble', 'quittance', 'mandat_loc'], true) => self::number($contract->value('loyer')),
            $contract->template === 'caution_recu' => self::number($contract->value('caution')),
            default => self::number($contract->value('prix')),
        };
        $contract->amount_cents = $amount > 0 ? (int) round($amount * 100) : null;
    }

    public static function number(string $value): float
    {
        $clean = str_replace([' ', "\u{202F}", "\u{00A0}", 'DH', 'dh', '%'], '', $value);

        return (float) str_replace(',', '.', $clean);
    }

    public function markPrinted(Contract $contract): Contract
    {
        $contract->printed_at = now();
        if ($contract->status === 'draft') {
            $contract->status = 'printed';
        }
        $contract->save();

        return $contract;
    }

    /** Creates (or reuses while still valid) the signing link of one party. */
    public function signingLink(Contract $contract, string $slot, string $channel, ?string $phone): array
    {
        if (! array_key_exists($slot, Templates::parties($contract->template))) {
            throw ValidationException::withMessages(['slot' => 'Cette partie n’existe pas dans ce modèle.']);
        }
        if (in_array($contract->status, ['signed', 'cancelled'], true)) {
            throw ValidationException::withMessages(['status' => 'Ce contrat ne peut plus être envoyé.']);
        }

        $signer = DB::transaction(function () use ($contract, $slot, $channel, $phone) {
            $signer = ContractSigner::query()->where('contract_id', $contract->id)->where('slot', $slot)->lockForUpdate()->first();
            if ($signer?->signed_at) {
                throw ValidationException::withMessages(['slot' => 'Cette partie a déjà signé.']);
            }
            $fresh = ! $signer || $signer->expires_at->isPast();
            $token = $fresh ? Str::random(48) : $signer->token;
            $values = [
                'name' => $contract->value($slot.'_nom') ?: null,
                'phone' => $phone ?: ($contract->value($slot.'_tel') ?: null),
                'channel' => $channel, 'sent_at' => now(),
            ];
            if ($fresh) {
                $values += ['token' => $token, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays(self::LINK_DAYS), 'opened_at' => null, 'open_count' => 0];
            }
            $signer = $signer ? tap($signer)->update($values) : ContractSigner::create([...$values, 'contract_id' => $contract->id, 'slot' => $slot]);
            if (in_array($contract->status, ['draft', 'printed', 'expired'], true)) {
                $contract->update(['status' => 'pending']);
            }

            return $signer;
        });

        return ['signer' => $signer, 'url' => rtrim((string) config('app.frontend_url'), '/').'/signer/'.$signer->token];
    }

    public function findSigner(string $token): ContractSigner
    {
        return ContractSigner::query()->with('contract')->where('token_hash', hash('sha256', $token))->whereHas('contract')->firstOrFail();
    }

    public function sign(ContractSigner $signer, string $signatureDataUrl, UploadedFile $front, ?UploadedFile $back, ?string $ip, ?string $agent): ContractSigner
    {
        $png = base64_decode(substr($signatureDataUrl, strlen('data:image/png;base64,')), true);
        if ($png === false || ! str_starts_with($png, "\x89PNG\r\n\x1a\n")) {
            throw ValidationException::withMessages(['signature' => 'Signature invalide.']);
        }
        $dir = 'contracts/'.$signer->contract_id.'/'.$signer->slot;
        $paths = [$front->storeAs($dir, 'identity-front.'.$front->extension(), 'local')];
        if ($back) {
            $paths[] = $back->storeAs($dir, 'identity-back.'.$back->extension(), 'local');
        }
        Storage::disk('local')->put($dir.'/signature.png', $png);

        return DB::transaction(function () use ($signer, $dir, $paths, $ip, $agent) {
            $locked = ContractSigner::query()->lockForUpdate()->findOrFail($signer->id);
            if ($locked->signed_at) {
                return $locked;
            }
            $locked->update([
                'signed_at' => now(), 'signature_path' => $dir.'/signature.png', 'identity_paths' => array_values(array_filter($paths)),
                'signed_ip' => $ip, 'signed_user_agent' => Str::limit((string) $agent, 490, ''),
            ]);
            $contract = Contract::query()->lockForUpdate()->findOrFail($locked->contract_id);
            $signedSlots = ContractSigner::query()->where('contract_id', $contract->id)->whereNotNull('signed_at')->pluck('slot')->all();
            if (array_diff(array_keys(Templates::parties($contract->template)), $signedSlots) === []) {
                $this->finalize($contract, 'online');
            }

            return $locked;
        });
    }

    public function attachScan(Contract $contract, UploadedFile $file, User $actor): Contract
    {
        $path = $file->storeAs('contracts/'.$contract->id, 'scan-'.now()->format('YmdHis').'.'.$file->extension(), 'local');
        ContractDocument::create([
            'property_id' => $contract->property_id, 'contract_id' => $contract->id, 'category' => 'contract',
            'label' => Templates::name($contract->template).' signé · '.$contract->reference, 'path' => $path,
            'mime' => $file->getMimeType(), 'size' => $file->getSize(), 'uploaded_by' => $actor->id,
        ]);

        return DB::transaction(function () use ($contract, $path) {
            $locked = Contract::query()->lockForUpdate()->findOrFail($contract->id);
            $locked->scan_path = $path;
            $locked->save();
            if ($locked->status !== 'signed') {
                $this->finalize($locked, 'paper');
            }

            return $locked->fresh();
        });
    }

    /** Signed: books the agency fee in Finance once (honoraires only). */
    private function finalize(Contract $contract, string $via): void
    {
        $contract->status = 'signed';
        $contract->signed_at = now();
        $contract->signed_via = $via;
        if ($contract->template === 'honoraires' && $contract->amount_cents > 0 && ! $contract->financial_entry_id) {
            $contract->financial_entry_id = $this->fees->recordFee(
                'Honoraires · '.$contract->reference.($contract->value('p1_nom') ? ' · '.$contract->value('p1_nom') : ''),
                $contract->amount_cents, now()->toDateString(), $contract->property_id, $contract->commercial_id, $contract->created_by,
                'Créé automatiquement par le module Contrats.',
            );
        }
        $contract->save();
    }

    /** Marks unsigned contracts whose every link has expired. */
    public function expireStale(): int
    {
        $ids = Contract::query()->where('status', 'pending')
            ->whereDoesntHave('signers', fn ($q) => $q->whereNull('signed_at')->where('expires_at', '>', now()))
            ->whereHas('signers', fn ($q) => $q->whereNull('signed_at'))
            ->pluck('id');

        return $ids->isEmpty() ? 0 : Contract::query()->whereIn('id', $ids)->update(['status' => 'expired']);
    }

    private function newCode(): string
    {
        do {
            $code = strtoupper(Str::of(Str::random(16))->replaceMatches('/[^A-Za-z2-9]|[IOlo]/', '')->substr(0, 10));
        } while (strlen($code) < 10 || Contract::withTrashed()->where('verification_code', $code)->exists());

        return $code;
    }

    /**
     * What needs attention today, computed from the contracts themselves.
     *
     * @return array<int, array{key: string, level: string, kind: string, title: string, detail: string, contract_id: int, reference: string, commercial_id: ?int}>
     */
    public function alerts(?User $user = null): array
    {
        $today = CarbonImmutable::now(config('app.business_timezone'))->startOfDay();
        $query = Contract::query()->with('signers')->whereIn('status', ['printed', 'pending', 'signed', 'expired']);
        if ($user) {
            $this->scope($query, $user);
        }
        $contracts = $query->get();
        $receipts = Contract::query()->where('template', 'quittance')->where('created_at', '>=', $today->startOfMonth()->utc())
            ->get(['property_id', 'data'])->map(fn ($c) => $c->property_id ? 'p'.$c->property_id : 'n'.mb_strtolower(trim($c->data['p2_nom'] ?? '')))->flip();

        $alerts = [];
        $add = function (Contract $c, string $key, string $level, string $kind, string $title, string $detail) use (&$alerts) {
            $alerts[] = ['key' => $key, 'level' => $level, 'kind' => $kind, 'title' => $title, 'detail' => $detail, 'contract_id' => $c->id, 'reference' => $c->reference, 'commercial_id' => $c->commercial_id];
        };
        foreach ($contracts as $c) {
            $who = $c->value('p2_nom') ?: $c->value('p1_nom') ?: '—';
            $where = $c->value('bien_adresse') ?: $c->value('bien_type');
            $active = $c->status !== 'expired';
            if ($active && in_array($c->template, self::LEASES, true) && $c->ends_on) {
                $days = (int) $today->diffInDays($c->ends_on, false);
                if ($days >= 0 && $days <= 60) {
                    $add($c, 'lease_end:'.$c->ends_on->toDateString(), $days <= 30 ? 'red' : 'orange', 'Fin de bail dans '.$days.' j', $who.($where ? ' · '.$where : ''), 'Le bail finit le '.$c->ends_on->format('d/m/Y').' : renouveler ou chercher un locataire.');
                }
            }
            if ($active && in_array($c->template, self::MANDATES, true) && $c->ends_on) {
                $days = (int) $today->diffInDays($c->ends_on, false);
                if ($days >= 0 && $days <= 15) {
                    $add($c, 'mandate_end:'.$c->ends_on->toDateString(), 'orange', 'Mandat qui expire', Templates::name($c->template).' · '.($c->value('p1_nom') ?: '—'), 'Expire le '.$c->ends_on->format('d/m/Y').' ('.$days.' j restants).');
                }
            }
            if ($c->status === 'signed' && $c->template === 'bail' && $c->starts_on) {
                $next = $c->starts_on;
                while ($next->lessThan($today)) {
                    $next = $next->addYears(3);
                }
                $days = (int) $today->diffInDays($next, false);
                if ($next->greaterThan($c->starts_on) && $days <= 30) {
                    $add($c, 'revision:'.$next->toDateString(), 'blue', 'Révision du loyer possible', $who.($where ? ' · '.$where : ''), 'Tous les 3 ans (loi 07-03, 8 % max) · à partir du '.$next->format('d/m/Y').'.');
                }
            }
            if (in_array($c->status, ['signed', 'printed'], true) && $c->template === 'bail' && $c->starts_on && $c->starts_on->lessThanOrEqualTo($today)
                && (! $c->ends_on || $c->ends_on->greaterThanOrEqualTo($today))) {
                $day = (int) self::number($c->value('jour_paiement')) ?: 5;
                $keyFor = $c->property_id ? 'p'.$c->property_id : 'n'.mb_strtolower($c->value('p2_nom'));
                if ($today->day > $day + 3 && ! $receipts->has($keyFor)) {
                    $add($c, 'rent:'.$today->format('Y-m'), 'red', 'Loyer non encaissé', $who.' · '.($c->value('loyer') ? $c->value('loyer').' DH' : ''), 'Aucune quittance ce mois-ci (échéance le '.$day.').');
                }
            }
            foreach ($c->signers as $s) {
                if (! $s->signed_at && $s->sent_at && $s->expires_at->isFuture() && $s->sent_at->lessThan(now()->subHours(48))) {
                    $add($c, 'unsigned:'.$s->slot.':'.$s->sent_at->toDateString(), 'red', 'Signature pas faite', Templates::name($c->template).' · '.($s->name ?: '—'), 'Envoyé par '.($s->channel ?: 'lien').' le '.$s->sent_at->timezone(config('app.business_timezone'))->format('d/m H:i').($s->open_count ? ', ouvert '.$s->open_count.' fois' : ', jamais ouvert').'.');
                }
            }
            if ($c->status === 'expired') {
                $add($c, 'expired', 'orange', 'Lien de signature expiré', Templates::name($c->template).' · '.$who, 'Renvoyez le lien ou faites signer sur papier.');
            }
        }
        $rank = ['red' => 0, 'orange' => 1, 'blue' => 2];
        usort($alerts, fn ($a, $b) => $rank[$a['level']] <=> $rank[$b['level']]);

        return $alerts;
    }

    public function stats(User $user, CarbonImmutable $month): array
    {
        $from = $month->startOfMonth();
        $to = $month->endOfMonth();
        $base = $this->scope(Contract::query(), $user)->whereBetween('created_at', [$from->utc(), $to->utc()]);
        $rows = (clone $base)->with('commercial:id,name')->get(['id', 'template', 'status', 'signed_via', 'commercial_id', 'amount_cents', 'financial_entry_id']);
        $prev = $this->scope(Contract::query(), $user)->whereBetween('created_at', [$from->subMonth()->utc(), $from->subSecond()->utc()])->count();
        $fees = fn ($set) => (int) $set->where('template', 'honoraires')->where('status', 'signed')->sum('amount_cents');

        return [
            'month' => $from->format('Y-m'),
            'total' => $rows->count(),
            'previous_total' => $prev,
            'signed' => $rows->where('status', 'signed')->count(),
            'signed_online' => $rows->where('status', 'signed')->where('signed_via', 'online')->count(),
            'pending' => $rows->where('status', 'pending')->count(),
            'expired' => $rows->where('status', 'expired')->count(),
            'fees_cents' => $fees($rows),
            'by_commercial' => $rows->groupBy('commercial_id')->map(fn ($set) => [
                'name' => $set->first()->commercial?->name ?? '—', 'count' => $set->count(), 'signed' => $set->where('status', 'signed')->count(), 'fees_cents' => $fees($set),
            ])->sortByDesc('count')->values()->all(),
            'by_template' => $rows->groupBy('template')->map(fn ($set, $tpl) => ['template' => $tpl, 'name' => Templates::name($tpl), 'count' => $set->count()])->sortByDesc('count')->values()->all(),
        ];
    }
}
