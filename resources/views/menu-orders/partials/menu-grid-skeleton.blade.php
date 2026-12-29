{{-- Skeleton screen: placeholder cards shown while the menu items load. --}}
<div class="p-3 p-md-4 menu-order-modal-grid menu-skeleton-grid" id="modalMenuGridSpinner" role="status">
    <span class="visually-hidden">Loading menu items...</span>
    <div class="row g-3" aria-hidden="true">
        @for($i = 0; $i < 8; $i++)
        <div class="col-6 col-md-4 col-lg-3">
            <div class="skeleton-card">
                <div class="skeleton skeleton-photo"></div>
                <div class="p-3">
                    <div class="skeleton skeleton-line" style="width: 80%;"></div>
                    <div class="skeleton skeleton-line" style="width: 45%;"></div>
                    <div class="skeleton skeleton-line" style="width: 55%;"></div>
                    <div class="skeleton skeleton-control"></div>
                </div>
            </div>
        </div>
        @endfor
    </div>
</div>
