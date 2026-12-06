<?php

namespace App\Modules\Finance\Application;

use App\Core\Support\Contracts\PropertyDirectory;
use App\Core\Support\Contracts\RentalLedger;
use App\Models\User;
use App\Modules\Finance\Domain\Models\Expense;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ExpenseService
{
    public const RECEIPT_DISK = 'local';

    public function __construct(private readonly PropertyDirectory $properties, private readonly RentalLedger $rental) {}

    public function query(array $filters, User $user): Builder
    {
        $own = FinanceAccess::ownScope($user);
        $search = trim((string) ($filters['search'] ?? ''));

        return Expense::query()->with('category:id,name,slug')
            ->when($own !== null, fn ($q) => $q->where(fn ($w) => $w->where('paid_by', $own)->orWhere('created_by', $own)))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('paid_on', '>=', $from))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('paid_on', '<=', $to))
            ->when($filters['scope'] ?? null, fn ($q, $v) => $q->where('scope', $v))
            ->when($filters['category_id'] ?? null, fn ($q, $v) => $q->where('category_id', $v))
            ->when($filters['paid_by'] ?? null, fn ($q, $v) => $q->where('paid_by', $v))
            ->when($filters['property_id'] ?? null, fn ($q, $v) => $q->where('property_id', $v))
            ->when($filters['funding_source'] ?? null, fn ($q, $v) => $q->where('funding_source', $v))
            ->when($filters['charged_to'] ?? null, fn ($q, $v) => $q->where('charged_to', $v))
            ->when($filters['status'] ?? null, fn ($q, $v) => $v === 'to_rebill'
                ? $q->where('rebillable', true)->where('rebill_status', 'pending')->where('status', '!=', 'rejected')
                : $q->where('status', $v))
            ->when($search !== '', function ($q) use ($search) {
                $propertyIds = array_column($this->properties->search($search), 'id');
                $q->where(fn ($w) => $w->where('label', 'like', "%{$search}%")->orWhere('reference', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%")->orWhereIn('property_id', $propertyIds)
                    ->orWhereIn('paid_by', User::where('name', 'like', "%{$search}%")->pluck('id')));
            });
    }

    public function paginate(array $filters, User $user): LengthAwarePaginator
    {
        $sort = $filters['sort'] ?? '-paid_on';
        $column = ltrim($sort, '-');
        $column = in_array($column, ['paid_on', 'amount', 'reference', 'created_at'], true) ? $column : 'paid_on';
        $perPage = (int) ($filters['per_page'] ?? 25);

        return $this->query($filters, $user)
            ->orderBy($column, str_starts_with($sort, '-') ? 'desc' : 'asc')->orderByDesc('id')
            ->paginate(min(max($perPage, 5), 5000), ['*'], 'page', $filters['page'] ?? 1);
    }

    /** @param  iterable<Expense>  $expenses */
    public function serializeMany(iterable $expenses): array
    {
        $collection = collect($expenses);
        $titles = $this->properties->titles($collection->pluck('property_id')->filter()->unique()->values()->all());
        $names = User::whereIn('id', $collection->pluck('paid_by')->merge($collection->pluck('validated_by'))->filter()->unique())->pluck('name', 'id')->all();

        return $collection->map(fn (Expense $e) => $this->serialize($e, $titles, $names))->values()->all();
    }

    public function serialize(Expense $e, ?array $titles = null, ?array $names = null): array
    {
        $titles ??= $e->property_id ? $this->properties->titles([$e->property_id]) : [];
        $names ??= User::whereIn('id', array_filter([$e->paid_by, $e->validated_by]))->pluck('name', 'id')->all();

        return [
            'id' => $e->id, 'reference' => $e->reference, 'scope' => $e->scope,
            'property_id' => $e->property_id, 'property_title' => $titles[$e->property_id] ?? null,
            'contract_type' => $e->contract_type,
            'category_id' => $e->category_id, 'category' => $e->category?->name, 'category_slug' => $e->category?->slug,
            'paid_by' => $e->paid_by, 'paid_by_name' => $names[$e->paid_by] ?? null,
            'paid_on' => $e->paid_on->toDateString(), 'label' => $e->label, 'amount' => $e->amount,
            'payment_method' => $e->payment_method, 'funding_source' => $e->funding_source, 'charged_to' => $e->charged_to,
            'rebillable' => $e->rebillable, 'rebill_status' => $e->rebill_status, 'status' => $e->status,
            'validated_by_name' => $names[$e->validated_by] ?? null, 'validated_at' => $e->validated_at?->toIso8601String(),
            'has_receipt' => $e->receipt_path !== null, 'receipt_name' => $e->receipt_name,
            'notes' => $e->notes, 'created_by' => $e->created_by,
        ];
    }

    public function save(array $data, User $actor, ?Expense $expense = null, ?UploadedFile $receipt = null): Expense
    {
        $manager = FinanceAccess::canManage($actor);
        if ($expense && ! $manager && ($expense->status !== 'pending' || ($expense->paid_by !== $actor->id && $expense->created_by !== $actor->id))) {
            throw ValidationException::withMessages(['status' => 'Seules vos dépenses en attente de validation peuvent être modifiées.']);
        }

        $attributes = [
            'scope' => $data['scope'],
            'category_id' => (int) $data['category_id'],
            'paid_by' => $manager ? (int) $data['paid_by'] : $actor->id,
            'paid_on' => $data['paid_on'],
            'label' => $data['label'],
            'amount' => FinanceAccess::money($data['amount']),
            'payment_method' => $data['payment_method'],
            'funding_source' => $data['funding_source'],
            'notes' => $data['notes'] ?? null,
        ];
        if ($data['scope'] === 'general') {
            $attributes += ['property_id' => null, 'contract_type' => null, 'charged_to' => 'agency', 'rebillable' => false];
        } else {
            $propertyId = (int) $data['property_id'];
            $attributes += [
                'property_id' => $propertyId,
                'contract_type' => $this->rental->contracts([$propertyId])[$propertyId]['contract_type'] ?? null,
                'charged_to' => $data['charged_to'],
                'rebillable' => $data['charged_to'] !== 'agency' && (bool) ($data['rebillable'] ?? true),
            ];
        }
        $attributes['rebill_status'] = $attributes['rebillable']
            ? ($expense?->rebill_status === 'done' ? 'done' : 'pending')
            : 'none';

        if ($expense === null) {
            $attributes['created_by'] = $actor->id;
            // Admins / managers record already-checked operations; collaborators' entries await validation.
            $attributes['status'] = $manager ? 'validated' : 'pending';
            if ($manager) {
                $attributes += ['validated_by' => $actor->id, 'validated_at' => now()];
            }
            $expense = Expense::create($attributes);
            $expense->update(['reference' => sprintf('DEP-%s-%04d', substr($attributes['paid_on'], 0, 4), $expense->id)]);
        } else {
            $expense->update($attributes);
        }
        if ($receipt) {
            $this->attachReceipt($expense, $receipt);
        }

        return $expense->refresh()->load('category');
    }

    public function attachReceipt(Expense $expense, UploadedFile $file): void
    {
        $old = $expense->receipt_path;
        $path = $file->storeAs('finance-receipts/'.$expense->paid_on->format('Y/m'), Str::random(32).'.'.$file->extension(), self::RECEIPT_DISK);
        $expense->update(['receipt_path' => $path, 'receipt_name' => Str::limit($file->getClientOriginalName(), 250, ''), 'receipt_mime' => $file->getMimeType()]);
        if ($old) {
            Storage::disk(self::RECEIPT_DISK)->delete($old);
        }
    }

    public function canSee(Expense $expense, User $user): bool
    {
        $own = FinanceAccess::ownScope($user);

        return $own === null || $expense->paid_by === $own || $expense->created_by === $own;
    }

    public function setStatus(Expense $expense, string $status, User $actor): Expense
    {
        $expense->update(['status' => $status, 'validated_by' => $actor->id, 'validated_at' => now()]);

        return $expense->refresh()->load('category');
    }
}
