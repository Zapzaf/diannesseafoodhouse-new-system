<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDeliveryRequest;
use App\Models\Branch;
use App\Models\Delivery;
use App\Models\DeliveryItem;
use App\Models\InventoryTransaction;
use App\Models\Item;
use App\Models\ProductionInput;
use App\Models\ProductionOrder;
use App\Models\Supplier;
use App\Models\Transfer;
use App\Services\DeliveryApvService;
use App\Services\InventoryService;
use App\Support\InventoryUnit;
use App\Support\VatCalculator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DeliveryManagementController extends Controller
{
    public function __construct(
        private readonly InventoryService $inventoryService,
        private readonly DeliveryApvService $deliveryApvService,
    ) {}

    public function create(Request $request): View
    {
        $user = $request->user();
        $branchId = $this->resolveBranchId($request);

        $items = Item::query()
            ->with(['category.location', 'branch'])
            ->orderBy('name')
            ->get();

        return view('deliveries.create', [
            'user' => $user,
            'branches' => Branch::query()->where('is_active', true)->orderBy('name')->get(),
            'suppliers' => Supplier::query()->orderBy('name')->get(),
            'itemsForModal' => $items->map(fn (Item $i) => [
                'id' => $i->id,
                'name' => $i->name,
                'unit' => $i->unit,
                'unit_key' => InventoryUnit::normalize($i->unit),
                'quantity' => (float) $i->quantity,
                'unit_price' => $i->unit_price ? (float) $i->unit_price : null,
                'location' => $i->category?->location?->name ?? 'N/A',
                'category' => $i->category?->name ?? 'N/A',
                'branch_id' => $i->branch_id,
            ])->values(),
            'selectedBranchId' => $branchId,
            'deliveryUnitOptions' => InventoryUnit::options(),
        ]);
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $branchId = $this->resolveBranchId($request);
        $sort = (string) $request->input('sort', 'created_at');
        $direction = strtolower((string) $request->input('direction', 'desc')) === 'asc' ? 'asc' : 'desc';
        $allowedSort = ['reference_number', 'supplier_name', 'destination_branch', 'source_branch', 'items_count', 'total_cost', 'delivery_date', 'created_at', 'status'];

        if (! in_array($sort, $allowedSort, true)) {
            $sort = 'created_at';
        }

        $deliveries = Delivery::query()
            ->select('deliveries.*')
            ->with(['items.item.category.location', 'supplier', 'sourceBranch', 'destinationBranch', 'creator', 'approver'])
            ->withCount('items')
            ->withSum('items as total_cost', 'price')
            ->when(! $user->isAdmin(), function ($query) use ($user) {
                $query->where(function ($inner) use ($user) {
                    $inner->where('destination_branch_id', $user->branch_id)
                        ->orWhere('source_branch_id', $user->branch_id);
                });
            })
            ->when($branchId, function ($query, $branchId) {
                $query->where(function ($inner) use ($branchId) {
                    $inner->where('destination_branch_id', $branchId)
                        ->orWhere('source_branch_id', $branchId);
                });
            })
            ->when(request('search'), fn ($q, $s) => $q->where('reference_number', 'like', "%$s%"))
            ->when($sort === 'supplier_name', fn ($query) => $query
                ->leftJoin('suppliers', 'deliveries.supplier_id', '=', 'suppliers.id')
                ->leftJoin('branches as source_sort_branches', 'deliveries.source_branch_id', '=', 'source_sort_branches.id')
                ->orderByRaw("COALESCE(source_sort_branches.name, suppliers.name) {$direction}")
            )
            ->when($sort === 'destination_branch', fn ($query) => $query
                ->leftJoin('branches as destination_sort_branches', 'deliveries.destination_branch_id', '=', 'destination_sort_branches.id')
                ->orderBy('destination_sort_branches.name', $direction)
            )
            ->when($sort === 'source_branch', fn ($query) => $query
                ->leftJoin('branches as source_branch_sort', 'deliveries.source_branch_id', '=', 'source_branch_sort.id')
                ->orderBy('source_branch_sort.name', $direction)
            )
            ->when($sort === 'items_count', fn ($query) => $query->orderBy('items_count', $direction))
            ->when($sort === 'total_cost', fn ($query) => $query->orderBy('total_cost', $direction))
            ->when(in_array($sort, ['reference_number', 'delivery_date', 'created_at', 'status'], true), fn ($query) => $query->orderBy("deliveries.{$sort}", $direction))
            ->orderBy('deliveries.created_at', 'desc')
            ->paginate($this->perPage(request(), 10))->withQueryString();

        return view('deliveries.index', [
            'deliveries' => $deliveries,
            'branches' => Branch::query()->where('is_active', true)->orderBy('name')->get(),
            'suppliers' => Supplier::query()->orderBy('name')->get(),
            'items' => Item::query()
                ->with(['category.location', 'branch'])
                ->when($branchId, fn ($query, $branchId) => $query->where('branch_id', $branchId))
                ->orderBy('name')
                ->get(),
            'selectedBranchId' => $branchId,
        ]);
    }

    public function store(StoreDeliveryRequest $request): RedirectResponse
    {
        Gate::authorize('create', Delivery::class);
        $validated = $request->validated();
        $branchId = $this->resolveBranchId($request);

        if ($branchId && (int) $validated['destination_branch_id'] !== $branchId) {
            throw ValidationException::withMessages([
                'destination_branch_id' => 'Please use the active branch as the delivery destination.',
            ]);
        }

        $inventoryItemIds = collect($validated['items'])
            ->where('allocated_to', 'inventory')
            ->pluck('item_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique();

        if ($inventoryItemIds->isNotEmpty()) {
            $validInventoryItems = Item::query()
                ->whereIn('id', $inventoryItemIds)
                ->where('branch_id', $validated['destination_branch_id'])
                ->get()
                ->keyBy('id');

            if ($validInventoryItems->count() !== $inventoryItemIds->count()) {
                throw ValidationException::withMessages([
                    'items' => 'Inventory destination items must belong to the delivery destination branch.',
                ]);
            }

            $unitMismatches = collect($validated['items'])
                ->where('allocated_to', 'inventory')
                ->filter(function (array $row) use ($validInventoryItems): bool {
                    $item = $validInventoryItems->get((int) ($row['item_id'] ?? 0));

                    return $item && ! InventoryUnit::matches($row['unit'] ?? null, $item->unit);
                })
                ->map(fn (array $row): string => (string) $row['description'])
                ->values();

            if ($unitMismatches->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'items' => 'The following inventory destinations have a unit mismatch: '
                        .$unitMismatches->implode(', ')
                        .'. The delivery unit must match the selected inventory item unit.',
                ]);
            }
        }

        $transferSourceItemId = $request->integer('source_item_id') ?: null;
        $isTransfer = (bool) $transferSourceItemId;
        $isAutoApprove = $isTransfer
            ? false
            : ($request->user()->isAdmin() || $request->user()->isBranchManager());

        $voucherOptions = $isAutoApprove ? $request->validate(DeliveryApvService::rules()) : [];

        DB::transaction(function () use ($validated, $request, $isAutoApprove, $voucherOptions): void {
            $transferSourceItemId = $request->integer('source_item_id') ?: null;
            $sourceItem = $transferSourceItemId ? Item::query()->find($transferSourceItemId) : null;

            $amountWVat = (float) ($validated['amount_w_vat'] ?? 0);
            $split = VatCalculator::split($amountWVat);

            $delivery = Delivery::create([
                'reference_number' => 'DLV-'.now()->format('YmdHis').'-'.random_int(100, 999),
                'delivery_date' => $validated['delivery_date'] ?? now()->toDateString(),
                'supplier_id' => $sourceItem ? null : ($validated['supplier_id'] ?? null),
                'source_branch_id' => $sourceItem ? (int) $sourceItem->branch_id : ($validated['source_branch_id'] ?? null),
                'destination_branch_id' => $validated['destination_branch_id'],
                'status' => $isAutoApprove ? 'received' : 'pending',
                'created_by' => $request->user()->id,
                'approved_by' => $isAutoApprove ? $request->user()->id : null,
                'approved_at' => $isAutoApprove ? now() : null,
                'tin' => $validated['tin'] ?? null,
                'address' => $validated['address'] ?? null,
                'si_no' => $validated['si_no'] ?? null,
                'amount_w_vat' => $amountWVat,
                'vat' => $split['vat'],
                'net_purchases' => $split['net_purchases'],
                'vat_exempt' => (float) ($validated['vat_exempt'] ?? 0),
                'non_vat_purchase' => (float) ($validated['non_vat_purchase'] ?? 0),
                'ewt_rate' => (float) ($validated['ewt_rate'] ?? 0),
            ]);
            $delivery->applyEwt();
            $delivery->save();

            $transactionDate = $delivery->delivery_date?->copy()->startOfDay();

            foreach ($validated['items'] as $row) {
                $deliveryItem = DeliveryItem::create([
                    'delivery_id' => $delivery->id,
                    'item_id' => ! empty($row['item_id']) ? $row['item_id'] : null,
                    'source_item_id' => $sourceItem ? $sourceItem->id : null,
                    'description' => $row['description'],
                    'quantity' => $row['quantity'],
                    'unit' => $row['unit'],
                    'price' => $row['price'] ?? null,
                    'allocated_to' => $row['allocated_to'],
                ]);

                if ($isAutoApprove && $row['allocated_to'] === 'inventory' && ! empty($row['item_id'])) {
                    $linkedItem = Item::find($row['item_id']);
                    if ($linkedItem) {
                        $this->applyInventoryIncrease(
                            $linkedItem,
                            $deliveryItem,
                            $request->user()->id,
                            'FROM DELIVERY: '.$delivery->reference_number,
                            $transactionDate
                        );
                    }
                }
                // Production allocations: no transaction log yet
            }

            if ($isAutoApprove && $sourceItem) {
                $delivery->loadMissing('items');
                foreach ($delivery->items as $delItem) {
                    $beginning = (float) $sourceItem->quantity;
                    $this->inventoryService->decrease($sourceItem, (float) $delItem->quantity);
                    $remaining = (float) $sourceItem->quantity;
                    $this->recordInventoryTransaction(
                        $sourceItem,
                        'out',
                        (float) $delItem->quantity,
                        'TO BRANCH TRANSFER: '.$delivery->reference_number,
                        $request->user()->id,
                        $beginning,
                        $sourceItem->unit_price ? (float) $sourceItem->unit_price : null,
                        $remaining,
                        $transactionDate
                    );
                }
            }

            if ($isAutoApprove) {
                $this->createProductionOrderFromDelivery($delivery, $request->user()->id);
                $this->deliveryApvService->createForDelivery(
                    $delivery,
                    $request->user()->id,
                    $voucherOptions['voucher_type'] ?? 'apv',
                    Arr::only($voucherOptions, ['pcv_no', 'cv_no', 'cv_payment_method']),
                );
            }
        });

        $message = $isAutoApprove
            ? 'Delivery created and automatically approved.'
            : 'Delivery record created and marked as pending.';

        return redirect()->route('deliveries.index')->with('success', $message);
    }

    public function show(Delivery $delivery): View
    {
        Gate::authorize('view', $delivery);
        $delivery->loadMissing(['items.item.category', 'supplier', 'destinationBranch', 'sourceBranch', 'creator', 'approver']);

        return view('deliveries.view', compact('delivery'));
    }

    public function edit(Request $request, Delivery $delivery): View
    {
        Gate::authorize('update', $delivery);

        $delivery->loadMissing('items.item');

        $items = Item::query()
            ->with(['category.location', 'branch'])
            ->orderBy('name')
            ->get();

        return view('deliveries.edit', [
            'delivery' => $delivery,
            'user' => $request->user(),
            'branches' => Branch::query()->where('is_active', true)->orderBy('name')->get(),
            'suppliers' => Supplier::query()->orderBy('name')->get(),
            'itemsForModal' => $items->map(fn (Item $i) => [
                'id' => $i->id,
                'name' => $i->name,
                'unit' => $i->unit,
                'unit_key' => InventoryUnit::normalize($i->unit),
                'quantity' => (float) $i->quantity,
                'unit_price' => $i->unit_price ? (float) $i->unit_price : null,
                'location' => $i->category?->location?->name ?? 'N/A',
                'category' => $i->category?->name ?? 'N/A',
                'branch_id' => $i->branch_id,
            ])->values(),
            'selectedBranchId' => (int) $delivery->destination_branch_id,
            'deliveryUnitOptions' => InventoryUnit::options(),
        ]);
    }

    public function update(StoreDeliveryRequest $request, Delivery $delivery): RedirectResponse
    {
        Gate::authorize('update', $delivery);
        $validated = $request->validated();

        $inventoryItemIds = collect($validated['items'])
            ->where('allocated_to', 'inventory')
            ->pluck('item_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique();

        if ($inventoryItemIds->isNotEmpty()) {
            $validInventoryItems = Item::query()
                ->whereIn('id', $inventoryItemIds)
                ->where('branch_id', $validated['destination_branch_id'])
                ->get()
                ->keyBy('id');

            if ($validInventoryItems->count() !== $inventoryItemIds->count()) {
                throw ValidationException::withMessages([
                    'items' => 'Inventory destination items must belong to the delivery destination branch.',
                ]);
            }
        }

        DB::transaction(function () use ($validated, $delivery): void {
            $delivery = Delivery::query()->lockForUpdate()->findOrFail($delivery->id);

            if (! $delivery->isPending()) {
                throw ValidationException::withMessages([
                    'delivery' => 'This delivery is no longer pending and can no longer be edited.',
                ]);
            }

            $amountWVat = (float) ($validated['amount_w_vat'] ?? 0);
            $split = VatCalculator::split($amountWVat);

            $delivery->update([
                'delivery_date' => $validated['delivery_date'] ?? $delivery->delivery_date,
                'supplier_id' => $validated['supplier_id'] ?? $delivery->supplier_id,
                'destination_branch_id' => $validated['destination_branch_id'],
                'tin' => $validated['tin'] ?? null,
                'address' => $validated['address'] ?? null,
                'si_no' => $validated['si_no'] ?? null,
                'amount_w_vat' => $amountWVat,
                'vat' => $split['vat'],
                'net_purchases' => $split['net_purchases'],
                'vat_exempt' => (float) ($validated['vat_exempt'] ?? 0),
                'non_vat_purchase' => (float) ($validated['non_vat_purchase'] ?? 0),
                'ewt_rate' => (float) ($validated['ewt_rate'] ?? 0),
            ]);
            $delivery->applyEwt();
            $delivery->save();

            // No inventory has been posted yet for a pending delivery, so the
            // item rows can simply be replaced wholesale.
            $delivery->items()->delete();
            foreach ($validated['items'] as $row) {
                DeliveryItem::create([
                    'delivery_id' => $delivery->id,
                    'item_id' => ! empty($row['item_id']) ? $row['item_id'] : null,
                    'description' => $row['description'],
                    'quantity' => $row['quantity'],
                    'unit' => $row['unit'],
                    'price' => $row['price'] ?? null,
                    'allocated_to' => $row['allocated_to'],
                ]);
            }
        });

        return redirect()->route('deliveries.show', $delivery)->with('success', 'Delivery updated successfully.');
    }

    public function reject(Request $request, Delivery $delivery): RedirectResponse
    {
        Gate::authorize('approve', $delivery);

        $validated = $request->validate([
            'rejection_remarks' => ['required', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($delivery, $validated, $request): void {
            $delivery = Delivery::query()->lockForUpdate()->findOrFail($delivery->id);

            if (! $delivery->isPending()) {
                throw ValidationException::withMessages([
                    'delivery' => 'Only a pending delivery can be rejected.',
                ]);
            }

            $delivery->update([
                'status' => 'rejected',
                'approved_by' => $request->user()->id,
                'approved_at' => now(),
                'rejection_remarks' => $validated['rejection_remarks'],
            ]);
        });

        return redirect()->route('deliveries.index')->with('success', 'Delivery rejected.');
    }

    public function updatePrices(Request $request, Delivery $delivery): RedirectResponse
    {
        if (! $request->user()->isAdmin()) {
            abort(403, 'Only admins can update delivery prices.');
        }

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.delivery_item_id' => ['required', 'exists:delivery_items,id'],
            'items.*.price' => ['nullable', 'numeric', 'min:0'],
        ]);

        DB::transaction(function () use ($delivery, $validated): void {
            $delivery->loadMissing('items');
            $priceMap = collect($validated['items'])->keyBy('delivery_item_id');

            foreach ($delivery->items as $item) {
                $row = $priceMap->get($item->id);
                if (! $row) {
                    continue;
                }

                $item->price = Arr::exists($row, 'price') ? $row['price'] : null;
                $item->save();
            }
        });

        return redirect()->route('deliveries.show', $delivery)->with('success', 'Delivery prices updated successfully.');
    }

    /**
     * Admins and the destination branch's manager can correct the delivery
     * date at any status. For an approved delivery the records it already
     * posted (inventory movements, production orders, the unpaid APV) are
     * moved to the new date too, so reports stay consistent.
     */
    public function updateDate(Request $request, Delivery $delivery): RedirectResponse
    {
        Gate::authorize('updateDate', $delivery);

        $validated = $request->validate([
            'delivery_date' => ['required', 'date'],
        ]);

        DB::transaction(function () use ($delivery, $validated): void {
            $delivery = Delivery::query()->lockForUpdate()->with('items')->findOrFail($delivery->id);

            $oldDate = $delivery->delivery_date?->toDateString();
            $newDate = \Illuminate\Support\Carbon::parse($validated['delivery_date'])->toDateString();

            if ($oldDate === $newDate) {
                return;
            }

            $delivery->update(['delivery_date' => $newDate]);

            if (! $delivery->isReceived()) {
                return;
            }

            InventoryTransaction::query()
                ->whereIn('reason', [
                    'FROM DELIVERY: '.$delivery->reference_number,
                    'TO BRANCH TRANSFER: '.$delivery->reference_number,
                ])
                ->update(['transaction_date' => $newDate.' 00:00:00']);

            if ($oldDate) {
                ProductionOrder::query()
                    ->whereHas('inputs', fn ($q) => $q->whereIn('delivery_item_id', $delivery->items->pluck('id')))
                    ->whereDate('production_date', $oldDate)
                    ->update(['production_date' => $newDate]);

                $delivery->purchaseVoucher()
                    ->where('status', 'unpaid')
                    ->whereDate('date', $oldDate)
                    ->update(['date' => $newDate]);

                $delivery->pettyCashVoucher()
                    ->whereNull('check_voucher_id')
                    ->whereDate('date', $oldDate)
                    ->update(['date' => $newDate]);

                $delivery->checkVoucher()
                    ->where('status', 'draft')
                    ->whereDate('date', $oldDate)
                    ->update(['date' => $newDate]);
            }
        });

        return redirect()->route('deliveries.show', $delivery)->with('success', 'Delivery date updated successfully.');
    }

    public function approve(Request $request, Delivery $delivery): RedirectResponse
    {
        $branchId = $this->resolveBranchId($request);
        if ($branchId
            && (int) $delivery->destination_branch_id !== $branchId
            && (int) $delivery->source_branch_id !== $branchId) {
            abort(403, 'This delivery is outside your active branch.');
        }

        Gate::authorize('approve', $delivery);

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.delivery_item_id' => ['required', 'exists:delivery_items,id'],
            'items.*.allocated_to' => ['required', 'in:inventory,production'],
            ...DeliveryApvService::rules(),
        ]);

        if ($delivery->status === 'received') {
            return redirect()->route('deliveries.index')->with('error', 'Delivery already approved.');
        }

        $delivery->loadMissing('items.item');
        $allocations = collect($validated['items'])->keyBy('delivery_item_id');
        $invalidInventoryDestination = $delivery->items->contains(function (DeliveryItem $item) use ($allocations, $delivery): bool {
            $allocation = $allocations->get($item->id);
            $allocatedTo = $allocation['allocated_to'] ?? $item->allocated_to;

            return $allocatedTo === 'inventory'
                && (! $item->item || (int) $item->item->branch_id !== (int) $delivery->destination_branch_id);
        });

        if ($invalidInventoryDestination) {
            throw ValidationException::withMessages([
                'items' => 'Every inventory allocation must select an item from the delivery destination branch.',
            ]);
        }

        $unitMismatches = $delivery->items
            ->filter(function (DeliveryItem $item) use ($allocations): bool {
                $allocation = $allocations->get($item->id);
                $allocatedTo = $allocation['allocated_to'] ?? $item->allocated_to;

                return $allocatedTo === 'inventory'
                    && $item->item
                    && ! InventoryUnit::matches($item->unit, $item->item->unit);
            })
            ->map(fn (DeliveryItem $item): string => $item->description ?: ($item->item?->name ?? "Delivery item #{$item->id}"))
            ->values();

        if ($unitMismatches->isNotEmpty()) {
            throw ValidationException::withMessages([
                'items' => 'The following inventory destinations have a unit mismatch: '
                    .$unitMismatches->implode(', ')
                    .'. The delivery unit must match the selected inventory item unit.',
            ]);
        }

        DB::transaction(function () use ($delivery, $validated, $request): void {
            $delivery = Delivery::query()->lockForUpdate()->findOrFail($delivery->id);

            if ($delivery->status === 'received') {
                throw ValidationException::withMessages([
                    'delivery' => 'Delivery already approved.',
                ]);
            }

            $delivery->loadMissing('items.item');
            $allocations = collect($validated['items'])->keyBy('delivery_item_id');
            $transactionDate = $delivery->delivery_date?->copy()->startOfDay();

            foreach ($delivery->items as $item) {
                $allocation = $allocations->get($item->id);
                if (! $allocation) {
                    // use pre-set allocated_to if not sent from form
                    if ($item->allocated_to === 'inventory' && $item->item) {
                        $this->applyInventoryIncrease(
                            $item->item,
                            $item,
                            $request->user()->id,
                            'FROM DELIVERY: '.$delivery->reference_number,
                            $transactionDate
                        );
                    }

                    // production: no transaction log at this stage
                    continue;
                }

                $item->allocated_to = $allocation['allocated_to'];
                $item->save();

                if ($item->allocated_to === 'inventory' && $item->item) {
                    $this->applyInventoryIncrease(
                        $item->item,
                        $item,
                        $request->user()->id,
                        'FROM DELIVERY: '.$delivery->reference_number,
                        $transactionDate
                    );
                }
                // production: no transaction log at this stage
            }

            $delivery->update([
                'status' => 'received',
                'approved_by' => $request->user()->id,
                'approved_at' => now(),
            ]);

            Transfer::query()
                ->where('delivery_id', $delivery->id)
                ->where('status', 'pending')
                ->update([
                    'status' => 'approved',
                    'approved_by' => $request->user()->id,
                ]);

            if ($delivery->source_branch_id) {
                $delivery->loadMissing('items.sourceItem');
                foreach ($delivery->items as $item) {
                    if (! $item->sourceItem) {
                        continue;
                    }

                    $sourceItem = Item::query()->lockForUpdate()->findOrFail($item->sourceItem->id);
                    $beginning = (float) $sourceItem->quantity;
                    $this->inventoryService->decrease($sourceItem, (float) $item->quantity);
                    $remaining = (float) $sourceItem->quantity;
                    $this->recordInventoryTransaction(
                        $sourceItem,
                        'out',
                        (float) $item->quantity,
                        'TO BRANCH TRANSFER: '.$delivery->reference_number,
                        $request->user()->id,
                        $beginning,
                        $sourceItem->unit_price ? (float) $sourceItem->unit_price : null,
                        $remaining,
                        $transactionDate
                    );
                }
            }

            $this->createProductionOrderFromDelivery($delivery, $request->user()->id);
            $this->deliveryApvService->createForDelivery(
                $delivery,
                $request->user()->id,
                $validated['voucher_type'] ?? 'apv',
                Arr::only($validated, ['pcv_no', 'cv_no', 'cv_payment_method']),
            );
        });

        return redirect()->route('deliveries.index')->with('success', 'Delivery approved successfully.');
    }

    public function destroy(Request $request, Delivery $delivery, \App\Services\DeliveryDeletionService $deletionService): RedirectResponse
    {
        Gate::authorize('delete', $delivery);

        $reference = $delivery->reference_number ?: ('#'.$delivery->id);

        $deletionService->delete($delivery, $request->user()->id);

        return redirect()
            ->route('deliveries.index')
            ->with('success', 'Delivery '.$reference.' deleted. All inventory changes and linked production records were reversed.');
    }

    public function pending(Request $request): View
    {
        $user = $request->user();
        $branchId = $this->resolveBranchId($request);
        $sort = (string) $request->input('sort', 'created_at');
        $direction = strtolower((string) $request->input('direction', 'desc')) === 'asc' ? 'asc' : 'desc';
        $allowedSort = ['reference_number', 'supplier_name', 'destination_branch', 'items_count', 'delivery_date', 'created_at', 'status'];

        if (! in_array($sort, $allowedSort, true)) {
            $sort = 'created_at';
        }

        $deliveries = Delivery::query()
            ->select('deliveries.*')
            ->with(['items.item.category.location', 'supplier', 'sourceBranch', 'destinationBranch', 'creator'])
            ->withCount('items')
            ->where('status', 'pending')
            ->when(! $user->isAdmin(), function ($query) use ($user) {
                $query->where(function ($inner) use ($user) {
                    $inner->where('destination_branch_id', $user->branch_id)
                        ->orWhere('source_branch_id', $user->branch_id);
                });
            })
            ->when($branchId, function ($query, $branchId) {
                $query->where(function ($inner) use ($branchId) {
                    $inner->where('destination_branch_id', $branchId)
                        ->orWhere('source_branch_id', $branchId);
                });
            })
            ->when(request('search'), fn ($q, $s) => $q->where('reference_number', 'like', "%$s%"))
            ->when($sort === 'supplier_name', fn ($query) => $query
                ->leftJoin('suppliers', 'deliveries.supplier_id', '=', 'suppliers.id')
                ->leftJoin('branches as source_sort_branches', 'deliveries.source_branch_id', '=', 'source_sort_branches.id')
                ->orderByRaw("COALESCE(source_sort_branches.name, suppliers.name) {$direction}")
            )
            ->when($sort === 'destination_branch', fn ($query) => $query
                ->leftJoin('branches as destination_sort_branches', 'deliveries.destination_branch_id', '=', 'destination_sort_branches.id')
                ->orderBy('destination_sort_branches.name', $direction)
            )
            ->when($sort === 'items_count', fn ($query) => $query->orderBy('items_count', $direction))
            ->when(in_array($sort, ['reference_number', 'delivery_date', 'created_at', 'status'], true), fn ($query) => $query->orderBy("deliveries.{$sort}", $direction))
            ->orderBy('deliveries.created_at', 'desc')
            ->paginate($this->perPage(request(), 10))->withQueryString();

        return view('deliveries.pending', [
            'deliveries' => $deliveries,
            'branches' => Branch::query()->where('is_active', true)->orderBy('name')->get(),
            'items' => Item::query()
                ->with(['category.location', 'branch'])
                ->when($branchId, fn ($query, $branchId) => $query->where('branch_id', $branchId))
                ->orderBy('name')
                ->get(),
            'selectedBranchId' => $branchId,
        ]);
    }

    private function resolveBranchId(Request $request): ?int
    {
        $user = $request->user();

        if ($user->isAdmin()) {
            return $request->session()->get('selected_branch_id') ?: null;
        }

        return $user->branch_id ? (int) $user->branch_id : null;
    }

    private function applyInventoryIncrease(
        Item $linkedItem,
        DeliveryItem $deliveryItem,
        ?int $actorId = null,
        ?string $reason = null,
        ?\DateTimeInterface $transactionDate = null,
    ): void {
        $qty = (float) $deliveryItem->quantity;
        $price = (float) ($deliveryItem->price ?? 0);
        $unitPrice = ($price > 0 && $qty > 0) ? $price / $qty : null;

        $beginning = (float) $linkedItem->quantity;

        if ($unitPrice !== null) {
            $this->inventoryService->increaseWithPrice($linkedItem, $qty, $unitPrice);
        } else {
            $this->inventoryService->increase($linkedItem, $qty);
        }

        $remaining = (float) $linkedItem->quantity;

        $this->recordInventoryTransaction(
            $linkedItem,
            'in',
            $qty,
            $reason ?? 'Approved delivery',
            $actorId,
            $beginning,
            $unitPrice,
            $remaining,
            $transactionDate
        );
    }

    private function recordInventoryTransaction(
        Item $item,
        string $type,
        float $quantity,
        string $reason,
        ?int $actorId = null,
        ?float $beginningQuantity = null,
        ?float $transactionPrice = null,
        ?float $remainingQuantity = null,
        ?\DateTimeInterface $transactionDate = null,
    ): void {
        InventoryTransaction::create([
            'item_id' => $item->id,
            'branch_id' => $item->branch_id,
            'type' => $type,
            'quantity' => $quantity,
            'beginning_quantity' => $beginningQuantity,
            'remaining_quantity' => $remainingQuantity,
            'transaction_price' => $transactionPrice,
            'transaction_date' => $transactionDate ?? now(),
            'reason' => $reason,
            'status' => 'approved',
            'created_by' => $actorId,
        ]);
    }

    private function createProductionOrderFromDelivery(Delivery $delivery, int $actorId): void
    {
        $delivery->loadMissing('items.item');

        $productionItems = $delivery->items
            ->filter(fn (DeliveryItem $item): bool => $item->allocated_to === 'production');

        $availableItems = $productionItems
            ->filter(fn (DeliveryItem $item): bool => ! ProductionInput::query()->where('delivery_item_id', $item->id)->exists())
            ->values();

        if ($availableItems->isEmpty()) {
            return;
        }

        // Production of delivered raw materials starts on the day they were
        // delivered, not on the day someone got around to approving it.
        $productionDate = ($delivery->delivery_date ?? now())->toDateString();

        foreach ($availableItems as $deliveryItem) {
            $order = ProductionOrder::create([
                'branch_id' => $delivery->destination_branch_id,
                'status' => 'in_progress',
                'production_date' => $productionDate,
                'created_by' => $actorId,
            ]);

            ProductionInput::create([
                'production_order_id' => $order->id,
                'item_id' => $deliveryItem->item_id,
                'delivery_item_id' => $deliveryItem->id,
                'quantity_used' => $deliveryItem->quantity,
                'unit' => $deliveryItem->item?->unit ?? $deliveryItem->unit,
            ]);
        }
    }
}
