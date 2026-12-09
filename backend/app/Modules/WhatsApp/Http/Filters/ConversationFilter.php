<?php

namespace App\Modules\WhatsApp\Http\Filters;

use App\Core\Support\QueryFilters\BaseQueryFilter;
use App\Modules\WhatsApp\Domain\Enums\CrmStatus;
use App\Modules\WhatsApp\Domain\Models\Conversation;
use Illuminate\Database\Eloquent\Builder;
use Spatie\QueryBuilder\AllowedFilter;

class ConversationFilter extends BaseQueryFilter
{
    protected function subject(): Builder
    {
        // Admin sees every thread; a Commercial/SeniorCommercial only the
        // ones assigned to them (defense-in-depth: the routes already require one of those roles).
        return Conversation::query()->visibleTo($this->request->user());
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
