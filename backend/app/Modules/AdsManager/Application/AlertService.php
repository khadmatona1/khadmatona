<?php

namespace App\Modules\AdsManager\Application;

use App\Modules\AdsManager\Domain\Models\Ad;
use App\Modules\AdsManager\Domain\Models\AdAccount;
use App\Modules\AdsManager\Domain\Models\AdConnection;
use App\Modules\AdsManager\Domain\Models\AdProspect;
use Illuminate\Support\Facades\DB;

/**
 * Alerts and argued recommendations, computed from the real figures only
 * (spec §12). Nothing here changes a campaign: every recommendation is a
 * suggestion for the administrator, who decides.
 */
class AlertService
{
    public function __construct(private readonly PerformanceService $performance, private readonly MetaConnectionService $connections) {}

    /** @return list<array{level: string, type: string, title: string, why: string, recommendation: string, campaign_id?: int|null}> */
    public function alerts(): array
    {
        $alerts = [];
        $connection = AdConnection::where('platform', 'meta')->first();
        if (! $connection) {
            return [['level' => 'info', 'type' => 'not_connected', 'title' => 'Meta Ads non connecté', 'why' => "Aucune donnée publicitaire n'est disponible tant que le compte Meta n'est pas connecté.", 'recommendation' => 'Connecter le portefeuille Meta Business dans Connexions.']];
        }
        $settings = $this->connections->settings($connection);
        $dh = fn (int $cents) => number_format($cents / 100, 0, ',', ' ').' DH';

        if ($connection->status !== 'connected' || $connection->last_error) {
            $alerts[] = ['level' => 'critical', 'type' => 'api_error', 'title' => 'Erreur de connexion API Meta',
                'why' => $connection->last_error ?: 'Le token Meta doit être renouvelé.', 'recommendation' => 'Reconnecter le compte Meta dans Connexions, puis relancer la synchronisation.'];
        }
        if ($connection->token_expires_at && $connection->token_expires_at->lt(now()->addDays(7))) {
            $alerts[] = ['level' => 'warning', 'type' => 'token_expiring', 'title' => 'Token Meta bientôt expiré',
                'why' => 'Le token expire le '.$connection->token_expires_at->format('d/m/Y').'.', 'recommendation' => 'Reconnecter avec Facebook, ou utiliser un token d’utilisateur système qui n’expire pas.'];
        }

        $f30 = ['from' => now()->subDays(29)->toDateString(), 'to' => now()->toDateString()];
        $accountAvg = $this->performance->crmTotals($this->performance->prospects($f30, true)->get())['qualification_rate'];

        foreach ($this->performance->campaignRows($f30) as $c) {
            if ($c['spend_mad_cents'] >= $settings['alert_spend_without_qualified'] && $c['qualified'] === 0) {
                $alerts[] = ['level' => 'critical', 'type' => 'spend_without_qualified', 'campaign_id' => $c['id'], 'title' => "Budget élevé sans lead qualifié · {$c['name']}",
                    'why' => "{$dh($c['spend_mad_cents'])} dépensés sur 30 jours, {$c['prospects']} prospect(s), aucun qualifié.",
                    'recommendation' => $c['prospects'] >= 10 ? 'Vérifier la qualité des prospects et le message (prix, zone) ; envisager la mise en pause.' : 'Vérifier le ciblage et la destination des messages ; tester une nouvelle creative.'];
            } elseif ($c['cost_per_qualified_cents'] !== null && $c['qualified'] >= 3 && $c['cost_per_qualified_cents'] > $settings['alert_max_cost_per_qualified']) {
                $alerts[] = ['level' => 'warning', 'type' => 'high_cpl', 'campaign_id' => $c['id'], 'title' => "Coût par lead qualifié élevé · {$c['name']}",
                    'why' => "{$dh($c['cost_per_qualified_cents'])} par lead qualifié (seuil {$dh($settings['alert_max_cost_per_qualified'])}).",
                    'recommendation' => 'Comparer les creatives de la campagne et réduire le budget des moins qualifiantes.'];
            }
            if ($c['lifetime_budget_cents'] && $c['status'] === 'ACTIVE' && $c['spend_cents'] >= 0.9 * $c['lifetime_budget_cents']) {
                $alerts[] = ['level' => 'warning', 'type' => 'budget_limit', 'campaign_id' => $c['id'], 'title' => "Budget global presque consommé · {$c['name']}",
                    'why' => 'Plus de 90 % du budget global est dépensé.', 'recommendation' => 'Décider de prolonger (validation administrateur) ou de laisser la campagne se terminer.'];
            }
        }

        // Qualification-rate drop: last 7 days vs the 7 before, with enough volume on both sides.
        $last = $this->performance->crmTotals($this->performance->prospects(['from' => now()->subDays(6)->toDateString(), 'to' => now()->toDateString()], true)->get());
        $prev = $this->performance->crmTotals($this->performance->prospects(['from' => now()->subDays(13)->toDateString(), 'to' => now()->subDays(7)->toDateString()], true)->get());
        if ($last['prospects'] >= 10 && $prev['prospects'] >= 10 && $prev['qualification_rate'] > 0 && $last['qualification_rate'] < 0.7 * $prev['qualification_rate']) {
            $alerts[] = ['level' => 'warning', 'type' => 'qualification_drop', 'title' => 'Baisse du taux de qualification',
                'why' => "{$last['qualification_rate']} % sur 7 jours contre {$prev['qualification_rate']} % la semaine précédente.",
                'recommendation' => 'Vérifier la qualité des prospects récents et les creatives lancées cette semaine.'];
        }

        foreach ($this->performance->creatives($f30) as $cr) {
            if ($accountAvg && $cr['prospects'] >= 15 && $cr['qualification_rate'] !== null && $cr['qualification_rate'] >= 1.25 * $accountAvg) {
                $alerts[] = ['level' => 'positive', 'type' => 'promising_creative', 'title' => "Creative potentiellement performante · {$cr['name']}",
                    'why' => "{$cr['qualification_rate']} % de qualification sur {$cr['prospects']} prospects (moyenne {$accountAvg} %).",
                    'recommendation' => $cr['reliable'] ? 'Envisager une hausse de budget (validation administrateur) ou une variante de texte.' : 'Attendre au moins '.PerformanceService::MIN_PROSPECTS_FOR_RANKING.' prospects avant de conclure ; tester une variante.'];
            }
        }

        // Ad fatigue: high frequency and a falling CTR (last 7 days vs previous 7).
        $rows = DB::table('ads_insights_daily')->where('date', '>=', now()->subDays(13)->toDateString())
            ->selectRaw('ad_id, CASE WHEN date >= ? THEN 1 ELSE 0 END as recent, SUM(impressions) imp, SUM(clicks) clk, AVG(frequency) freq', [now()->subDays(6)->toDateString()])
            ->groupBy('ad_id', 'recent')->get()->groupBy('ad_id');
        foreach ($rows as $adId => $pair) {
            $recent = $pair->firstWhere('recent', 1);
            $before = $pair->firstWhere('recent', 0);
            if (! $recent || ! $before || $recent->imp < 1000 || $before->imp < 1000) {
                continue;
            }
            $ctrNow = $recent->clk / $recent->imp;
            $ctrBefore = $before->clk / $before->imp;
            if ((float) $recent->freq >= 3.5 && $ctrBefore > 0 && $ctrNow < 0.7 * $ctrBefore) {
                $ad = Ad::find($adId);
                $alerts[] = ['level' => 'warning', 'type' => 'fatigue', 'campaign_id' => $ad?->campaign_id, 'title' => 'Fatigue publicitaire · '.($ad?->name ?? "Ad #{$adId}"),
                    'why' => 'Fréquence '.round((float) $recent->freq, 1).' et CTR en baisse de '.round((1 - $ctrNow / $ctrBefore) * 100).' % sur 7 jours.',
                    'recommendation' => 'Préparer une nouvelle creative (Réseaux sociaux) et mettre cette publicité en pause après validation.'];
            }
        }

        foreach (Ad::whereIn('effective_status', ['DISAPPROVED', 'WITH_ISSUES'])->with('campaign:id,name')->limit(10)->get() as $ad) {
            $reasons = collect($ad->review_feedback['global'] ?? [])->keys()->implode(', ');
            $alerts[] = ['level' => 'critical', 'type' => 'rejected', 'campaign_id' => $ad->campaign_id, 'title' => 'Publicité rejetée · '.$ad->name,
                'why' => 'Campagne « '.($ad->campaign?->name ?? '?').' »'.($reasons ? " · motif Meta : {$reasons}" : ''),
                'recommendation' => 'Corriger le texte ou le visuel selon le motif, vérifier la catégorie spéciale Logement, puis renvoyer en révision.'];
        }

        foreach (AdAccount::where('is_selected', true)->whereNotNull('spend_cap_cents')->get() as $a) {
            if ($a->amount_spent_cents !== null && $a->amount_spent_cents >= 0.9 * $a->spend_cap_cents) {
                $alerts[] = ['level' => 'warning', 'type' => 'account_limit', 'title' => "Plafond du compte presque atteint · {$a->name}",
                    'why' => round($a->amount_spent_cents / $a->spend_cap_cents * 100).' % du plafond de dépense utilisé.', 'recommendation' => 'Relever le plafond dans Meta (décision administrateur) ou ralentir la diffusion.'];
            }
        }

        $untreated = AdProspect::whereIn('status', ['new', 'to_contact'])->where('first_contact_at', '<', now()->subDay())->count();
        if ($untreated > 0) {
            $alerts[] = ['level' => 'warning', 'type' => 'untreated', 'title' => "{$untreated} prospect(s) non traité(s) depuis plus de 24 h",
                'why' => 'Ces prospects sont toujours « Nouveau » ou « À contacter ».', 'recommendation' => 'Relancer depuis la Messagerie ou réaffecter à un autre collaborateur.'];
        }

        $order = ['critical' => 0, 'warning' => 1, 'positive' => 2, 'info' => 3];
        usort($alerts, fn ($a, $b) => $order[$a['level']] <=> $order[$b['level']]);

        return $alerts;
    }
}
