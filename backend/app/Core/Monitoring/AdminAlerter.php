<?php

namespace App\Core\Monitoring;

use App\Core\Notification\Notifications\SystemAlert;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** Sends a bell alert to every active admin, at most once per key per window. Never throws. */
class AdminAlerter
{
    public function alert(string $key, string $title, string $detail = '', int $windowSeconds = 3600): bool
    {
        try {
            if (! Cache::add('admin-alert:'.$key, 1, $windowSeconds)) {
                return false;
            }
            User::role('Admin')->where('is_active', true)->get()
                ->each(fn (User $user) => $user->notify(new SystemAlert($title, $detail)));

            return true;
        } catch (Throwable) {
            // The cache or the database may be what is broken: the log keeps the trace then.
            return false;
        }
    }

    /** A server error (500) reached the log: tell the admins once per hour per error location. */
    public function exception(Throwable $e): void
    {
        if (! config('monitoring.error_alerts')) {
            return;
        }
        $where = basename($e->getFile()).':'.$e->getLine();
        $this->alert(
            'error:'.md5($e::class.$e->getFile().$e->getLine()),
            'Erreur serveur sur le site',
            class_basename($e).' : '.mb_substr($e->getMessage(), 0, 200).' ('.$where.')',
        );
    }
}
