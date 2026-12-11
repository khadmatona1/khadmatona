<?php

namespace App\Modules\WhatsApp\Http\Policies;

use App\Models\User;
use App\Modules\WhatsApp\Domain\Models\Conversation;
use App\Modules\WhatsApp\Domain\Models\WhatsAppNumber;

/**
 * Per-conversation authorization; listing scope lives in ConversationFilter.
 * Admin is granted everything implicitly via CorePermissionsServiceProvider's
 * `Gate::before`. A Commercial/SeniorCommercial touches threads assigned to
 * them and every thread of a number they work (owner or member of a shared
 * number); anything else is Admin-only.
 */
class ConversationPolicy
{
    public function view(User $user, Conversation $conversation): bool
    {
        if ($conversation->assigned_user_id !== null && $user->id === $conversation->assigned_user_id) {
            return true;
        }

        // A number shared by several commercials: all of them work its threads.
        return in_array($user->id, WhatsAppNumber::teamOf($conversation->business_phone_number_id), true);
    }

    /** Sending messages and marking as read. */
    public function reply(User $user, Conversation $conversation): bool
    {
        return $this->view($user, $conversation);
    }
}
