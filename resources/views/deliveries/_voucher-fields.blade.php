{{--
    "Encode to Purchases as" choice for approving a supplier delivery:
    APV (default), PCV or CV. PCV/CV need their physical voucher number.
    Fields show/hide by the select; the script is pushed once per page.
--}}
@php($fieldId = $fieldId ?? 'voucher-'.uniqid())
<div class="delivery-voucher-fields text-start" data-voucher-fields>
    <div class="row g-2 align-items-end">
        <div class="col-sm-4">
            <label for="{{ $fieldId }}-type" class="form-label small fw-semibold mb-1">Encode to Purchases as</label>
            <select name="voucher_type" id="{{ $fieldId }}-type" class="form-select form-select-sm" data-voucher-type>
                <option value="apv" @selected(old('voucher_type', 'apv') === 'apv')>APV — Accounts Payable Voucher</option>
                <option value="pcv" @selected(old('voucher_type') === 'pcv')>PCV — Petty Cash Voucher</option>
                <option value="cv" @selected(old('voucher_type') === 'cv')>CV — Check Voucher (COD Purchase)</option>
            </select>
        </div>
        <div class="col-sm-4" data-voucher-show="pcv" hidden>
            <label for="{{ $fieldId }}-pcv" class="form-label small fw-semibold mb-1">PCV No.</label>
            <input type="text" name="pcv_no" id="{{ $fieldId }}-pcv" class="form-control form-control-sm" maxlength="50" value="{{ old('pcv_no') }}">
        </div>
        <div class="col-sm-4" data-voucher-show="cv" hidden>
            <label for="{{ $fieldId }}-cv" class="form-label small fw-semibold mb-1">CV No.</label>
            <input type="text" name="cv_no" id="{{ $fieldId }}-cv" class="form-control form-control-sm" maxlength="50" value="{{ old('cv_no') }}">
        </div>
        <div class="col-sm-4" data-voucher-show="cv" hidden>
            <label for="{{ $fieldId }}-method" class="form-label small fw-semibold mb-1">Payment Method</label>
            <select name="cv_payment_method" id="{{ $fieldId }}-method" class="form-select form-select-sm">
                @foreach(['cash' => 'Cash', 'check' => 'Check', 'bank_transfer' => 'Bank Transfer', 'online' => 'Online'] as $value => $label)
                    <option value="{{ $value }}" @selected(old('cv_payment_method', 'cash') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
    </div>
    @foreach(['voucher_type', 'pcv_no', 'cv_no', 'cv_payment_method'] as $field)
        @error($field) <div class="text-danger small mt-1">{{ $message }}</div> @enderror
    @endforeach
</div>

@once
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    function syncVoucherFields(wrapper) {
        const type = wrapper.querySelector('[data-voucher-type]').value;
        wrapper.querySelectorAll('[data-voucher-show]').forEach(function (el) {
            const show = el.dataset.voucherShow === type;
            el.hidden = !show;
            el.querySelectorAll('input, select').forEach(function (input) {
                input.disabled = !show;
                if (input.tagName === 'INPUT') input.required = show;
            });
        });
    }

    document.querySelectorAll('[data-voucher-fields]').forEach(function (wrapper) {
        syncVoucherFields(wrapper);
        wrapper.querySelector('[data-voucher-type]').addEventListener('change', function () {
            syncVoucherFields(wrapper);
        });
    });
});
</script>
@endpush
@endonce
