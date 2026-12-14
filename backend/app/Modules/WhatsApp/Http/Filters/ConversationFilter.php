<?php

namespace App\Modules\WhatsApp\Http\Filters;

use App\Core\Support\QueryFilters\BaseQueryFilter;
use App\Modules\WhatsApp\Domain\Enums\CrmStatus;
use App\Modules\WhatsApp\Domain\Models\Conversation;
use App\Modules\WhatsApp\Domain\Support\LeadSource;
use Illuminate\Database\Eloquent\Builder;
use Spatie\QueryBuilder\AllowedFilter;

class ConversationFilter extends BaseQueryFilter
{
    protected function subject(): Builder
    {
        // Admin sees every thread; a Commercial/SeniorCommercial only the
        // ones assigned to them (defense-in-depth: the routes already require one of those roles).
        $query = Conversation::query()->visibleTo($this->request->user());

        // Blocked numbers (blacklist) leave the inbox; an Admin can list them with filter[blocked]=1.
        $blocked = filter_var($this->request->input('filter.blocked'), FILTER_VALIDATE_BOOLEAN);

        return $blocked && $this->request->user()?->hasRole('Admin')
            ? $query->whereNotNull('blocked_at')
            : $query->whereNull('blocked_at');
    }

    /**
     * @return array<int, string|AllowedFilter>
     */
    protected function allowedFilters(): array
    {
        return [
            'lead_id',
            'contact_id',
            'assigned_user_id',
            AllowedFilter::callback('crm_status', function ($query, $value) {
                $values = array_values(array_intersect((array) $value, CrmStatus::values()));
                $query->whereIn('crm_status', $values === [] ? ['-'] : $values);
            }),
            AllowedFilter::callback('blocked', fn () => null),
            AllowedFilter::callback('tag', function ($query, $value) {
                foreach ((array) $value as $tag) {
                    $query->whereJsonContains('tags', (string) $tag);
                }
            }),
            AllowedFilter::callback('lead_source', function ($query, $value) {
                $values = array_values(array_intersect((array) $value, LeadSource::SOURCES));
                $query->where(fn ($q) => $q->whereIn('lead_source', $values === [] ? ['-'] : $values)
                    ->when(in_array('direct', $values, true), fn ($q) => $q->orWhereNull('lead_source')));
            }),
            AllowedFilter::callback('unread', function ($query, $value) {
                if (filter_var($value, FILTER_VALIDATE_BOOLEAN)) {
                    $query->where('unread_count', '>', 0);
                }
            }),
            AllowedFilter::callback('search', function ($query, $value) {
                $query->where(function ($query) use ($value) {
                    $query->where('contact_name', 'like', "%{$value}%")
                        ->orWhere('phone', 'like', "%{$value}%")
                        ->orWhere('wa_id', 'like', "%{$value}%");
                });
            }),
        ];
    }

    /**
     * @return array<int, string>
     */
    protected function allowedSorts(): array
    {
        return ['last_message_at', 'created_at'];
    }
}
