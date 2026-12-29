/**
 * Skeleton screens: placeholder shapes shown while content loads.
 * The first-load placeholders are Blade components (components/skeleton/*);
 * this builds the same shapes for content that is reloaded in place, and
 * covers the page while the browser fetches the next one.
 */
window.Skeleton = (function () {
    // Quick responses replace the content directly instead of flashing a skeleton.
    const SHOW_DELAY = 150;
    // A link may turn out not to leave the page (stopped load, unexpected
    // download), so never leave the page covered for longer than this.
    const PAGE_TIMEOUT = 10000;

    const tableTimers = new WeakMap();
    let pageTimer = null;
    let pageElement = null;

    function line() {
        return '<div class="skeleton skeleton-line"></div>';
    }

    function tableRows(columns, rows) {
        return ('<tr class="skeleton-row" aria-hidden="true">' + ('<td>' + line() + '</td>').repeat(columns) + '</tr>').repeat(rows);
    }

    function lines(count) {
        return '<div class="skeleton-lines" role="status"><span class="visually-hidden">Loading...</span>' + line().repeat(count || 3) + '</div>';
    }

    /** Swap a table body for skeleton rows if its reload takes a moment. Call tableDone() when it ends. */
    function tableLoading(tbody) {
        tableDone(tbody);
        tableTimers.set(tbody, window.setTimeout(function () {
            const table = tbody.closest('table');
            const headerRow = table && table.tHead ? table.tHead.rows[0] : null;
            const columns = headerRow ? headerRow.cells.length : 1;
            // Keep roughly the same height so the page doesn't jump.
            const rows = Math.min(Math.max(tbody.rows.length, 3), 15);
            tbody.innerHTML = tableRows(columns, rows);
        }, SHOW_DELAY));
    }

    function tableDone(tbody) {
        window.clearTimeout(tableTimers.get(tbody));
        tableTimers.delete(tbody);
    }

    function hidePage() {
        window.clearTimeout(pageTimer);
        if (pageElement) pageElement.remove();
        pageElement = null;
    }

    /**
     * Cover the content area until the page at url replaces this one. It is laid
     * over the content, not swapped with it, so form input and the scroll
     * position (which list pages remember) are left alone.
     */
    function showPage(url) {
        const target = new URL(url, window.location.href);
        const isFile = /\/(export|storage)(\/|$)/.test(target.pathname);
        const main = document.querySelector('.main-content > main');
        const template = document.getElementById('pageSkeleton');
        if (isFile || target.origin !== window.location.origin || !main || !template) return;

        hidePage();
        pageTimer = window.setTimeout(function () {
            const header = document.querySelector('.glass-header');
            const area = main.getBoundingClientRect();
            const top = Math.max(area.top, header ? header.getBoundingClientRect().bottom : 0, 0);

            pageElement = template.content.firstElementChild.cloneNode(true);
            pageElement.style.top = top + 'px';
            pageElement.style.left = area.left + 'px';
            pageElement.style.width = area.width + 'px';
            main.appendChild(pageElement);

            pageTimer = window.setTimeout(hidePage, PAGE_TIMEOUT);
        }, SHOW_DELAY);
    }

    return {
        tableRows: tableRows,
        lines: lines,
        tableLoading: tableLoading,
        tableDone: tableDone,
        showPage: showPage,
        hidePage: hidePage,
    };
})();
