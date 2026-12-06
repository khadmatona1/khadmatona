<?php

namespace App\Modules\Finance\Infrastructure\Ledger;

use App\Core\Support\Contracts\ExpenseLedger;
use App\Modules\Finance\Domain\Models\Expense;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class FinanceExpenseLedger implements ExpenseLedger
{
    private const PAYER = ['owner' => 'owner', 'agency' => 'khadmatona'];

    public function costsByProperty(CarbonInterface $from, CarbonInterface $to, ?array $propertyIds = null): array
    {
        $costs = [];
        foreach ($this->window($from, $to, $propertyIds)->toBase()->select('property_id', 'charged_to', DB::raw('sum(amount) as total'))->groupBy('property_id', 'charged_to')->get() as $row) {
            $costs[(int) $row->property_id] ??= ['owner' => 0, 'khadmatona' => 0];
            $costs[(int) $row->property_id][self::PAYER[$row->charged_to]] += (int) $row->total;
        }

        return $costs;
    }

    public function costLines(CarbonInterface $from, CarbonInterface $to, ?array $propertyIds = null): array
    {
        return $this->window($from, $to, $propertyIds)->with('category:id,name')->orderBy('paid_on')->get()
            ->map(fn (Expense $e) => [
                'property_id' => (int) $e->property_id, 'source' => 'expense', 'category' => (string) $e->category?->name,
                'label' => $e->label, 'date' => $e->paid_on->toDateString(), 'amount' => $e->amount,
                'charged_to' => self::PAYER[$e->charged_to],
            ])->all();
    }

    private function window(CarbonInterface $from, CarbonInterface $to, ?array $propertyIds): Builder
    {
        return Expense::query()->counted()->where('scope', 'property')->whereIn('charged_to', ['owner', 'agency'])
            ->where('amount', '>', 0)->whereBetween('paid_on', [$from->toDateString(), $to->toDateString()])
            ->when($propertyIds !== null, fn ($q) => $q->whereIn('property_id', $propertyIds));
    }
}
