<?php

namespace App\Modules\AdsManager\Http\Controllers;

use App\Core\Notification\Notifications\AdsLeadsAssigned;
use App\Models\User;
use App\Modules\AdsManager\Application\AdsAccess;
use App\Modules\AdsManager\Application\AdsLog;
use App\Modules\AdsManager\Application\ProspectService;
use App\Modules\AdsManager\Domain\Enums\DisqualificationReason;
use App\Modules\AdsManager\Domain\Models\AdProspect;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * "Leads pubs": instant-form leads of the launched campaigns, as a call list.
 * The admin assigns them (one or many) to a commercial; the commercial sees
 * only hers, calls, and records the outcome (pas répondu, à rappeler,
 * qualifié, non qualifié).
 */
class CallLeadController extends AdsController
{
    /** Status groups shown as tabs. */
    private const TABS = [
        'new' => ['new', 'to_contact', 'contacted', 'qualifying'],
        'no_answer' => ['no_answer'],
        'callback' => ['callback'],
        'qualified' => ['qualified', 'appointment', 'visited', 'negotiation', 'converted'],
        'disqualified' => ['disqualified', 'lost'],
    ];

    public function __construct(private readonly ProspectService $prospects) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tab' => ['nullable', 'in:'.implode(',', array_keys(self::TABS)).',all'],
            'assigned' => ['nullable', 'string', 'max:20'], // '' = all, 'none' = unassigned, or a user id (admin)
            'search' => ['nullable', 'string', 'max:80'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $user = $request->user();
        $seesAll = AdsAccess::seesAllProspects($user);
        $tab = $data['tab'] ?? 'new';

        $base = fn (): Builder => AdProspect::query()->where('channel', 'lead_form')
            ->when(! $seesAll, fn ($q) => $q->where('assigned_user_id', $user->id))
            ->when($seesAll && ($data['assigned'] ?? '') === 'none', fn ($q) => $q->whereNull('assigned_user_id'))
            ->when($seesAll && ctype_digit((string) ($data['assigned'] ?? '')), fn ($q) => $q->where('assigned_user_id', (int) $data['assigned']))
            ->when($data['search'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")
                ->orWhere('phone', 'like', '%'.(preg_replace('/\D/', '', $s) ?: $s).'%')));

        $counts = ['all' => $base()->count()];
        foreach (self::TABS as $key => $statuses) {
            $counts[$key] = $base()->whereIn('status', $statuses)->count();
        }

        $q = $base()->when($tab !== 'all', fn ($q) => $q->whereIn('status', self::TABS[$tab]));
        $q = $tab === 'callback' ? $q->orderByRaw('callback_at is null')->orderBy('callback_at') : $q->orderByDesc('first_contact_at');
        $page = $q->paginate(30);
        $names = DB::table('users')->whereIn('id', collect($page->items())->pluck('assigned_user_id')->filter()->unique())->pluck('name', 'id');

        return $this->guard(fn () => [
            'items' => collect($page->items())->map(fn (AdProspect $p) => [
                'id' => $p->id,
                'phone' => $p->phone,
                'name' => $p->name,
                'city' => self::city($p),
                'platform' => $p->platform,
                'first_contact_at' => $p->first_contact_at?->toIso8601String(),
                'status' => $p->status,
                'assigned_user_id' => $p->assigned_user_id,
                'assigned_user_name' => $p->assigned_user_id ? ($names[$p->assigned_user_id] ?? null) : null,
                'call_attempts' => (int) $p->call_attempts,
                'callback_at' => $p->callback_at?->toIso8601String(),
            ])->all(),
            'counts' => $counts,
            'unassigned' => $seesAll ? AdProspect::where('channel', 'lead_form')->whereNull('assigned_user_id')->whereIn('status', self::TABS['new'])->count() : null,
            'pagination' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
            'commercials' => $seesAll ? $this->commercials() : [],
            'reasons' => array_map(fn (DisqualificationReason $r) => ['value' => $r->value, 'label' => $r->label()], DisqualificationReason::cases()),
            'can_assign' => $seesAll,
        ]);
    }

    public function assign(Request $request): JsonResponse
    {
        abort_unless(AdsAccess::seesAllProspects($request->user()), 403);
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);
        $userId = $data['user_id'] ?? null;
        $updated = AdProspect::whereIn('id', $data['ids'])->where('channel', 'lead_form')
            ->where(fn ($q) => $userId ? $q->whereNull('assigned_user_id')->orWhere('assigned_user_id', '!=', $userId) : $q->whereNotNull('assigned_user_id'))
            ->update(['assigned_user_id' => $userId, 'assigned_at' => $userId ? now() : null, 'updated_at' => now()]);

        $target = $userId ? User::find($userId) : null;
        AdsLog::record($request->user(), 'assign', $target ? "{$updated} lead(s) assigné(s) à {$target->name}" : "{$updated} lead(s) désassigné(s)", 'prospect', null, ['ids' => $data['ids']]);
        if ($target && $updated > 0 && $target->id !== $request->user()->id) {
            $target->notify(new AdsLeadsAssigned($updated, (string) $request->user()->name));
        }

        return $this->guard(fn () => ['updated' => $updated]);
    }

    public function outcome(Request $request, AdProspect $prospect): JsonResponse
    {
        $user = $request->user();
        abort_unless(AdsAccess::seesAllProspects($user) || $prospect->assigned_user_id === $user->id, 403);
        $data = $request->validate([
            'outcome' => ['required', 'in:no_answer,callback,qualified,disqualified'],
            'callback_at' => ['nullable', 'required_if:outcome,callback', 'date'],
            'disqualification_reason' => ['nullable', 'required_if:outcome,disqualified', 'in:'.implode(',', DisqualificationReason::values())],
            'comment' => ['nullable', 'string', 'max:2000'],
        ]);

        return $this->guard(function () use ($prospect, $data, $user) {
            $payload = ['status' => $data['outcome'], 'disqualification_reason' => $data['disqualification_reason'] ?? null];
            if (filled($data['comment'] ?? null)) {
                $payload['qualification'] = ['comment' => $data['comment']];
            }
            $prospect = $this->prospects->qualify($prospect, $payload, $user);

            $calls = $prospect->qualification['calls'] ?? [];
            $calls[] = ['at' => now()->toIso8601String(), 'by' => $user->name, 'outcome' => $data['outcome'], 'comment' => $data['comment'] ?? null];
            $prospect->forceFill([
                'call_attempts' => $prospect->call_attempts + 1,
                'last_call_at' => now(),
                'callback_at' => $data['outcome'] === 'callback' ? Carbon::parse($data['callback_at']) : null,
                'qualification' => array_merge($prospect->qualification ?? [], ['calls' => array_slice($calls, -30)]),
            ])->save();

            return $this->prospects->serialize($prospect->fresh()->load('adTouches'));
        });
    }

    /** The city answered in the form (standard CITY question or a custom "ville / المدينة" one). */
    public static function city(AdProspect $p): ?string
    {
        foreach ($p->form_answers ?? [] as $a) {
            $key = mb_strtolower((string) ($a['name'] ?? ''));
            if (($a['value'] ?? '') !== '' && ($key === 'city' || str_contains($key, 'ville') || str_contains($key, 'city') || str_contains($key, 'مدين'))) {
                return (string) $a['value'];
            }
        }

        return null;
    }

    /** @return list<object{id: int, name: string}> */
    private function commercials(): array
    {
        return DB::table('users')->join('model_has_roles as mr', fn ($j) => $j->on('mr.model_id', '=', 'users.id')->where('mr.model_type', User::class))
            ->join('roles as r', 'r.id', '=', 'mr.role_id')->whereIn('r.name', ['Commercial', 'SeniorCommercial'])
            ->distinct()->orderBy('users.name')->get(['users.id', 'users.name'])->all();
    }
}
