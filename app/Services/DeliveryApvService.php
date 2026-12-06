<?php

namespace App\Services;

use App\Models\ChartOfAccount;
use App\Models\CheckVoucher;
use App\Models\Delivery;
use App\Models\DeliveryItem;
use App\Models\PettyCashVoucher;
use App\Models\PurchaseVoucher;
use App\Support\NameNormalizer;
use App\Support\VatCalculator;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Transfers an approved supplier delivery into the Purchase Module so the
 * purchase exists without anyone re-encoding the invoice. The approver picks
 * where it goes: an unpaid Credit APV (default), a Petty Cash Voucher, or a
 * COD Purchase Check Voucher. Call it inside the approval transaction.
 */
class DeliveryApvService
{
    public const TYPES = ['apv', 'pcv', 'cv'];

    public const CV_PAYMENT_METHODS = ['cash', 'check', 'bank_transfer', 'online'];

    /**
     * Validation rules for the "Encode to Purchases as" choice on an approval
     * form. PCV and CV numbers are the physical voucher numbers, so they're
     * typed in rather than generated.
     */
    public static function rules(): array
    {
        return [
            'voucher_type' => ['nullable', Rule::in(self::TYPES)],
            'pcv_no' => [
                'nullable', 'required_if:voucher_type,pcv', 'string', 'max:50',
                Rule::unique('petty_cash_vouchers', 'pcv_no'),
            ],
            'cv_no' => [
                'nullable', 'required_if:voucher_type,cv', 'string', 'max:50',
                Rule::unique('check_vouchers', 'cv_no')->where(fn ($q) => $q->where('type', 'cod_purchase')),
            ],
            'cv_payment_method' => ['nullable', 'required_if:voucher_type,cv', Rule::in(self::CV_PAYMENT_METHODS)],
        ];
    }

    /**
     * @param  'apv'|'pcv'|'cv'  $voucherType
     * @param  array{pcv_no?: ?string, cv_no?: ?string, cv_payment_method?: ?string}  $details
     */
    public function createForDelivery(
        Delivery $delivery,
        int $actorId,
        string $voucherType = 'apv',
        array $details = [],
    ): PurchaseVoucher|PettyCashVoucher|CheckVoucher|null {
        // Branch transfers move stock between our own branches — nothing is owed.
        if (! $delivery->supplier_id || $delivery->source_branch_id) {
            return null;
        }

        if ($this->alreadyEncoded($delivery)) {
            return null;
        }

        $delivery->loadMissing(['items', 'supplier', 'creator']);

        $amountWVat = round((float) $delivery->amount_w_vat, 2);
        $vatExempt = round((float) $delivery->vat_exempt, 2);
        $nonVat = round((float) $delivery->non_vat_purchase, 2);

        // No invoice amounts encoded on the delivery — fall back to the item
        // line prices, treated as VAT-inclusive like the Amount w/ VAT field.
        if ($amountWVat + $vatExempt + $nonVat <= 0) {
            $amountWVat = round((float) $delivery->items->sum(fn (DeliveryItem $i) => (float) $i->price), 2);
        }

        if ($amountWVat + $vatExempt + $nonVat <= 0) {
            return null; // nothing payable to record
        }

        $voucherType = in_array($voucherType, self::TYPES, true) ? $voucherType : 'apv';
        $delivery->forceFill(['voucher_type' => $voucherType])->save();

        $costAccountId = $this->resolveAccount(config('accounting.delivery_apv.cost_account'), 'debit_expense');

        return match ($voucherType) {
            'pcv' => $this->createPcv($delivery, $actorId, $details, $costAccountId, $amountWVat, $vatExempt, $nonVat),
            'cv' => $this->createCv($delivery, $actorId, $details, $costAccountId, $amountWVat, $vatExempt, $nonVat),
            default => $this->createApv($delivery, $actorId, $costAccountId, $amountWVat, $vatExempt, $nonVat),
        };
    }

    private function alreadyEncoded(Delivery $delivery): bool
    {
        return PurchaseVoucher::query()->where('delivery_id', $delivery->id)->exists()
            || PettyCashVoucher::query()->where('delivery_id', $delivery->id)->exists()
            || CheckVoucher::query()->where('delivery_id', $delivery->id)->exists();
    }

    private function createPcv(
        Delivery $delivery,
        int $actorId,
        array $details,
        int $costAccountId,
        float $amountWVat,
        float $vatExempt,
        float $nonVat,
    ): PettyCashVoucher {
        $voucher = PettyCashVoucher::create([
            'branch_id' => $delivery->destination_branch_id,
            'delivery_id' => $delivery->id,
            'supplier_id' => $delivery->supplier_id,
            'date' => $delivery->delivery_date ?? now()->toDateString(),
            'pcv_no' => $details['pcv_no'],
            'remarks' => 'Auto-generated from approved delivery '.$delivery->reference_number.'.',
            'created_by' => $actorId,
        ]);

        $this->createLineItems($voucher->items(), $delivery, $costAccountId, $amountWVat, $vatExempt, $nonVat);

        return $voucher;
    }

    /**
     * A COD Purchase CV with one receipt covering the whole delivery invoice,
     * the same shape a manually encoded COD CV for a single SI has.
     */
    private function createCv(
        Delivery $delivery,
        int $actorId,
        array $details,
        int $costAccountId,
        float $amountWVat,
        float $vatExempt,
        float $nonVat,
    ): CheckVoucher {
        $split = VatCalculator::split($amountWVat);

        $voucher = new CheckVoucher([
            'branch_id' => $delivery->destination_branch_id,
            'delivery_id' => $delivery->id,
            'supplier_id' => $delivery->supplier_id,
            'date' => $delivery->delivery_date ?? now()->toDateString(),
            'cv_no' => $details['cv_no'],
            'reference_no' => CheckVoucher::nextDisbursementNo(),
            'type' => 'cod_purchase',
            'particulars' => 'Delivery '.$delivery->reference_number,
            'cost_account_id' => $costAccountId,
            'payment_method' => $details['cv_payment_method'] ?? 'cash',
            'payee_name' => $delivery->supplier?->name ?? 'N/A',
            'address' => $delivery->address ?: $delivery->supplier?->address,
            'si_no' => $delivery->si_no,
            'tin' => $delivery->tin ?: $delivery->supplier?->tin,
            'amount_w_vat' => $amountWVat,
            'vat' => $split['vat'],
            'net_purchases' => $split['net_purchases'],
            'vat_exempt' => $vatExempt,
            'non_vat_purchase' => $nonVat,
            'ewt_rate' => (float) $delivery->ewt_rate,
            'remarks' => 'Auto-generated from approved delivery '.$delivery->reference_number.'.',
            'created_by' => $actorId,
        ]);
        $voucher->applyEwt();
        $voucher->save();

        $voucher->receipts()->create([
            'si_no' => $delivery->si_no,
            'supplier_id' => $delivery->supplier_id,
            'cost_account_id' => $costAccountId,
            'amount_w_vat' => $amountWVat,
            'vat' => $split['vat'],
            'net_purchases' => $split['net_purchases'],
            'vat_exempt' => $vatExempt,
            'non_vat_purchase' => $nonVat,
        ]);

        return $voucher;
    }

    private function createApv(
        Delivery $delivery,
        int $actorId,
        int $costAccountId,
        float $amountWVat,
        float $vatExempt,
        float $nonVat,
    ): PurchaseVoucher {
        $creditAccountId = $this->resolveAccount(config('accounting.delivery_apv.credit_account'), 'credit_liability');

        $voucher = PurchaseVoucher::create([
            'branch_id' => $delivery->destination_branch_id,
            'delivery_id' => $delivery->id,
            'date' => $delivery->delivery_date ?? now()->toDateString(),
            'apv_no' => PurchaseVoucher::nextApvNo(),
            'purchase_type' => 'credit',
            'vendor_id' => $delivery->supplier_id,
            'buyer' => $delivery->creator?->name ?? $delivery->supplier?->name ?? 'N/A',
            'si_no' => $delivery->si_no,
            'credit_account_id' => $creditAccountId,
            'status' => 'unpaid',
            'remarks' => 'Auto-generated from approved delivery '.$delivery->reference_number.'.',
            'created_by' => $actorId,
        ]);

        $this->createLineItems($voucher->items(), $delivery, $costAccountId, $amountWVat, $vatExempt, $nonVat);

        return $voucher;
    }

    /**
     * One voucher line per priced delivery item, with the invoice amounts
     * spread across them by line price. APV and PCV items share this shape.
     */
    private function createLineItems(
        HasMany $relation,
        Delivery $delivery,
        int $costAccountId,
        float $amountWVat,
        float $vatExempt,
        float $nonVat,
    ): void {
        $lines = $this->weightedLines($delivery->items);
        $wVatShares = $this->allocate($amountWVat, $lines->pluck('weight'));
        $exemptShares = $this->allocate($vatExempt, $lines->pluck('weight'));
        $nonVatShares = $this->allocate($nonVat, $lines->pluck('weight'));

        foreach ($lines->values() as $index => $line) {
            /** @var DeliveryItem $item */
            $item = $line['item'];
            $split = VatCalculator::split($wVatShares[$index]);

            $relation->create([
                'quantity' => $item->quantity,
                'unit' => $item->unit,
                'particulars' => $item->description ?: ($item->item?->name ?? 'Delivery item #'.$item->id),
                'cost_account_id' => $costAccountId,
                'amount_w_vat' => $wVatShares[$index],
                'vat' => $split['vat'],
                'net_purchases' => $split['net_purchases'],
                'vat_exempt' => $exemptShares[$index],
                'non_vat_purchase' => $nonVatShares[$index],
            ]);
        }
    }

    /**
     * Lines weighted by their line price. Items with no price carry no cost
     * and are left off; if no item has a price, the invoice is split evenly.
     *
     * @return Collection<int, array{item: DeliveryItem, weight: float}>
     */
    private function weightedLines(Collection $items): Collection
    {
        $priced = $items->filter(fn (DeliveryItem $i) => (float) $i->price > 0);

        if ($priced->isNotEmpty()) {
            return $priced->map(fn (DeliveryItem $i) => ['item' => $i, 'weight' => (float) $i->price])->values();
        }

        return $items->map(fn (DeliveryItem $i) => ['item' => $i, 'weight' => 1.0])->values();
    }

    /**
     * Splits an amount across weights in whole centavos; the last line takes
     * the rounding remainder so the parts always sum to the total exactly.
     *
     * @return array<int, float>
     */
    private function allocate(float $total, Collection $weights): array
    {
        $totalCents = (int) round($total * 100);
        $weightSum = (float) $weights->sum();
        $shares = [];
        $allocated = 0;
        $last = $weights->count() - 1;

        foreach ($weights->values() as $index => $weight) {
            $cents = $index === $last
                ? $totalCents - $allocated
                : (int) floor($totalCents * $weight / $weightSum);
            $allocated += $cents;
            $shares[$index] = $cents / 100;
        }

        return $shares;
    }

    private function resolveAccount(string $name, string $type): int
    {
        $account = ChartOfAccount::query()
            ->where('name_normalized', NameNormalizer::normalize($name))
            ->first();

        return ($account ?? ChartOfAccount::create([
            'name' => $name,
            'type' => $type,
            'is_active' => true,
        ]))->id;
    }
}
