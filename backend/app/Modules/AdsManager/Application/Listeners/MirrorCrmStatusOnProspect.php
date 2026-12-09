<?php

namespace App\Modules\AdsManager\Application\Listeners;

use App\Modules\AdsManager\Application\ProspectService;
use App\Modules\AdsManager\Domain\Enums\ProspectStatus;
use App\Modules\AdsManager\Domain\Models\AdProspect;
use App\Modules\WhatsApp\Domain\Enums\CrmStatus;
use App\Modules\WhatsApp\Domain\Events\ConversationCrmStatusChanged;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The commercial's CRM status on a WhatsApp conversation drives the ad
 * prospect behind it, so the Ads Manager counts qualified / disqualified per
 * creative and Meta receives the QualifiedLead event (Conversions API).
 * Never moves a prospect backwards past a later stage (visit, deal...).
 */
class MirrorCrmStatusOnProspect
{
    public function __construct(private readonly ProspectService $prospects) {}

    public function handle(ConversationCrmStatusChanged $event): void
    {
        try {
            $prospect = AdProspect::where('conversation_id', $event->conversation->id)->latest('id')->first();
            if (! $prospect) {
                return;
            }

            $current = ProspectStatus::tryFrom((string) $prospect->status) ?? ProspectStatus::New;
            $target = match ($event->to) {
                CrmStatus::Qualifie => ProspectStatus::Qualified,
                CrmStatus::Disqualifie => ProspectStatus::Disqualified,
                CrmStatus::PasDeReponse1, CrmStatus::PasDeReponse2 => ProspectStatus::Contacted,
                CrmStatus::Suivi, CrmStatus::Reporte => ProspectStatus::Qualifying,
                CrmStatus::Nouveau => null,
            };
            // Further down the funnel already (appointment, visit, negotiation, deal): leave it.
            if ($target === null || $target === $current || $current->rank() >= 2) {
                return;
            }

            $this->prospects->qualify($prospect, [
                'status' => $target->value,
                'disqualification_reason' => $target === ProspectStatus::Disqualified
                    ? ($event->conversation->disqualification_reason ?: 'not_interested')
                    : null,
            ], $event->user);
        } catch (Throwable $e) {
            Log::warning('ads.prospect.crm_mirror_failed', ['conversation_id' => $event->conversation->id, 'error' => $e->getMessage()]);
        }
    }
}
