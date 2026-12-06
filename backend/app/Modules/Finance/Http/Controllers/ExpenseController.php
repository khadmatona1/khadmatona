<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Core\Support\Contracts\PropertyDirectory;
use App\Core\Support\Contracts\RentalLedger;
use App\Core\Support\Http\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Finance\Application\ExpenseService;
use App\Modules\Finance\Application\FinanceAccess;
use App\Modules\Finance\Domain\Models\Expense;
use App\Modules\Finance\Domain\Models\ExpenseCategory;
use App\Modules\Finance\Http\Requests\ListExpensesRequest;
use App\Modules\Finance\Http\Requests\SaveCategoryRequest;
use App\Modules\Finance\Http\Requests\SaveExpenseRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExpenseController extends Controller
{
    public function __construct(private readonly ExpenseService $service) {}

    public function index(ListExpensesRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $page = $this->service->paginate($filters, $request->user());
        $total = (int) $this->service->query($filters, $request->user())->sum('amount');

        return ApiResponse::success([
            'items' => $this->service->serializeMany($page->items()),
            'total_amount' => $total,
            'pagination' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    public function options(Request $request, PropertyDirectory $properties, RentalLedger $rental): JsonResponse
    {
        $search = Str::limit((string) $request->query('search', ''), 100, '');
        $found = $properties->search($search);
        $contracts = $rental->contracts(array_column($found, 'id'));
        $own = FinanceAccess::ownScope($request->user());

        return ApiResponse::success([
            'categories' => ExpenseCategory::orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'slug', 'is_active']),
            'collaborators' => FinanceAccess::collaborators($own)->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->values(),
            'all_collaborators' => FinanceAccess::collaborators()->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->values(),
            'properties' => array_map(fn ($p) => [...$p, 'contract_type' => $contracts[$p['id']]['contract_type'] ?? null, 'commission_rate' => isset($contracts[$p['id']]) ? $contracts[$p['id']]['commission_rate_bp'] / 100 : null], $found),
            'can_manage' => FinanceAccess::canManage($request->user()),
        ]);
    }

    public function show(Request $request, Expense $expense): JsonResponse
    {
        abort_unless($this->service->canSee($expense, $request->user()), 404);

        return ApiResponse::success($this->service->serialize($expense->load('category')));
    }

    public function store(SaveExpenseRequest $request): JsonResponse
    {
        $expense = $this->service->save($request->validated(), $request->user(), null, $request->file('receipt'));

        return ApiResponse::success($this->service->serialize($expense), status: 201);
    }

    public function update(SaveExpenseRequest $request, Expense $expense): JsonResponse
    {
        abort_unless($this->service->canSee($expense, $request->user()), 404);
        $expense = $this->service->save($request->validated(), $request->user(), $expense, $request->file('receipt'));

        return ApiResponse::success($this->service->serialize($expense));
    }

    public function uploadReceipt(Request $request, Expense $expense): JsonResponse
    {
        abort_unless($this->service->canSee($expense, $request->user()), 404);
        $request->validate(['receipt' => ['required', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp,heic']]);
        $this->service->attachReceipt($expense, $request->file('receipt'));

        return ApiResponse::success($this->service->serialize($expense->refresh()->load('category')));
    }

    public function receipt(Request $request, Expense $expense): StreamedResponse
    {
        abort_unless($this->service->canSee($expense, $request->user()) && $expense->receipt_path, 404);
        abort_unless(Storage::disk(ExpenseService::RECEIPT_DISK)->exists($expense->receipt_path), 404);

        return Storage::disk(ExpenseService::RECEIPT_DISK)->response($expense->receipt_path, $expense->receipt_name, ['Content-Type' => $expense->receipt_mime ?? 'application/octet-stream']);
    }

    public function setStatus(Request $request, Expense $expense): JsonResponse
    {
        $data = $request->validate(['status' => ['required', 'in:validated,rejected,pending']]);

        return ApiResponse::success($this->service->serialize($this->service->setStatus($expense, $data['status'], $request->user())));
    }

    public function setRebill(Request $request, Expense $expense): JsonResponse
    {
        $data = $request->validate(['rebill_status' => ['required', 'in:pending,done']]);
        abort_unless($expense->rebillable, 422, 'Cette dépense n’est pas refacturable.');
        $expense->update($data);

        return ApiResponse::success($this->service->serialize($expense->refresh()->load('category')));
    }

    public function destroy(Request $request, Expense $expense): JsonResponse
    {
        $user = $request->user();
        abort_unless(FinanceAccess::canManage($user) || ($expense->status === 'pending' && ($expense->paid_by === $user->id || $expense->created_by === $user->id)), 403);
        $expense->delete();

        return ApiResponse::success();
    }

    public function storeCategory(SaveCategoryRequest $request): JsonResponse
    {
        $name = $request->validated('name');
        $slug = Str::slug($name);
        abort_if($slug === '' || ExpenseCategory::where('slug', $slug)->exists(), 422, 'Cette catégorie existe déjà.');
        $category = ExpenseCategory::create(['name' => $name, 'slug' => $slug, 'is_active' => true, 'sort_order' => (int) ExpenseCategory::max('sort_order') + 1]);

        return ApiResponse::success($category, status: 201);
    }

    public function updateCategory(SaveCategoryRequest $request, ExpenseCategory $category): JsonResponse
    {
        $category->update($request->validated());

        return ApiResponse::success($category->refresh());
    }
}
