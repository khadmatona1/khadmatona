<?php

namespace App\Modules\WhatsApp\Infrastructure\Repositories;

use App\Core\Support\Repositories\BaseRepository;
use App\Modules\WhatsApp\Domain\Contracts\ConversationRepositoryInterface;
use App\Modules\WhatsApp\Domain\Models\Conversation;

class EloquentConversationRepository extends BaseRepository implements ConversationRepositoryInterface
{
    protected function model(): string
    {
        return Conversation::class;
    }

    /**
     * The thread with that customer on that business number; a thread from
     * before numbers were tracked (no number) matches any of them.
     */
    public function findByWaId(string $waId, ?string $businessNumber = null): ?Conversation
    {
        return Conversation::where('wa_id', $waId)
            ->where(fn ($q) => $q->where('business_phone_number_id', $businessNumber)->orWhereNull('business_phone_number_id'))
            ->orderByRaw('business_phone_number_id is null')
            ->first();
    }
}
