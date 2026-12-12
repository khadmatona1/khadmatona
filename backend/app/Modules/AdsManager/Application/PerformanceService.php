<?php

namespace App\Modules\AdsManager\Application;

use App\Models\User;
use App\Modules\AdsManager\Domain\Enums\ProspectStatus;
use App\Modules\AdsManager\Domain\Models\Ad;
use App\Modules\AdsManager\Domain\Models\AdCampaign;
use App\Modules\AdsManager\Domain\Models\AdChangeRequest;
use App\Modules\AdsManager\Domain\Models\AdProspect;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Every figure of the dashboard, the creatives page, the funnel and the
 * agents table. Meta figures come from ads_insights_daily (converted to DH
 * with each account's fx_rate_to_mad); CRM figures from ads_prospects.
 * Cost ratios only divide ad spend by prospects that an ad brought
 * (attributed); unattributed prospects are reported on their own.
 */
class PerformanceService
{
    public const MIN_PROSPECTS_FOR_RANKING = 30;

    /** @param  array<string, mixed>  $f  filters: from, to, account_id, campaign_id, ad_id, platform, user_id, service */
    public function dashboard(array $f): array
    {
        $meta = $this->metaTotals($f);
        $crm = $this->crmTotals($this->prospects($f, attributedOnly: true)->get());
        $unattributed = $this->prospects($f, attributedOnly: false)->whereNull('ad_external_id')->whereNull('campaign_external_id')->count();
        $spend = $meta['spend_mad_cents'];

        return [
            'meta' => $meta + [
                'active_campaigns' => $this->campaignScope($f)->where('status', 'ACTIVE')->count(),
                'cpm_cents' => $meta['impressions'] ? (int) round($spend / $meta['impressions'] * 1000) : null,
                'cpc_cents' => $meta['clicks'] ? (int) round($spend / $meta['clicks']) : null,
                'ctr' => $meta['impressions'] ? round($meta['clicks'] / $meta['impressions'] * 100, 2) : null,
                'cost_per_conversation_cents' => $meta['conversations'] ? (int) round($spend / $meta['conversations']) : null,
            ],
            'crm' => $crm + [
                'unattributed' => $unattributed,
                'cost_per_prospect_cents' => $crm['prospects'] ? (int) round($spend / $crm['prospects']) : null,
                'cost_per_qualified_cents' => $crm['qualified'] ? (int) round($spend / $crm['qualified']) : null,
                'cac_cents' => $crm['converted'] ? (int) round($spend / $crm['converted']) : null,
                'roas' => $spend ? round($crm['revenue_cents'] / $spend, 2) : null,
            ],
            'funnel' => $this->funnel($meta, $crm),
            'timeseries' => $this->timeseries($f),
            'platforms' => $this->platformSplit($f),
            'channels' => $this->prospects($f, attributedOnly: false)->get()->groupBy(fn ($p) => $p->ad_external_id || $p->campaign_external_id ? ($p->platform ?? 'inconnu') : 'non_attribue')
                ->map->count()->all(),
            'campaigns' => $this->campaignRows($f),
            'notes' => array_values(array_filter([
                ! empty($f['user_id']) ? 'Les chiffres Meta ne sont pas filtrables par collaborateur : seule la partie CRM est filtrée.' : null,
                ! empty($f['platform']) ? 'Filtre plateforme appliqué aux deux sources (répartition publisher_platform de Meta).' : null,
            ])),
        ];
    }

    /** @param  array<string, mixed>  $f */
    public function metaTotals(array $f): array
    {
        $row = $this->insights($f)->selectRaw('COALESCE(SUM(i.spend_cents * acc.fx_rate_to_mad),0) as spend, COALESCE(SUM(i.impressions),0) as impressions,
            COALESCE(SUM(i.reach),0) as reach, COALESCE(SUM(i.clicks),0) as clicks, COALESCE(SUM(i.conversations),0) as conversations, COALESCE(SUM(i.meta_leads),0) as meta_leads')->first();

        return [
            'spend_mad_cents' => (int) round((float) $row->spend),
            'impressions' => (int) $row->impressions,
            'reach' => (int) $row->reach,
            'clicks' => (int) $row->clicks,
            'conversations' => (int) $row->conversations,
            'meta_leads' => (int) $row->meta_leads,
        ];
    }

    /** @param  Collection<int, AdProspect>  $prospects */
    public function crmTotals(Collection $prospects): array
    {
        $pending = [ProspectStatus::New->value, ProspectStatus::ToContact->value, ProspectStatus::Contacted->value, ProspectStatus::Qualifying->value, ProspectStatus::NoAnswer->value, ProspectStatus::Callback->value];
        $total = $prospects->count();
        $qualified = $prospects->whereNotNull('qualified_at')->count();
        $conversationIds = $prospects->pluck('conversation_id')->filter()->values();

        return [
            'prospects' => $total,
            'conversations_received' => $prospects->where('channel', 'whatsapp')->count(),
            'messages_received' => $conversationIds->isEmpty() ? 0 : DB::table('whatsapp_messages')->whereIn('conversation_id', $conversationIds)->where('direction', 'inbound')->count(),
            'qualified' => $qualified,
            'disqualified' => $prospects->where('status', ProspectStatus::Disqualified->value)->count(),
            'pending' => $prospects->whereIn('status', $pending)->count(),
            'lost' => $prospects->where('status', ProspectStatus::Lost->value)->count(),
            'qualification_rate' => $total ? round($qualified / $total * 100, 1) : null,
            'appointments' => $prospects->whereNotNull('appointment_at')->count(),
            'visits' => $prospects->whereNotNull('visited_at')->count(),
            'negotiations' => $prospects->filter(fn ($p) => in_array($p->status, ['negotiation', 'converted'], true))->count(),
            'converted' => $prospects->whereNotNull('converted_at')->count(),
            'revenue_cents' => (int) $prospects->whereNotNull('converted_at')->sum('revenue_cents'),
            // Where the commercials put these conversations in the WhatsApp CRM (nouveau, pas_de_reponse_1, ...).
            'crm' => $conversationIds->isEmpty() ? (object) [] : (object) DB::table('whatsapp_conversations')->whereIn('id', $conversationIds)
                ->selectRaw('crm_status, COUNT(*) as n')->groupBy('crm_status')->pluck('n', 'crm_status')->map(fn ($n) => (int) $n)->all(),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function funnel(array $meta, array $crm): array
    {
        $stages = [
            ['key' => 'conversations', 'label' => 'Conversations (Meta)', 'count' => $meta['conversations'] ?: $crm['conversations_received']],
            ['key' => 'prospects', 'label' => 'Prospects uniques', 'count' => $crm['prospects']],
            ['key' => 'qualified', 'label' => 'Leads qualifiés', 'count' => $crm['qualified']],
            ['key' => 'appointments', 'label' => 'Rendez-vous', 'count' => $crm['appointments']],
            ['key' => 'visits', 'label' => 'Visites', 'count' => $crm['visits']],
            ['key' => 'negotiations', 'label' => 'Négociations', 'count' => $crm['negotiations']],
            ['key' => 'converted', 'label' => 'Clients convertis', 'count' => $crm['converted']],
        ];
        $spend = $meta['spend_mad_cents'];
        foreach ($stages as $i => &$s) {
            $prev = $i > 0 ? $stages[$i - 1]['count'] : null;
            $s['rate'] = $prev ? round($s['count'] / $prev * 100, 1) : null;
            $s['cost_cents'] = $s['count'] ? (int) round($spend / $s['count']) : null;
        }

        return $stages;
    }

    /** @param  array<string, mixed>  $f  @return list<array<string, mixed>> */
    private function timeseries(array $f): array
    {
        $spend = $this->insights($f)->selectRaw('i.date as d, SUM(i.spend_cents * acc.fx_rate_to_mad) as spend')->groupBy('i.date')->pluck('spend', 'd');
        $prospects = $this->prospects($f, attributedOnly: true)->get();
        $byContact = $prospects->groupBy(fn ($p) => $p->first_contact_at?->toDateString())->map->count();
        $byQualified = $prospects->whereNotNull('qualified_at')->groupBy(fn ($p) => $p->qualified_at->toDateString())->map->count();
        $rows = [];
        for ($d = strtotime($f['from']); $d <= strtotime($f['to']); $d += 86400) {
            $key = date('Y-m-d', $d);
            $spendKey = $spend->keys()->first(fn ($k) => str_starts_with((string) $k, $key));
            $rows[] = ['date' => $key, 'spend_mad_cents' => (int) round((float) ($spendKey !== null ? $spend[$spendKey] : 0)),
                'prospects' => (int) ($byContact[$key] ?? 0), 'qualified' => (int) ($byQualified[$key] ?? 0)];
        }

        return $rows;
    }

    /** @param  array<string, mixed>  $f */
    private function platformSplit(array $f): array
    {
        return $this->insights($f)->selectRaw('i.platform as p, SUM(i.spend_cents * acc.fx_rate_to_mad) as spend')->groupBy('i.platform')->get()
            ->mapWithKeys(fn ($r) => [$r->p => (int) round((float) $r->spend)])->all();
    }

    /** @param  array<string, mixed>  $f  @return list<array<string, mixed>> */
    public function campaignRows(array $f): array
    {
        $spend = $this->insights($f)->selectRaw('i.campaign_id as c, SUM(i.spend_cents) as spend, SUM(i.spend_cents * acc.fx_rate_to_mad) as spend_mad, SUM(i.conversations) as conv, SUM(i.impressions) as imp, SUM(i.clicks) as clicks')
            ->groupBy('i.campaign_id')->get()->keyBy('c');
        $prospects = $this->prospects($f, attributedOnly: true)->get()->groupBy('campaign_id');
        $pending = AdChangeRequest::where('status', 'pending')->get()->groupBy('campaign_id');

        return $this->campaignScope($f)->with('account:id,name,currency')->orderByRaw("CASE WHEN status = 'ACTIVE' THEN 0 ELSE 1 END")->orderByDesc('id')->get()
            // A deleted campaign stays listed only when it has spend to account for.
            ->filter(fn (AdCampaign $c) => $c->status !== 'DELETED' || isset($spend[$c->id]))
            ->map(function (AdCampaign $c) use ($spend, $prospects, $pending) {
                $s = $spend[$c->id] ?? null;
                $crm = $this->crmTotals($prospects[$c->id] ?? collect());
                $mad = (int) round((float) ($s->spend_mad ?? 0));

                return [
                    'id' => $c->id, 'external_id' => $c->external_id, 'name' => $c->name, 'objective' => $c->objective,
                    'status' => $c->status, 'effective_status' => $c->effective_status, 'account' => $c->account?->name, 'currency' => $c->account?->currency,
                    'daily_budget_cents' => $c->daily_budget_cents, 'lifetime_budget_cents' => $c->lifetime_budget_cents,
                    'start_time' => $c->start_time?->toIso8601String(), 'stop_time' => $c->stop_time?->toIso8601String(),
                    'special_ad_categories' => $c->special_ad_categories ?? [], 'service' => $c->service, 'allocation' => $c->allocation, 'property_id' => $c->property_id,
                    'created_in_app' => $c->created_in_app,
                    'spend_cents' => (int) ($s->spend ?? 0), 'spend_mad_cents' => $mad, 'conversations' => (int) ($s->conv ?? 0),
                    'impressions' => (int) ($s->imp ?? 0), 'clicks' => (int) ($s->clicks ?? 0),
                    'prospects' => $crm['prospects'], 'qualified' => $crm['qualified'], 'converted' => $crm['converted'], 'revenue_cents' => $crm['revenue_cents'],
                    'disqualified' => $crm['disqualified'], 'messages_received' => $crm['messages_received'], 'crm' => $crm['crm'],
                    'cost_per_qualified_cents' => $crm['qualified'] ? (int) round($mad / $crm['qualified']) : null,
                    'roas' => $mad ? round($crm['revenue_cents'] / $mad, 2) : null,
                    'pending_requests' => ($pending[$c->id] ?? collect())->map(fn ($r) => ['id' => $r->id, 'type' => $r->type, 'payload' => $r->payload])->values()->all(),
                ];
            })->values()->all();
    }

    /** @param  array<string, mixed>  $f  @return list<array<string, mixed>> */
    public function creatives(array $f): array
    {
        $ads = Ad::query()->whereIn('campaign_id', $this->campaignScope($f)->select('id'))->with('campaign:id,name')->get();
        $keyOf = fn (Ad $ad) => $ad->creative_external_id ?: 'ad-'.$ad->id;
        $adKey = $ads->mapWithKeys(fn (Ad $ad) => [$ad->id => $keyOf($ad)]);
        $spend = $this->insights($f)->selectRaw('i.ad_id as a, SUM(i.spend_cents * acc.fx_rate_to_mad) as spend, SUM(i.conversations) as conv, SUM(i.impressions) as imp, SUM(i.clicks) as clicks')
            ->groupBy('i.ad_id')->get();
        $prospects = $this->prospects($f, attributedOnly: true)->whereNotNull('ad_id')->get();

        return $ads->groupBy($keyOf)->map(function (Collection $group, string $key) use ($spend, $prospects) {
            $ids = $group->pluck('id')->all();
            $first = $group->sortBy('launched_at')->first();
            $s = $spend->whereIn('a', $ids);
            $mad = (int) round((float) $s->sum('spend'));
            $conv = (int) $s->sum('conv');
            $crm = $this->crmTotals($prospects->whereIn('ad_id', $ids)->values());
            $rate = $crm['prospects'] ? $crm['qualified'] / $crm['prospects'] : 0;
            $convRate = $crm['prospects'] ? $crm['converted'] / $crm['prospects'] : 0;
            $roas = $mad ? $crm['revenue_cents'] / $mad : 0;
            $cpq = $crm['qualified'] ? $mad / $crm['qualified'] : null;
            $enough = $crm['prospects'] >= self::MIN_PROSPECTS_FOR_RANKING;

            return [
                'key' => $key, 'ad_ids' => $ids, 'name' => $first->name, 'campaign' => $first->campaign?->name, 'type' => $first->creative_type ?? 'inconnu',
                'title' => $first->title, 'body' => $first->body, 'thumbnail_url' => $first->thumbnail_url, 'status' => $group->contains('status', 'ACTIVE') ? 'ACTIVE' : $first->status,
                'launched_at' => $group->min('launched_at')?->toIso8601String(),
                'spend_mad_cents' => $mad, 'conversations' => $conv, 'impressions' => (int) $s->sum('imp'), 'clicks' => (int) $s->sum('clicks'),
                'prospects' => $crm['prospects'], 'qualified' => $crm['qualified'], 'disqualified' => $crm['disqualified'],
                'appointments' => $crm['appointments'], 'visits' => $crm['visits'], 'converted' => $crm['converted'], 'revenue_cents' => $crm['revenue_cents'],
                'messages_received' => $crm['messages_received'], 'crm' => $crm['crm'],
                'cost_per_message_cents' => $conv ? (int) round($mad / $conv) : null,
                'cost_per_qualified_cents' => $cpq !== null ? (int) round($cpq) : null,
                'qualification_rate' => $crm['prospects'] ? round($rate * 100, 1) : null,
                'conversion_rate' => $crm['prospects'] ? round($convRate * 100, 1) : null,
                'roas' => $mad ? round($roas, 2) : null,
                'reliable' => $enough,
                // Commercial score: quality and outcome first, never cost per message alone; null below the volume floor.
                'commercial_score' => $enough ? round($rate * 40 + $convRate * 400 + min($roas, 40) + ($cpq ? min(2000000 / $cpq, 40) : 0), 1) : null,
            ];
        })->sortByDesc(fn ($c) => [$c['reliable'] ? 1 : 0, $c['commercial_score'] ?? 0, $c['prospects']])->values()->all();
    }

    /** @param  array<string, mixed>  $f  @return list<array<string, mixed>> */
    public function agents(array $f): array
    {
        $prospects = $this->prospects($f, attributedOnly: false)->whereNotNull('assigned_user_id')->get()->groupBy('assigned_user_id');
        $names = DB::table('users')->whereIn('id', $prospects->keys())->pluck('name', 'id');

        return $prospects->map(function (Collection $rows, $userId) use ($names) {
            $crm = $this->crmTotals($rows);
            $responses = $rows->filter(fn ($p) => $p->first_response_at && $p->first_contact_at)
                ->map(fn ($p) => max(0, $p->first_contact_at->diffInMinutes($p->first_response_at)));

            return [
                'user_id' => (int) $userId, 'name' => $names[$userId] ?? "Utilisateur #{$userId}",
                'assigned' => $crm['prospects'],
                'contacted' => $rows->whereNotIn('status', ['new', 'to_contact'])->count(),
                'avg_first_response_minutes' => $responses->isEmpty() ? null : (int) round($responses->avg()),
                'qualified' => $crm['qualified'], 'disqualified' => $crm['disqualified'], 'appointments' => $crm['appointments'],
                'visits' => $crm['visits'], 'converted' => $crm['converted'], 'revenue_cents' => $crm['revenue_cents'],
                'conversion_rate' => $crm['prospects'] ? round($crm['converted'] / $crm['prospects'] * 100, 1) : null,
                'qualification_rate' => $crm['qualification_rate'],
            ];
        })->sortByDesc('assigned')->values()->all();
    }

    /** Monthly Meta spend vs ad invoices recorded in Finance, and the analytic split (spec §14). */
    public function finance(array $f): array
    {
        $months = [];
        for ($i = 5; $i >= 0; $i--) {
            $start = now()->startOfMonth()->subMonths($i);
            $mf = ['from' => $start->toDateString(), 'to' => $start->copy()->endOfMonth()->toDateString()];
            $finance = (int) DB::table('finance_expenses as e')->join('finance_expense_categories as c', 'c.id', '=', 'e.category_id')
                ->where('c.slug', 'publicite-et-marketing')->whereNull('e.deleted_at')->where('e.status', '!=', 'rejected')
                ->whereBetween('e.paid_on', [$mf['from'], $mf['to']])->sum('e.amount');
            $meta = $this->metaTotals($mf)['spend_mad_cents'];
            $months[] = ['month' => $start->format('Y-m'), 'meta_spend_mad_cents' => $meta, 'finance_invoices_cents' => $finance, 'difference_cents' => $meta - $finance];
        }
        $rows = collect($this->campaignRows($f));
        $properties = DB::table('properties')->whereIn('id', $rows->pluck('property_id')->filter())->pluck('title', 'id');

        return [
            'months' => $months,
            'allocation' => $rows->groupBy('allocation')->map(fn ($g) => (int) $g->sum('spend_mad_cents'))->all(),
            'services' => $rows->groupBy(fn ($r) => $r['service'] ?? 'non_defini')->map(fn ($g) => [
                'spend_mad_cents' => (int) $g->sum('spend_mad_cents'), 'revenue_cents' => (int) $g->sum('revenue_cents'),
            ])->all(),
            'properties' => $rows->whereNotNull('property_id')->groupBy('property_id')->map(fn ($g, $id) => [
                'property_id' => (int) $id, 'title' => $this->title($properties[$id] ?? null) ?? "Bien #{$id}",
                'spend_mad_cents' => (int) $g->sum('spend_mad_cents'), 'revenue_cents' => (int) $g->sum('revenue_cents'),
                'rebilled_to_owner' => $g->contains('allocation', 'owner'),
            ])->values()->all(),
            'rule' => "La dépense Meta sert à l'analyse ; la comptabilité ne retient que les factures Meta saisies dans Finance (catégorie « Publicité et marketing »). Rien n'est importé automatiquement en dépense, donc rien n'est compté deux fois.",
        ];
    }

    private function title(mixed $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $decoded = is_string($raw) ? json_decode($raw, true) : $raw;

        return is_array($decoded) ? ($decoded['fr'] ?? reset($decoded) ?: null) : (string) $raw;
    }

    /** @param  array<string, mixed>  $f */
    private function insights(array $f): \Illuminate\Database\Query\Builder
    {
        $q = DB::table('ads_insights_daily as i')
            ->join('ads_campaigns as c', 'c.id', '=', 'i.campaign_id')
            ->join('ads_accounts as acc', 'acc.id', '=', 'c.account_id')
            ->whereBetween('i.date', [$f['from'], $f['to']]);
        if (! empty($f['account_id'])) {
            $q->where('c.account_id', $f['account_id']);
        }
        if (! empty($f['campaign_id'])) {
            $q->where('i.campaign_id', $f['campaign_id']);
        }
        if (! empty($f['ad_id'])) {
            $q->whereIn('i.ad_id', $this->adIds((int) $f['ad_id']));
        }
        if (! empty($f['service'])) {
            $q->where('c.service', $f['service']);
        }
        if (! empty($f['platform'])) {
            $q->where('i.platform', $f['platform']);
        }

        return $q;
    }

    /** All ads sharing the selected ad's creative (the creative filter). @return list<int> */
    private function adIds(int $adId): array
    {
        $creative = Ad::whereKey($adId)->value('creative_external_id');

        return $creative ? Ad::where('creative_external_id', $creative)->pluck('id')->all() : [$adId];
    }

    /** @param  array<string, mixed>  $f */
    public function prospects(array $f, bool $attributedOnly): Builder
    {
        $q = AdProspect::query()->whereBetween('first_contact_at', [$f['from'].' 00:00:00', $f['to'].' 23:59:59']);
        if ($attributedOnly) {
            $q->where(fn ($w) => $w->whereNotNull('ad_external_id')->orWhereNotNull('campaign_external_id'));
        }
        if (! empty($f['campaign_id'])) {
            $q->where('campaign_id', $f['campaign_id']);
        }
        if (! empty($f['account_id'])) {
            $q->whereIn('campaign_id', AdCampaign::where('account_id', $f['account_id'])->select('id'));
        }
        if (! empty($f['ad_id'])) {
            $q->whereIn('ad_id', $this->adIds((int) $f['ad_id']));
        }
        if (! empty($f['platform'])) {
            $q->where('platform', $f['platform']);
        }
        if (! empty($f['user_id'])) {
            $q->where('assigned_user_id', $f['user_id']);
        }
        if (! empty($f['service'])) {
            $q->where('service', $f['service']);
        }
        if (! empty($f['viewer']) && $f['viewer'] instanceof User && ! AdsAccess::seesAllProspects($f['viewer'])) {
            $q->where('assigned_user_id', $f['viewer']->id);
        }

        return $q;
    }

    /** @param  array<string, mixed>  $f */
    private function campaignScope(array $f): Builder
    {
        $q = AdCampaign::query();
        if (! empty($f['account_id'])) {
            $q->where('account_id', $f['account_id']);
        }
        if (! empty($f['campaign_id'])) {
            $q->whereKey($f['campaign_id']);
        }
        if (! empty($f['service'])) {
            $q->where('service', $f['service']);
        }

        return $q;
    }
}
