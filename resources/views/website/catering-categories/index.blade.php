@extends('layouts.app')

@section('page_title', 'Catering Categories - Dianne\'s Seafood House')

@section('content')
    <x-page-header title="Catering Categories" subtitle="Group catering offers on the website (e.g. Buffet Packages, Food Trays)" icon="layers">
        <a class="btn btn-primary" href="{{ route('website.catering-categories.create') }}">
            <i class="me-1" data-lucide="plus"></i> New Category
        </a>
    </x-page-header>
    <div class="container-xl px-4">
        @include('layouts.alerts')
        @error('category')<div class="alert alert-danger">{{ $message }}</div>@enderror
        <div class="card shadow-sm">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <span></span>
                <input type="text" id="searchInput" class="form-control form-control-sm" placeholder="Search categories..." style="max-width: 280px;">
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered table-striped" id="cateringCategoriesTable" data-server-sort="1">
                        <thead class="table-dark">
                            <tr>
                                <th>Order</th>
                                <th>Name</th>
                                <th>Description</th>
                                <th>Packages</th>
                                <th>Website</th>
                                <th class="table-actions-head">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="tableBody"><tr><td colspan="6" class="text-center py-4"><div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading...</span></div></td></tr></tbody>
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
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const baseUrl = @json(url('/website/catering-categories'));
    IndexTableBridge.init({
        tableId: 'cateringCategoriesTable',
        dataUrl: @json(route('website.catering-categories.data')),
        searchInputId: 'searchInput',
        perPageId: 'perPage',
        filterInputId: null,
        sortColumns: ['sort_order', 'name', null, null, null],
        defaultSort: 'sort_order',
        defaultDirection: 'asc',
        emptyMessage: 'No catering categories yet.',
        colspan: 6,
        renderRow: function(cat, ctx) {
            return `
                <tr>
                    <td>${cat.sort_order}</td>
                    <td class="fw-semibold">${ctx.escapeHtml(cat.name)}</td>
                    <td class="small text-muted">${ctx.escapeHtml(cat.description || '')}</td>
                    <td><a href="${@json(route('website.catering-packages.index'))}?category_id=${cat.id}">${cat.packages_count || 0}</a></td>
                    <td>${cat.is_active ? '<span class="badge bg-success">Shown</span>' : '<span class="badge bg-secondary">Hidden</span>'}</td>
                    <td class="table-actions-cell text-nowrap">
                        <a href="${baseUrl}/${cat.id}/edit" class="btn btn-sm btn-primary text-white" title="Edit"><i data-lucide="edit"></i></a>
                        <form action="${baseUrl}/${cat.id}" method="POST" class="d-inline" onsubmit="return confirm('Delete this category?')">
                            <input type="hidden" name="_token" value="${csrf}">
                            <input type="hidden" name="_method" value="DELETE">
                            <button type="submit" class="btn btn-sm btn-danger text-white" title="Delete"><i data-lucide="trash-2"></i></button>
                        </form>
                    </td>
                </tr>`;
        }
    });
});
</script>
@endpush
