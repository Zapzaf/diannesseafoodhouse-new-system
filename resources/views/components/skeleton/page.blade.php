{{-- Shown over the page content by skeleton.js while the next page is on its way. --}}
<template id="pageSkeleton">
    <div class="page-skeleton" role="status">
        <span class="visually-hidden">Loading page...</span>
        <div class="page-skeleton-heading" aria-hidden="true">
            <div class="skeleton skeleton-title"></div>
            <div class="skeleton skeleton-control"></div>
        </div>
        @for($card = 0; $card < 4; $card++)
        <div class="skeleton-card p-4 mb-4" aria-hidden="true">
            <div class="d-flex align-items-center gap-2 mb-3">
                <div class="skeleton skeleton-icon"></div>
                <div class="skeleton skeleton-line mb-0" style="width: 25%;"></div>
            </div>
            <div class="skeleton skeleton-line"></div>
            <div class="skeleton skeleton-line" style="width: 85%;"></div>
            <div class="d-flex justify-content-between mt-4">
                <div class="skeleton skeleton-line mb-0" style="width: 18%;"></div>
                <div class="skeleton skeleton-line mb-0" style="width: 18%;"></div>
            </div>
        </div>
        @endfor
    </div>
</template>
