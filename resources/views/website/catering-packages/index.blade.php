@extends('layouts.app')

@section('page_title', 'Catering Packages - Dianne\'s Seafood House')

@section('content')
    <x-page-header title="Catering Packages" subtitle="Packages and food trays shown on the website's catering page" icon="package">
        <a class="btn btn-outline-light me-2" href="{{ route('website.catering-categories.index') }}">
            <i class="me-1" data-lucide="layers"></i> Categories
        </a>
        <a class="btn btn-primary" href="{{ route('website.catering-packages.create') }}">
            <i class="me-1" data-lucide="plus"></i> New Package
        </a>
    </x-page-header>
    <div class="container-xl px-4">
        @include('layouts.alerts')
        <div class="card shadow-sm">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <select id="categoryFilter" class="form-select form-select-sm" style="max-width: 240px;" aria-label="Filter by category">
                    <option value="">All categories</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}">{{ $category->name }}</option>
                    @endforeach
                </select>
                <input type="text" id="searchInput" class="form-control form-control-sm" placeholder="Search packages..." style="max-width: 280px;">
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered table-striped align-middle" id="cateringPackagesTable" data-server-sort="1">
                        <thead class="table-dark">
                            <tr>
                                <th>Order</th>
                                <th>Package</th>
                                <th>Category</th>
                                <th>Pax</th>
                                <th>Price</th>
                                <th>Website</th>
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
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const baseUrl = @json(url('/website/catering-packages'));
    const peso = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' });
    IndexTableBridge.init({
        tableId: 'cateringPackagesTable',
        dataUrl: @json(route('website.catering-packages.data')),
        searchInputId: 'searchInput',
        perPageId: 'perPage',
        filterInputId: 'categoryFilter',
        filterParam: 'category_id',
        sortColumns: ['sort_order', 'name', null, 'pax_min', 'price', null],
        defaultSort: 'sort_order',
        defaultDirection: 'asc',
        emptyMessage: 'No catering packages found.',
        colspan: 7,
        renderRow: function(pkg, ctx) {
            const price = pkg.price !== null ? `${peso.format(pkg.price)} <span class="text-muted small">${ctx.escapeHtml(pkg.price_unit)}</span>` : '<span class="text-muted">On request</span>';
            return `
                <tr>
                    <td>${pkg.sort_order}</td>
                    <td>
                        <div class="fw-semibold">${ctx.escapeHtml(pkg.name)} ${pkg.is_featured ? '<span class="badge bg-warning text-dark ms-1">Featured</span>' : ''}</div>
                        <div class="small text-muted">${ctx.escapeHtml(pkg.subtitle || '')}</div>
                    </td>
                    <td>${ctx.escapeHtml(pkg.category ? pkg.category.name : '—')}</td>
                    <td class="text-nowrap">${ctx.escapeHtml(pkg.pax_label || '—')}</td>
                    <td class="text-nowrap">${price}</td>
                    <td>${pkg.is_active ? '<span class="badge bg-success">Shown</span>' : '<span class="badge bg-secondary">Hidden</span>'}</td>
                    <td class="table-actions-cell text-nowrap">
                        <a href="${baseUrl}/${pkg.id}/edit" class="btn btn-sm btn-primary text-white" title="Edit"><i data-lucide="edit"></i></a>
                        <form action="${baseUrl}/${pkg.id}" method="POST" class="d-inline" onsubmit="return confirm('Delete this package?')">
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
