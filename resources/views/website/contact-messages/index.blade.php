@extends('layouts.app')

@section('page_title', 'Contact Messages - Dianne\'s Seafood House')

@section('content')
    <x-page-header title="Contact Messages" subtitle="Messages sent from the website's contact form" icon="mail">
        <a class="btn btn-primary" href="{{ route('website.contact-details.edit') }}">
            <i class="me-1" data-lucide="phone"></i> Contact Details
        </a>
    </x-page-header>
    <div class="container-xl px-4">
        @include('layouts.alerts')
        <div class="card shadow-sm">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <select id="readFilter" class="form-select form-select-sm" style="max-width: 200px;" aria-label="Filter by read state">
                    <option value="">All messages</option>
                    <option value="0">Unread</option>
                    <option value="1">Read</option>
                </select>
                <input type="text" id="searchInput" class="form-control form-control-sm" placeholder="Search messages..." style="max-width: 280px;">
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered table-striped align-middle" id="contactMessagesTable" data-server-sort="1">
                        <thead class="table-dark">
                            <tr>
                                <th>Received</th>
                                <th>From</th>
                                <th>Subject</th>
                                <th>Status</th>
                                <th class="table-actions-head">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="tableBody"><tr><td colspan="5" class="text-center py-4"><div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading...</span></div></td></tr></tbody>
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
    const baseUrl = @json(url('/website/contact-messages'));
    const fmtDate = (value) => new Date(value).toLocaleString('en-PH', { year: 'numeric', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' });
    IndexTableBridge.init({
        tableId: 'contactMessagesTable',
        dataUrl: @json(route('website.contact-messages.data')),
        searchInputId: 'searchInput',
        perPageId: 'perPage',
        filterInputId: 'readFilter',
        filterParam: 'read',
        sortColumns: ['created_at', 'name', 'subject', 'is_read'],
        defaultSort: 'created_at',
        defaultDirection: 'desc',
        emptyMessage: 'No messages yet.',
        colspan: 5,
        renderRow: function(msg, ctx) {
            const weight = msg.is_read ? '' : 'fw-bold';
            return `
                <tr>
                    <td class="text-nowrap ${weight}">${fmtDate(msg.created_at)}</td>
                    <td class="${weight}"><div>${ctx.escapeHtml(msg.name)}</div><div class="small text-muted">${ctx.escapeHtml(msg.email)}</div></td>
                    <td class="${weight}">${ctx.escapeHtml(msg.subject)}</td>
                    <td>${msg.is_read ? '<span class="badge bg-secondary">Read</span>' : '<span class="badge bg-primary">New</span>'}</td>
                    <td class="table-actions-cell text-nowrap">
                        <a href="${baseUrl}/${msg.id}" class="btn btn-sm btn-primary text-white" title="Open"><i data-lucide="eye"></i></a>
                    </td>
                </tr>`;
        }
    });
});
</script>
@endpush
