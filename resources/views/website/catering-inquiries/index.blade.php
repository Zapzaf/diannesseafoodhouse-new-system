@extends('layouts.app')

@section('page_title', 'Catering Inquiries - Dianne\'s Seafood House')

@section('content')
    <x-page-header title="Catering Inquiries" subtitle="Requests sent from the website's catering form" icon="calendar-check">
    </x-page-header>
    <div class="container-xl px-4">
        @include('layouts.alerts')
        <div class="card shadow-sm">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <select id="statusFilter" class="form-select form-select-sm" style="max-width: 200px;" aria-label="Filter by status">
                    <option value="">All statuses</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status }}">{{ ucfirst($status) }}</option>
                    @endforeach
                </select>
                <input type="text" id="searchInput" class="form-control form-control-sm" placeholder="Search name, reference, phone..." style="max-width: 280px;">
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered table-striped align-middle" id="cateringInquiriesTable" data-server-sort="1">
                        <thead class="table-dark">
                            <tr>
                                <th>Received</th>
                                <th>Client</th>
                                <th>Event</th>
                                <th>Pax</th>
                                <th>Package</th>
                                <th>Status</th>
                                <th class="table-actions-head">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="tableBody"><tr><td colspan="7" class="text-center py-4"><div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading...</span></div></td></tr></tbody>
                    </table>
                </div>
            </div>
            <div class="card-footer d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div id="tableInfo" class="text-muted small"></div>
                <nav aria-label="Pagination"><ul id="pagination" class="pagination pagination-sm mb-0"></ul></nav>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script src="{{ asset('js/custom-table.js') }}"></script>
<script src="{{ asset('js/index-table-bridge.js') }}"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const baseUrl = @json(url('/website/catering-inquiries'));
    const badge = { new: 'primary', reviewing: 'info', quoted: 'warning', booked: 'success', cancelled: 'secondary' };
    const fmtDate = (value) => value ? new Date(value).toLocaleDateString('en-PH', { year: 'numeric', month: 'short', day: 'numeric' }) : '—';
    IndexTableBridge.init({
        tableId: 'cateringInquiriesTable',
        dataUrl: @json(route('website.catering-inquiries.data')),
        searchInputId: 'searchInput',
        perPageId: 'perPage',
        filterInputId: 'statusFilter',
        filterParam: 'status',
        sortColumns: ['created_at', 'client_name', 'event_date', 'estimated_guests', null, 'status'],
        defaultSort: 'created_at',
        defaultDirection: 'desc',
        emptyMessage: 'No catering inquiries yet.',
        colspan: 7,
        renderRow: function(inq, ctx) {
            return `
                <tr>
                    <td class="text-nowrap"><div>${fmtDate(inq.created_at)}</div><div class="small font-monospace text-muted">${ctx.escapeHtml(inq.reference_code)}</div></td>
                    <td><div class="fw-semibold">${ctx.escapeHtml(inq.client_name)}</div><div class="small text-muted">${ctx.escapeHtml(inq.phone)}</div></td>
                    <td><div>${ctx.escapeHtml(inq.event_type)}</div><div class="small text-muted">${fmtDate(inq.event_date)} &middot; ${ctx.escapeHtml(inq.venue_location)}</div></td>
                    <td>${inq.estimated_guests}</td>
                    <td class="small">${ctx.escapeHtml(inq.preferred_package || '—')}</td>
                    <td><span class="badge bg-${badge[inq.status] || 'secondary'}">${ctx.escapeHtml(inq.status)}</span></td>
                    <td class="table-actions-cell text-nowrap">
                        <a href="${baseUrl}/${inq.id}" class="btn btn-sm btn-primary text-white" title="View"><i data-lucide="eye"></i></a>
                    </td>
                </tr>`;
        }
    });
});
</script>
@endpush
