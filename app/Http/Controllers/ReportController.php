<?php

namespace App\Http\Controllers;

use App\Exports\DeliveryReportExport;
use App\Exports\TransactionReportExport;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Delivery;
use App\Models\DeliveryItem;
use App\Models\Feedback;
use App\Models\InventoryTransaction;
use App\Models\Item;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;

class ReportController extends Controller
{
    public function inventory(Request $request): View
    {
        $data = $this->buildInventoryAsOfSnapshot($request);
        $branchId = $data['branchId'];
        $snapshotItems = $data['snapshotItems'];
        $lowStockItems = $data['lowStockItems'];

        $lowStockPerPage = 20;
        $lowStockPage = \Illuminate\Pagination\LengthAwarePaginator::resolveCurrentPage('low_stock_page');
        $lowStockItemsPage = new \Illuminate\Pagination\LengthAwarePaginator(
            $lowStockItems->forPage($lowStockPage, $lowStockPerPage)->values(),
            $lowStockItems->count(),
            $lowStockPerPage,
            $lowStockPage,
            ['path' => $request->url(), 'query' => $request->query(), 'pageName' => 'low_stock_page']
        );

        // Totals are computed from every matching item (in
        // buildInventoryAsOfSnapshot), then the same collection is paginated
        // here for display only — mirrors how cogs() computes its formula
        // totals separately from the paginated list.
        $perPage = $this->perPage($request, 20);
        $page = \Illuminate\Pagination\LengthAwarePaginator::resolveCurrentPage();
        $snapshotItemsPage = new \Illuminate\Pagination\LengthAwarePaginator(
            $snapshotItems->forPage($page, $perPage)->values(),
            $snapshotItems->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('reports.inventory', [
            'snapshotItemsPage' => $snapshotItemsPage,
            'lowStockItemsPage' => $lowStockItemsPage,
            'totalItems' => $data['totalItems'],
            'totalQuantity' => $data['totalQuantity'],
            'totalValueAsOf' => $data['totalValueAsOf'],
            'hasAnyCostData' => $data['hasAnyCostData'],
            'lowStockCount' => $data['lowStockCount'],
            'asOfDate' => $data['asOfDate'],
            'branchId' => $branchId,
            'branches' => Branch::query()->where('is_active', true)->orderBy('name')->get(),
            'selectedBranchId' => $branchId,
            'categories' => $this->inventoryCategoryOptions($branchId),
            'selectedCategoryIds' => $data['categoryIds'],
        ]);
    }

    /**
     * Categories offered in the Inventory Report's category filter — only
     * those that actually have items in the current branch (if any).
     */
    private function inventoryCategoryOptions(?int $branchId): \Illuminate\Support\Collection
    {
        return Category::query()
            ->with('location')
            ->when($branchId, fn ($q, $id) => $q->whereHas('items', fn ($items) => $items->withTrashed()->where('branch_id', $id)))
            ->orderBy('name')
            ->get();
    }

    /**
     * @return array<int, int>
     */
    private function validatedCategoryIds(Request $request): array
    {
        $validated = $request->validate([
            'category_ids' => ['nullable', 'array'],
            'category_ids.*' => ['integer'],
        ]);

        return array_values(array_unique(array_map('intval', $validated['category_ids'] ?? [])));
    }

    public function inventoryExport(Request $request)
    {
        $data = $this->buildInventoryAsOfSnapshot($request);

        $filename = 'inventory-value-as-of-'.$data['asOfDate'].'.xlsx';

        return Excel::download(
            new \App\Exports\InventoryValueAsOfDateExport($data['snapshotItems'], $data['lowStockItems'], $data['asOfDate']),
            $filename
        );
    }

    /**
     * Shared by the report page and its Excel export, so both always show
     * the exact same numbers for a given date/branch.
     *
     * @return array{snapshotItems: \Illuminate\Support\Collection, lowStockItems: \Illuminate\Support\Collection, totalItems: int, totalQuantity: float, totalValueAsOf: float, hasAnyCostData: bool, lowStockCount: int, asOfDate: string, branchId: ?int, categoryIds: array<int, int>}
     */
    private function buildInventoryAsOfSnapshot(Request $request): array
    {
        $branchId = $this->resolveBranchId($request);
        $categoryIds = $this->validatedCategoryIds($request);

        // The Low Stock Alert is a live, right-now operational warning —
        // always today's actual stock, independent of whatever date the
        // snapshot below is showing.
        $items = Item::query()
            ->with(['category.location', 'branch'])
            ->when($branchId, fn ($q, $id) => $q->where('branch_id', $id))
            ->when($categoryIds, fn ($q, $ids) => $q->whereIn('category_id', $ids))
            ->orderBy('name')
            ->get();

        $lowStockItems = $items->filter(fn (Item $item) => $item->quantity <= $item->low_stock_threshold)->values();
        $lowStockCount = $lowStockItems->count();

        $asOfDate = $this->validatedAsOfDate($request);
        $cutoff = \Illuminate\Support\Carbon::parse($asOfDate)->endOfDay();

        // Most recent priced purchase ("in") on or before the cutoff — the
        // same latest-purchase-cost convention the COGS report uses, just
        // date-bounded so a later price change doesn't leak into a past
        // snapshot. Items never purchased before the cutoff fall back to
        // today's current unit_price.
        $costAsOfSub = InventoryTransaction::query()
            ->select('transaction_price')
            ->whereColumn('item_id', 'items.id')
            ->where('type', 'in')
            ->where('status', 'approved')
            ->whereNotNull('transaction_price')
            ->where('created_at', '<=', $cutoff)
            ->latest('created_at')
            ->limit(1);

        // Not filtered by items.created_at: that column reflects when the row
        // was entered into this system (e.g. a bulk data import), not when
        // the item actually came into existence in the business — filtering
        // on it would wrongly hide real items from any date before that
        // import. An item only truly didn't exist yet if it hasn't been
        // deleted as of the cutoff (kept below) or, in principle, doesn't
        // have any transaction history before the cutoff — but we still show
        // it either way, just with whatever quantity/cost the unwind yields.
        $snapshotItems = Item::query()
            ->withTrashed()
            ->with(['category.location', 'branch'])
            ->when($branchId, fn ($q, $id) => $q->where('branch_id', $id))
            ->when($categoryIds, fn ($q, $ids) => $q->whereIn('category_id', $ids))
            // Keep items only deleted after the cutoff — still existed then.
            ->where(fn ($q) => $q->whereNull('deleted_at')->orWhere('deleted_at', '>', $cutoff))
            ->select('items.*')
            ->selectSub($costAsOfSub, 'cost_as_of')
            ->orderBy('name')
            ->get();

        // Quantity as of the cutoff = current balance, with everything that
        // happened after the cutoff unwound back out — mirrors the
        // beginning/ending inventory formula in cogsFormulaTotals().
        $afterByItem = InventoryTransaction::query()
            ->whereIn('item_id', $snapshotItems->pluck('id'))
            ->where('status', 'approved')
            ->where('created_at', '>', $cutoff)
            ->selectRaw("item_id,
                SUM(CASE WHEN type = 'in' THEN quantity ELSE 0 END) as qty_in,
                SUM(CASE WHEN type = 'out' THEN quantity ELSE 0 END) as qty_out")
            ->groupBy('item_id')->get()->keyBy('item_id');

        $snapshotItems->each(function (Item $item) use ($afterByItem): void {
            $after = $afterByItem->get($item->id);
            $item->quantity_as_of = round((float) $item->quantity
                - (float) ($after->qty_in ?? 0)
                + (float) ($after->qty_out ?? 0), 2);
            $item->cost_as_of = round((float) ($item->cost_as_of ?? $item->unit_price), 4);
            $item->value_as_of = round($item->quantity_as_of * $item->cost_as_of, 2);
        });

        return [
            'snapshotItems' => $snapshotItems,
            'lowStockItems' => $lowStockItems,
            'totalItems' => $snapshotItems->count(),
            'totalQuantity' => $snapshotItems->sum('quantity_as_of'),
            'totalValueAsOf' => $snapshotItems->sum('value_as_of'),
            'hasAnyCostData' => $snapshotItems->contains(fn (Item $item) => (float) $item->cost_as_of > 0),
            'lowStockCount' => $lowStockCount,
            'asOfDate' => $asOfDate,
            'branchId' => $branchId,
            'categoryIds' => $categoryIds,
        ];
    }

    private function validatedAsOfDate(Request $request): string
    {
        $validated = $request->validate([
            'as_of_date' => ['nullable', 'date', 'before_or_equal:today'],
        ]);

        return $validated['as_of_date'] ?? now()->toDateString();
    }

    /**
     * Cost of Goods Sold: for each item, how much left inventory (approved
     * "out" transactions — production input, waste, order deduction, etc.)
     * within the period, valued at that item's most recent purchase cost —
     * the same latest_unit_cost convention the Costing Report already uses,
     * so "cost" means the same thing everywhere in the app.
     */
    public function cogs(Request $request): View
    {
        $branchId = $this->resolveBranchId($request);
        [$dateFrom, $dateTo] = $this->validatedDateRange($request);

        $latestUnitCostSub = InventoryTransaction::query()
            ->select('transaction_price')
            ->whereColumn('item_id', 'items.id')
            ->where('type', 'in')
            ->where('status', 'approved')
            ->whereNotNull('transaction_price')
            ->latest('created_at')
            ->limit(1);

        $itemsQuery = Item::query()
            ->with(['category.location', 'branch'])
            ->when($branchId, fn ($q, $id) => $q->where('branch_id', $id))
            ->select('items.*')
            ->selectSub($latestUnitCostSub, 'latest_unit_cost')
            ->withSum(['transactions as quantity_sold' => function ($q) use ($dateFrom, $dateTo) {
                $q->where('type', 'out')
                    ->where('status', 'approved')
                    ->whereDate('created_at', '>=', $dateFrom)
                    ->whereDate('created_at', '<=', $dateTo);
            }], 'quantity')
            ->having('quantity_sold', '>', 0)
            ->orderBy('name');

        $items = (clone $itemsQuery)
            ->paginate($this->perPage($request, 20))
            ->withQueryString();

        // Grand total across every matching item, not just the current page.
        $totalCogs = (clone $itemsQuery)->get()
            ->sum(fn (Item $item) => (float) $item->quantity_sold * (float) ($item->latest_unit_cost ?? $item->unit_price));

        [$totalBeginningValue, $totalPurchasesValue, $totalEndingValue, $totalCogsFormula] =
            $this->cogsFormulaTotals($branchId, $dateFrom, $dateTo);

        return view('reports.cogs', compact(
            'items',
            'dateFrom',
            'dateTo',
            'totalCogs',
            'totalBeginningValue',
            'totalPurchasesValue',
            'totalEndingValue',
            'totalCogsFormula'
        ) + [
            'branches' => Branch::query()->where('is_active', true)->orderBy('name')->get(),
            'selectedBranchId' => $branchId,
        ]);
    }

    /**
     * Textbook COGS: Beginning Inventory + Purchases − Ending Inventory.
     *
     * Beginning/Ending quantities are reconstructed from the item's current
     * on-hand quantity by "unwinding" approved transactions that happened
     * after the period, since we don't keep historical stock snapshots:
     *   ending qty   = current qty − (in after period) + (out after period)
     *   beginning qty = ending qty − (in during period) + (out during period)
     * Beginning/Ending are valued at each item's latest purchase cost (the
     * same convention used elsewhere in this report). Purchases are valued
     * at the actual price paid on each "in" transaction, falling back to
     * that same latest cost where a transaction has no recorded price.
     *
     * @return array{0: float, 1: float, 2: float, 3: float} [beginningValue, purchasesValue, endingValue, cogs]
     */
    private function cogsFormulaTotals(?int $branchId, string $dateFrom, string $dateTo): array
    {
        $latestUnitCostSub = InventoryTransaction::query()
            ->select('transaction_price')
            ->whereColumn('item_id', 'items.id')
            ->where('type', 'in')
            ->where('status', 'approved')
            ->whereNotNull('transaction_price')
            ->latest('created_at')
            ->limit(1);

        $items = Item::query()
            ->when($branchId, fn ($q, $id) => $q->where('branch_id', $id))
            ->select('items.id', 'items.quantity', 'items.unit_price')
            ->selectSub($latestUnitCostSub, 'latest_unit_cost')
            ->get();

        if ($items->isEmpty()) {
            return [0.0, 0.0, 0.0, 0.0];
        }

        $itemIds = $items->pluck('id');
        $periodEnd = \Illuminate\Support\Carbon::parse($dateTo)->endOfDay();

        $duringByItem = InventoryTransaction::query()
            ->whereIn('item_id', $itemIds)
            ->where('status', 'approved')
            ->whereDate('created_at', '>=', $dateFrom)
            ->whereDate('created_at', '<=', $dateTo)
            ->selectRaw("item_id,
                SUM(CASE WHEN type = 'in' THEN quantity ELSE 0 END) as qty_in,
                SUM(CASE WHEN type = 'out' THEN quantity ELSE 0 END) as qty_out,
                SUM(CASE WHEN type = 'in' AND transaction_price IS NOT NULL THEN quantity * transaction_price ELSE 0 END) as purchases_value_priced,
                SUM(CASE WHEN type = 'in' AND transaction_price IS NULL THEN quantity ELSE 0 END) as qty_in_unpriced")
            ->groupBy('item_id')
            ->get()
            ->keyBy('item_id');

        $afterByItem = InventoryTransaction::query()
            ->whereIn('item_id', $itemIds)
            ->where('status', 'approved')
            ->where('created_at', '>', $periodEnd)
            ->selectRaw("item_id,
                SUM(CASE WHEN type = 'in' THEN quantity ELSE 0 END) as qty_in,
                SUM(CASE WHEN type = 'out' THEN quantity ELSE 0 END) as qty_out")
            ->groupBy('item_id')
            ->get()
            ->keyBy('item_id');

        $totalBeginningValue = 0.0;
        $totalPurchasesValue = 0.0;
        $totalEndingValue = 0.0;

        foreach ($items as $item) {
            $cost = (float) ($item->latest_unit_cost ?? $item->unit_price);
            $during = $duringByItem->get($item->id);
            $after = $afterByItem->get($item->id);

            $duringIn = (float) ($during->qty_in ?? 0);
            $duringOut = (float) ($during->qty_out ?? 0);
            $afterIn = (float) ($after->qty_in ?? 0);
            $afterOut = (float) ($after->qty_out ?? 0);

            $endingQty = (float) $item->quantity - $afterIn + $afterOut;
            $beginningQty = $endingQty - $duringIn + $duringOut;

            $purchasesValue = (float) ($during->purchases_value_priced ?? 0)
                + ((float) ($during->qty_in_unpriced ?? 0) * $cost);

            $totalBeginningValue += $beginningQty * $cost;
            $totalEndingValue += $endingQty * $cost;
            $totalPurchasesValue += $purchasesValue;
        }

        $totalCogsFormula = $totalBeginningValue + $totalPurchasesValue - $totalEndingValue;

        return [$totalBeginningValue, $totalPurchasesValue, $totalEndingValue, $totalCogsFormula];
    }

    public function transaction(Request $request): View
    {
        $branchId = $this->resolveBranchId($request);
        [$dateFrom, $dateTo] = $this->validatedDateRange($request);
        $type = $request->validate(['type' => ['nullable', 'in:in,out']])['type'] ?? '';
        $itemIds = $this->parseItemIds($request);

        $transactions = $this->transactionQuery($request, $branchId, $dateFrom, $dateTo, $type, $itemIds)
            ->latest()
            ->paginate($this->perPage(request(), 20))->withQueryString();

        $stockIn = InventoryTransaction::query()
            ->when($branchId, fn ($q, $id) => $q->whereHas('inventory', fn ($inner) => $inner->where('branch_id', $id)))
            ->when($itemIds, fn ($q, $ids) => $q->whereIn('item_id', $ids))
            ->where('type', 'in')
            ->whereDate('created_at', '>=', $dateFrom)
            ->whereDate('created_at', '<=', $dateTo)
            ->sum('quantity');

        $stockOut = InventoryTransaction::query()
            ->when($branchId, fn ($q, $id) => $q->whereHas('inventory', fn ($inner) => $inner->where('branch_id', $id)))
            ->when($itemIds, fn ($q, $ids) => $q->whereIn('item_id', $ids))
            ->where('type', 'out')
            ->whereDate('created_at', '>=', $dateFrom)
            ->whereDate('created_at', '<=', $dateTo)
            ->sum('quantity');

        $items = Item::query()
            ->when($branchId, fn ($q, $id) => $q->where('branch_id', $id))
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('reports.transaction', compact('transactions', 'stockIn', 'stockOut', 'dateFrom', 'dateTo', 'type', 'items', 'itemIds') + [
            'branches' => Branch::query()->where('is_active', true)->orderBy('name')->get(),
            'selectedBranchId' => $branchId,
        ]);
    }

    /**
     * JSON feed for the Transaction Report table (see deliveryData() docblock).
     * Also carries fresh Stock In/Out totals for the summary cards, since
     * search/item filters are live here — unlike date/type, which still
     * require the "Apply" reload — the cards would otherwise silently go
     * stale the moment someone searches or picks an item.
     */
    public function transactionData(Request $request): JsonResponse
    {
        $branchId = $this->resolveBranchId($request);
        [$dateFrom, $dateTo] = $this->validatedDateRange($request);
        $type = $request->validate(['type' => ['nullable', 'in:in,out']])['type'] ?? '';
        $itemIds = $this->parseItemIds($request);

        $transactions = $this->transactionQuery($request, $branchId, $dateFrom, $dateTo, $type, $itemIds)
            ->latest()
            ->paginate($this->perPage($request, 20))
            ->through(fn (InventoryTransaction $tx) => [
                'id' => $tx->id,
                'log_id' => $tx->log_id ?? 'N/A',
                'date' => $tx->created_at?->format('M d, Y H:i'),
                'item_name' => $tx->inventory?->name,
                'branch_name' => $tx->inventory?->branch?->name,
                'type' => $tx->type,
                'quantity' => (float) $tx->quantity,
                'unit' => $tx->inventory?->unit,
                'status' => $tx->status,
                'reason' => $tx->reason,
                'created_by' => $tx->creator?->name,
            ]);

        // Stock In/Out always reflect both directions regardless of the
        // "type" dropdown — that filter narrows the table rows, not the cards.
        $stockIn = (clone $this->transactionQuery($request, $branchId, $dateFrom, $dateTo, '', $itemIds))
            ->where('type', 'in')->sum('quantity');
        $stockOut = (clone $this->transactionQuery($request, $branchId, $dateFrom, $dateTo, '', $itemIds))
            ->where('type', 'out')->sum('quantity');

        return response()->json([
            ...$transactions->toArray(),
            'stock_in' => (float) $stockIn,
            'stock_out' => (float) $stockOut,
        ]);
    }

    public function exportTransaction(Request $request)
    {
        $branchId = $this->resolveBranchId($request);
        [$dateFrom, $dateTo] = $this->validatedDateRange($request);
        $type = $request->validate(['type' => ['nullable', 'in:in,out']])['type'] ?? '';
        $itemIds = $this->parseItemIds($request);

        $transactions = $this->transactionQuery($request, $branchId, $dateFrom, $dateTo, $type, $itemIds)
            ->latest()
            ->get();

        $filename = 'transaction-report-'.$dateFrom.'-to-'.$dateTo.'.xlsx';

        return Excel::download(new TransactionReportExport($transactions), $filename);
    }

    /**
     * Shared query behind the Transaction Report's page load, AJAX
     * pagination, and Excel export, so the three can never drift apart on
     * what "matching this filter set" means.
     *
     * @param  array<int, int>  $itemIds
     */
    private function transactionQuery(Request $request, ?int $branchId, string $dateFrom, string $dateTo, string $type, array $itemIds): Builder
    {
        $search = trim((string) $request->input('search', ''));

        return InventoryTransaction::query()
            ->with(['inventory.branch', 'creator'])
            ->when($branchId, fn ($q, $id) => $q->whereHas('inventory', fn ($inner) => $inner->where('branch_id', $id)))
            ->when($type, fn ($q, $t) => $q->where('type', $t))
            ->when($itemIds, fn ($q, $ids) => $q->whereIn('item_id', $ids))
            ->when($search !== '', fn ($q) => $q->where(fn ($inner) => $inner
                ->where('log_id', 'like', "%{$search}%")
                ->orWhere('reason', 'like', "%{$search}%")
                ->orWhereHas('inventory', fn ($item) => $item->where('name', 'like', "%{$search}%"))))
            ->whereDate('created_at', '>=', $dateFrom)
            ->whereDate('created_at', '<=', $dateTo);
    }

    /**
     * @return array<int, int>
     */
    private function parseItemIds(Request $request): array
    {
        $raw = (string) $request->input('item_ids', '');

        if ($raw === '') {
            return [];
        }

        return collect(explode(',', $raw))
            ->map(fn ($id) => (int) trim($id))
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();
    }

    public function delivery(Request $request): View
    {
        $branchId = $this->resolveBranchId($request);
        [$dateFrom, $dateTo] = $this->validatedDateRange($request);
        $status = $request->validate(['status' => ['nullable', 'in:pending,received']])['status'] ?? '';

        $deliveryItemsQuery = $this->deliveryReportItemQuery($request, $branchId, $dateFrom, $dateTo, $status);
        $deliveryItems = (clone $deliveryItemsQuery)
            ->paginate($this->perPage(request(), 20))->withQueryString();

        $totalDeliveryCost = (clone $deliveryItemsQuery)->sum('delivery_items.price');

        $deliveryCountQuery = $this->deliveryReportDeliveryQuery($request, $branchId, $dateFrom, $dateTo);

        $pendingCount = (clone $deliveryCountQuery)
            ->where('status', 'pending')
            ->count();

        $receivedCount = (clone $deliveryCountQuery)
            ->where('status', 'received')
            ->count();

        return view('reports.delivery', compact('deliveryItems', 'pendingCount', 'receivedCount', 'totalDeliveryCost', 'dateFrom', 'dateTo', 'status') + [
            'branches' => Branch::query()->where('is_active', true)->orderBy('name')->get(),
            'selectedBranchId' => $branchId,
        ]);
    }

    /**
     * JSON feed for the Delivery Report table, driven by the same
     * IndexTableBridge client-side pagination used by Inventory Items —
     * plain fetch() + client render, so there's no full-page reload for
     * "page 2", and none of the fragility that comes with it.
     */
    public function deliveryData(Request $request): JsonResponse
    {
        $branchId = $this->resolveBranchId($request);
        [$dateFrom, $dateTo] = $this->validatedDateRange($request);
        $status = $request->validate(['status' => ['nullable', 'in:pending,received']])['status'] ?? '';
        $perPage = $this->perPage($request, 20);

        $deliveryItems = $this->deliveryReportItemQuery($request, $branchId, $dateFrom, $dateTo, $status)
            ->paginate($perPage)
            ->through(fn (DeliveryItem $deliveryItem) => [
                'id' => $deliveryItem->id,
                'reference_number' => $deliveryItem->delivery->reference_number,
                'date' => optional($deliveryItem->delivery->delivery_date ?? $deliveryItem->delivery->created_at)->format('M d, Y'),
                'destination' => $deliveryItem->delivery->destinationBranch?->name,
                'source' => $deliveryItem->delivery->sourceBranch?->name ?? $deliveryItem->delivery->supplier?->name,
                'item_name' => $deliveryItem->description ?: ($deliveryItem->item?->name ?? $deliveryItem->sourceItem?->name ?? 'Unspecified item'),
                'quantity' => (float) $deliveryItem->quantity,
                'unit' => $deliveryItem->unit,
                'cost' => (float) ($deliveryItem->price ?? 0),
                'status' => $deliveryItem->delivery->status,
                'approved_by' => $deliveryItem->delivery->approver?->name,
                'created_by' => $deliveryItem->delivery->creator?->name,
            ]);

        return response()->json($deliveryItems);
    }

    public function exportDelivery(Request $request)
    {
        $branchId = $this->resolveBranchId($request);
        [$dateFrom, $dateTo] = $this->validatedDateRange($request);
        $status = $request->validate(['status' => ['nullable', 'in:pending,received']])['status'] ?? '';

        $deliveryItemsQuery = $this->deliveryReportItemQuery($request, $branchId, $dateFrom, $dateTo, $status);
        $deliveryItems = (clone $deliveryItemsQuery)->get();
        $totalDeliveryCost = (clone $deliveryItemsQuery)->sum('delivery_items.price');

        $filename = 'delivery-report-'.$dateFrom.'-to-'.$dateTo.'.xlsx';

        return Excel::download(
            new DeliveryReportExport($deliveryItems, (float) $totalDeliveryCost),
            $filename
        );
    }

    public function costing(Request $request): View
    {
        $branchId = $this->resolveBranchId($request);
        [$dateFrom, $dateTo] = $this->validatedDateRange($request);

        $latestUnitCostSub = InventoryTransaction::query()
            ->select('transaction_price')
            ->whereColumn('item_id', 'items.id')
            ->where('type', 'in')
            ->where('status', 'approved')
            ->whereNotNull('transaction_price')
            ->whereDate('created_at', '>=', $dateFrom)
            ->whereDate('created_at', '<=', $dateTo)
            ->latest('created_at')
            ->limit(1);

        $latestCostDateSub = InventoryTransaction::query()
            ->select('created_at')
            ->whereColumn('item_id', 'items.id')
            ->where('type', 'in')
            ->where('status', 'approved')
            ->whereNotNull('transaction_price')
            ->whereDate('created_at', '>=', $dateFrom)
            ->whereDate('created_at', '<=', $dateTo)
            ->latest('created_at')
            ->limit(1);

        $latestCostReasonSub = InventoryTransaction::query()
            ->select('reason')
            ->whereColumn('item_id', 'items.id')
            ->where('type', 'in')
            ->where('status', 'approved')
            ->whereNotNull('transaction_price')
            ->whereDate('created_at', '>=', $dateFrom)
            ->whereDate('created_at', '<=', $dateTo)
            ->latest('created_at')
            ->limit(1);

        $items = Item::query()
            ->with(['category.location', 'branch'])
            ->when($branchId, fn ($q, $id) => $q->where('branch_id', $id))
            ->select('items.*')
            ->selectSub($latestUnitCostSub, 'latest_unit_cost')
            ->selectSub($latestCostDateSub, 'latest_cost_date')
            ->selectSub($latestCostReasonSub, 'latest_cost_reason')
            ->orderBy('name')
            ->get();

        return view('reports.costing', compact('items', 'dateFrom', 'dateTo') + [
            'branches' => Branch::query()->where('is_active', true)->orderBy('name')->get(),
            'selectedBranchId' => $branchId,
        ]);
    }

    public function feedback(Request $request): View
    {
        $branchId = $this->resolveBranchId($request);
        [$dateFrom, $dateTo] = $this->validatedDateRange($request);

        $baseQuery = Feedback::query()
            ->when($branchId, fn ($q, $id) => $q->where('branch_id', $id))
            ->when(! $request->user()->isAdmin(), fn ($q) => $q->where('branch_id', $request->user()->branch_id))
            ->whereDate('date', '>=', $dateFrom)
            ->whereDate('date', '<=', $dateTo);

        $totalResponses = (clone $baseQuery)->count();

        $averagesRow = (clone $baseQuery)
            ->selectRaw(implode(', ', array_map(
                fn (string $field) => "AVG({$field}) as {$field}",
                array_keys(Feedback::RATING_FIELDS)
            )))
            ->first();

        $averages = [];
        foreach (Feedback::RATING_FIELDS as $field => $label) {
            $averages[$field] = $averagesRow?->{$field} !== null ? round((float) $averagesRow->{$field}, 2) : null;
        }

        $ratedAverages = array_filter($averages, fn ($value) => $value !== null);
        $overallAverage = $ratedAverages !== []
            ? round(array_sum($ratedAverages) / count($ratedAverages), 2)
            : null;

        $experienceDistribution = (clone $baseQuery)
            ->selectRaw('overall_experience as rating, COUNT(*) as total')
            ->groupBy('overall_experience')
            ->pluck('total', 'rating');

        $feedback = (clone $baseQuery)
            ->with('branch')
            ->latest('date')
            ->latest()
            ->paginate($this->perPage($request, 20))
            ->withQueryString();

        return view('reports.feedback', [
            'branches' => Branch::query()->where('is_active', true)->orderBy('name')->get(),
            'selectedBranchId' => $branchId,
            'feedback' => $feedback,
            'ratingFields' => Feedback::RATING_FIELDS,
            'averages' => $averages,
            'overallAverage' => $overallAverage,
            'totalResponses' => $totalResponses,
            'experienceDistribution' => $experienceDistribution,
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
        ]);
    }

    /**
     * JSON feed for the Feedback Report table (see deliveryData() docblock).
     */
    public function feedbackData(Request $request): JsonResponse
    {
        $branchId = $this->resolveBranchId($request);
        [$dateFrom, $dateTo] = $this->validatedDateRange($request);

        $feedback = Feedback::query()
            ->with('branch')
            ->when($branchId, fn ($q, $id) => $q->where('branch_id', $id))
            ->when(! $request->user()->isAdmin(), fn ($q) => $q->where('branch_id', $request->user()->branch_id))
            ->whereDate('date', '>=', $dateFrom)
            ->whereDate('date', '<=', $dateTo)
            ->latest('date')
            ->latest()
            ->paginate($this->perPage($request, 20))
            ->through(fn (Feedback $entry) => [
                'id' => $entry->id,
                'date' => $entry->date->format('M d, Y'),
                'branch' => $entry->branch?->name,
                'name' => $entry->name ?: 'Anonymous',
                'ratings' => collect(Feedback::RATING_FIELDS)->keys()
                    ->mapWithKeys(fn ($field) => [$field => (int) $entry->{$field}]),
                'average_rating' => $entry->average_rating,
                'improvements' => $entry->improvements,
            ]);

        return response()->json($feedback);
    }

    /**
     * @return array{0: string, 1: string} [date_from, date_to]
     */
    private function validatedDateRange(Request $request): array
    {
        $validated = $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
        ]);

        return [
            $validated['date_from'] ?? now()->startOfMonth()->toDateString(),
            $validated['date_to'] ?? now()->toDateString(),
        ];
    }

    private function resolveBranchId(Request $request): ?int
    {
        $user = $request->user();

        if ($user->isAdmin()) {
            return $request->session()->get('selected_branch_id') ?: null;
        }

        return $user->branch_id ? (int) $user->branch_id : null;
    }

    private function deliveryReportItemQuery(Request $request, ?int $branchId, string $dateFrom, string $dateTo, string $status = ''): Builder
    {
        return DeliveryItem::query()
            ->select('delivery_items.*')
            ->join('deliveries', 'delivery_items.delivery_id', '=', 'deliveries.id')
            ->with([
                'item',
                'sourceItem',
                'delivery.supplier',
                'delivery.sourceBranch',
                'delivery.destinationBranch',
                'delivery.creator',
                'delivery.approver',
            ])
            ->when(! $request->user()->isAdmin(), fn (Builder $query) => $this->scopeDeliveryRowsToBranch($query, (int) $request->user()->branch_id))
            ->when($branchId, fn (Builder $query, int $id) => $this->scopeDeliveryRowsToBranch($query, $id))
            ->when($status, fn (Builder $query, string $selectedStatus) => $query->where('deliveries.status', $selectedStatus))
            // Filter and sort by the actual delivery date; older rows without
            // one fall back to the day they were encoded.
            ->whereRaw('COALESCE(deliveries.delivery_date, DATE(deliveries.created_at)) >= ?', [$dateFrom])
            ->whereRaw('COALESCE(deliveries.delivery_date, DATE(deliveries.created_at)) <= ?', [$dateTo])
            ->orderByRaw('COALESCE(deliveries.delivery_date, DATE(deliveries.created_at)) DESC')
            ->orderByDesc('deliveries.created_at')
            ->orderBy('delivery_items.id');
    }

    private function deliveryReportDeliveryQuery(Request $request, ?int $branchId, string $dateFrom, string $dateTo): Builder
    {
        return Delivery::query()
            ->when(! $request->user()->isAdmin(), fn (Builder $query) => $this->scopeDeliveryRowsToBranch($query, (int) $request->user()->branch_id))
            ->when($branchId, fn (Builder $query, int $id) => $this->scopeDeliveryRowsToBranch($query, $id))
            ->whereRaw('COALESCE(delivery_date, DATE(created_at)) >= ?', [$dateFrom])
            ->whereRaw('COALESCE(delivery_date, DATE(created_at)) <= ?', [$dateTo]);
    }

    private function scopeDeliveryRowsToBranch(Builder $query, int $branchId): Builder
    {
        return $query->where(fn (Builder $inner) => $inner
            ->where('deliveries.destination_branch_id', $branchId)
            ->orWhere('deliveries.source_branch_id', $branchId)
        );
    }
}

