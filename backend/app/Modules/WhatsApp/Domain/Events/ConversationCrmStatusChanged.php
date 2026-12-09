<?php

namespace App\Modules\WhatsApp\Domain\Events;

use App\Models\User;
use App\Modules\WhatsApp\Domain\Enums\CrmStatus;
use App\Modules\WhatsApp\Domain\Models\Conversation;
use Illuminate\Foundation\Events\Dispatchable;

/** A commercial moved a conversation in the CRM (the Ads Manager mirrors it on the ad prospect). */
class ConversationCrmStatusChanged
{
    use Dispatchable;

    public function __construct(
        public readonly Conversation $conversation,
        public readonly CrmStatus $from,
        public readonly CrmStatus $to,
        public readonly User $user,
    ) {}
}
