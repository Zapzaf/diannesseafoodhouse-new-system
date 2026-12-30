// Amount for display, such as 1,250.00. Never use it to fill an input.
window.formatAmount = function(value) {
    return Number(value || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
};

/*!
    * Start Bootstrap - SB Admin Pro v2.0.5 (https://shop.startbootstrap.com/product/sb-admin-pro)
    * Copyright 2013-2023 Start Bootstrap
    * Licensed under SEE_LICENSE (https://github.com/StartBootstrap/sb-admin-pro/blob/master/LICENSE)
    */
    window.addEventListener('DOMContentLoaded', event => {
    // Activate Lucide icons
    if (typeof window.refreshLucideIcons === 'function') {
        window.refreshLucideIcons();
    }

    // Enable tooltips globally
    var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl);
    });

    // Enable popovers globally
    var popoverTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="popover"]'));
    var popoverList = popoverTriggerList.map(function (popoverTriggerEl) {
        return new bootstrap.Popover(popoverTriggerEl);
    });

    // Toggle the side navigation
    const sidebarToggle = document.body.querySelector('#sidebarToggle');
    if (sidebarToggle) {
        // Uncomment Below to persist sidebar toggle between refreshes
        // if (localStorage.getItem('sb|sidebar-toggle') === 'true') {
        //     document.body.classList.toggle('sidenav-toggled');
        // }
        sidebarToggle.addEventListener('click', event => {
            event.preventDefault();
            document.body.classList.toggle('sidenav-toggled');
            localStorage.setItem('sb|sidebar-toggle', document.body.classList.contains('sidenav-toggled'));
        });
    }

    // Close side navigation when width < LG
    const sidenavContent = document.body.querySelector('#layoutSidenav_content');
    if (sidenavContent) {
        sidenavContent.addEventListener('click', event => {
            const BOOTSTRAP_LG_WIDTH = 992;
            if (window.innerWidth >= 992) {
                return;
            }
            if (document.body.classList.contains("sidenav-toggled")) {
                document.body.classList.toggle("sidenav-toggled");
            }
        });
    }

    // Add active state to sidbar nav links
    let activatedPath = window.location.pathname.match(/([\w-]+\.html)/, '$1');

    if (activatedPath) {
        activatedPath = activatedPath[0];
    } else {
        activatedPath = 'index.html';
    }

    const targetAnchors = document.body.querySelectorAll('[href="' + activatedPath + '"].nav-link');

    targetAnchors.forEach(targetAnchor => {
        let parentNode = targetAnchor.parentNode;
        while (parentNode !== null && parentNode !== document.documentElement) {
            if (parentNode.classList.contains('collapse')) {
                parentNode.classList.add('show');
                const parentNavLink = document.body.querySelector(
                    '[data-bs-target="#' + parentNode.id + '"]'
                );
                parentNavLink.classList.remove('collapsed');
                parentNavLink.classList.add('active');
            }
            parentNode = parentNode.parentNode;
        }
        targetAnchor.classList.add('active');
    });

    function getCompactPaginationItems(currentPage, lastPage) {
        const pages = new Set([1, 2, lastPage - 1, lastPage, currentPage - 1, currentPage, currentPage + 1]);
        const sortedPages = Array.from(pages)
            .filter(page => page >= 1 && page <= lastPage)
            .sort((a, b) => a - b);

        const items = [];
        for (let i = 0; i < sortedPages.length; i++) {
            const page = sortedPages[i];
            const prev = sortedPages[i - 1];
            if (i > 0 && page - prev > 1) {
                items.push('ellipsis');
            }
            items.push(page);
        }

        return items;
    }

    function createPageItem(page, label, isActive, isDisabled) {
        const activeClass = isActive ? ' active' : '';
        const disabledClass = isDisabled ? ' disabled' : '';
        const safePage = isDisabled ? '' : String(page);
        return `<li class="page-item${activeClass}${disabledClass}"><a class="page-link" href="#" data-page="${safePage}">${label}</a></li>`;
    }

    window.WelheimUI = window.WelheimUI || {};
    window.WelheimUI.renderPagination = function(paginationElement, data) {
        if (!paginationElement || !data) {
            return;
        }

        const currentPage = Math.max(1, Number(data.current_page) || 1);
        const lastPage = Math.max(1, Number(data.last_page) || 1);
        const compactItems = getCompactPaginationItems(currentPage, lastPage);

        let html = '';
        html += createPageItem(currentPage - 1, 'Previous', false, currentPage <= 1);

        compactItems.forEach(item => {
            if (item === 'ellipsis') {
                html += '<li class="page-item disabled"><span class="page-link pagination-ellipsis">...</span></li>';
                return;
            }
            html += createPageItem(item, String(item), item === currentPage, false);
        });

        html += createPageItem(currentPage + 1, '<span class="page-link-label">Next</span><span aria-hidden="true">&rsaquo;</span>', false, currentPage >= lastPage);
        html += `
            <li class="page-item page-jump-item">
                <div class="page-jump-wrap">
                    <input type="number" min="1" max="${lastPage}" aria-label="Go to page" class="form-control js-page-jump-input" placeholder="#">
                    <button type="button" class="btn btn-secondary js-page-jump-btn" disabled>Go</button>
                </div>
            </li>
        `;

        paginationElement.innerHTML = html;

        const pageJumpInput = paginationElement.querySelector('.js-page-jump-input');
        const pageJumpBtn = paginationElement.querySelector('.js-page-jump-btn');

        if (!pageJumpInput || !pageJumpBtn) {
            return;
        }

        function updatePageJumpState() {
            const requestedPage = Number(pageJumpInput.value);
            const isValid = Number.isInteger(requestedPage) && requestedPage >= 1 && requestedPage <= lastPage;

            if (isValid) {
                pageJumpBtn.setAttribute('data-page', String(requestedPage));
            } else {
                pageJumpBtn.setAttribute('data-page', '');
            }

            pageJumpBtn.disabled = !isValid;
        }

        pageJumpInput.addEventListener('input', updatePageJumpState);
        pageJumpInput.addEventListener('change', updatePageJumpState);
        pageJumpInput.addEventListener('keydown', function(event) {
            if (event.key === 'Enter') {
                event.preventDefault();
                updatePageJumpState();
                if (!pageJumpBtn.disabled) {
                    pageJumpBtn.click();
                }
            }
        });
    };

    function getHeaderRow(table) {
        if (!table) {
            return null;
        }

        if (table.tHead && table.tHead.rows && table.tHead.rows.length > 0) {
            return table.tHead.rows[table.tHead.rows.length - 1];
        }

        return table.querySelector('thead tr');
    }

    function getComparableValue(text) {
        const value = (text || '').trim();
        const numericValue = Number(value.replace(/[^0-9.-]/g, ''));
        const dateValue = Date.parse(value);

        if (value !== '' && !Number.isNaN(numericValue) && /\d/.test(value)) {
            return { type: 'number', value: numericValue };
        }

        if (!Number.isNaN(dateValue) && /\d/.test(value)) {
            return { type: 'date', value: dateValue };
        }

        return { type: 'string', value: value.toLowerCase() };
    }

    function sortTableByColumn(table, columnIndex, direction) {
        if (!table || !table.tBodies || table.tBodies.length === 0) {
            return;
        }

        const tbody = table.tBodies[0];
        const collator = new Intl.Collator(undefined, { numeric: true, sensitivity: 'base' });
        const rows = Array.from(tbody.rows).map((row, index) => ({ row: row, index: index }));

        rows.sort((a, b) => {
            const cellA = a.row.cells[columnIndex];
            const cellB = b.row.cells[columnIndex];
            const valueA = getComparableValue(cellA ? cellA.innerText : '');
            const valueB = getComparableValue(cellB ? cellB.innerText : '');

            if (valueA.type === valueB.type && valueA.value !== valueB.value) {
                if (valueA.type === 'number' || valueA.type === 'date') {
                    return direction === 'asc' ? valueA.value - valueB.value : valueB.value - valueA.value;
                }
                return direction === 'asc'
                    ? collator.compare(valueA.value, valueB.value)
                    : collator.compare(valueB.value, valueA.value);
            }

            if (valueA.type !== valueB.type) {
                return direction === 'asc'
                    ? collator.compare(String(valueA.value), String(valueB.value))
                    : collator.compare(String(valueB.value), String(valueA.value));
            }

            return a.index - b.index;
        });

        rows.forEach(item => {
            tbody.appendChild(item.row);
        });

        if (typeof window.refreshLucideIcons === 'function') {
            window.refreshLucideIcons();
        }
    }

    function normalizeSortKey(label) {
        return String(label || '')
            .replace(/\s+/g, ' ')
            .trim()
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '_')
            .replace(/^_+|_+$/g, '');
    }

    function getSortKey(th, originalContent) {
        const explicitKey = (th.dataset.sortKey || '').trim();
        if (explicitKey) {
            return explicitKey;
        }

        return normalizeSortKey(originalContent ? originalContent.textContent : th.textContent);
    }

    function sortServerRenderedTable(table, sortKey, direction) {
        if (!sortKey) {
            return;
        }

        const url = new URL(window.location.href);
        url.searchParams.set('sort', sortKey);
        url.searchParams.set('direction', direction);
        url.searchParams.delete('page');

        if (window.WelheimUI && typeof window.WelheimUI.loadTableUrl === 'function' && window.WelheimUI.loadTableUrl(url.toString(), table)) {
            return;
        }

        window.location.assign(url.toString());
    }

    function applyActionColumnClasses(table) {
        const headerRow = getHeaderRow(table);
        if (!headerRow) {
            return;
        }

        let headers = Array.from(headerRow.cells || []);
        let actionIndex = -1;

        headers.forEach((th, index) => {
            const headerText = (th.textContent || '').trim().toLowerCase();
            if (th.classList.contains('table-actions-head') || /\baction(s)?\b/.test(headerText)) {
                actionIndex = index;
            }
            th.classList.remove('table-actions-head');
        });

        if (actionIndex < 0 && headers.length > 0) {
            const lastIndex = headers.length - 1;
            const lastHeaderText = (headers[lastIndex].textContent || '').trim();
            const hasActionControls = Array.from(table.tBodies || []).some(tbody =>
                Array.from(tbody.rows || []).some(row => {
                    const cell = row.cells[lastIndex];
                    return cell && Boolean(cell.querySelector('a.btn, button.btn, form, .btn, .action-btns, .app-action-group'));
                })
            );

            if (lastHeaderText === '' && hasActionControls) {
                actionIndex = lastIndex;
            }
        }

        Array.from(table.tBodies || []).forEach(tbody => {
            Array.from(tbody.rows || []).forEach(row => {
                Array.from(row.cells || []).forEach(cell => {
                    cell.classList.remove('table-actions-cell');
                });
            });
        });

        if (actionIndex < 0) {
            return;
        }

        // Keep Action as the final column so sticky-right does not leave trailing cells visible.
        if (actionIndex !== headers.length - 1) {
            const actionHeaderCell = headers[actionIndex];
            headerRow.appendChild(actionHeaderCell);

            Array.from(table.tBodies || []).forEach(tbody => {
                Array.from(tbody.rows || []).forEach(row => {
                    if (row.cells[actionIndex]) {
                        row.appendChild(row.cells[actionIndex]);
                    }
                });
            });

            headers = Array.from(headerRow.cells || []);
            actionIndex = headers.length - 1;
        }

        const actionHeader = headers[actionIndex];
        actionHeader.classList.add('table-actions-head');
        const actionHeaderText = (actionHeader.textContent || '').trim();
        if (actionHeaderText === '' || actionHeaderText.toLowerCase() === 'actions') {
            actionHeader.textContent = 'Action';
        }

        Array.from(table.tBodies || []).forEach(tbody => {
            Array.from(tbody.rows || []).forEach(row => {
                if (row.cells[actionIndex]) {
                    row.cells[actionIndex].classList.add('table-actions-cell');
                }
            });
        });
    }

    function ensureCustomTableShell(table) {
        if (!table || !table.classList || table.closest('.modal')) {
            return;
        }

        table.classList.add('app-table');

        const currentWrapper = table.closest('.table-responsive, .table-wrapper, .datatable-container, .app-table-scroll');
        if (currentWrapper) {
            currentWrapper.classList.add('app-table-scroll');
            return;
        }

        const wrapper = document.createElement('div');
        wrapper.className = 'table-responsive app-table-scroll';
        table.parentNode.insertBefore(wrapper, table);
        wrapper.appendChild(table);
    }

    function ensureActionGroup(actionCell) {
        if (!actionCell || actionCell.querySelector(':scope > .app-action-group')) {
            return;
        }

        const actionableNodes = Array.from(actionCell.childNodes).filter(node => {
            if (node.nodeType === Node.TEXT_NODE) {
                return node.textContent.trim() !== '';
            }

            if (node.nodeType !== Node.ELEMENT_NODE) {
                return false;
            }

            return node.matches('a.btn, button.btn, form, .btn, .d-inline, .d-inline-block');
        });

        if (actionableNodes.length <= 1) {
            return;
        }

        const group = document.createElement('div');
        group.className = 'app-action-group';

        actionableNodes.forEach(node => {
            group.appendChild(node);
        });

        actionCell.appendChild(group);
    }

    function stabilizeActionColumnWidth(table) {
        const headerRow = getHeaderRow(table);
        if (!headerRow) {
            return;
        }

        const headers = Array.from(headerRow.cells || []);
        const actionIndex = headers.findIndex(th => th.classList.contains('table-actions-head'));
        const columnCount = headers.length;

        if (columnCount === 0) {
            return;
        }

        const actionCells = actionIndex < 0 ? [] : Array.from(table.tBodies || []).flatMap(tbody =>
            Array.from(tbody.rows || []).map(row => row.cells[actionIndex]).filter(Boolean)
        );
        actionCells.forEach(cell => {
            ensureActionGroup(cell);
            collapseRowActions(cell);
        });
        const actionWidth = measureActionWidth(actionCells);
        table.style.setProperty('--app-table-action-width', `${actionWidth}px`);

        let colgroup = table.querySelector(':scope > colgroup[data-app-table-layout="1"]');
        if (!colgroup) {
            colgroup = document.createElement('colgroup');
            colgroup.dataset.appTableLayout = '1';
            table.insertBefore(colgroup, table.firstChild);
        }

        while (colgroup.children.length < columnCount) {
            colgroup.appendChild(document.createElement('col'));
        }

        while (colgroup.children.length > columnCount) {
            colgroup.removeChild(colgroup.lastElementChild);
        }

        Array.from(colgroup.children).forEach((col, index) => {
            col.className = index === actionIndex ? 'app-table-action-col' : '';
            col.style.width = index === actionIndex ? `${actionWidth}px` : '';
        });

        if (actionIndex < 0) {
            return;
        }

        const stabilizedWidthPx = `${actionWidth}px`;
        const headerCell = headers[actionIndex];

        if (headerCell) {
            headerCell.style.width = stabilizedWidthPx;
            headerCell.style.minWidth = stabilizedWidthPx;
            headerCell.style.maxWidth = stabilizedWidthPx;
        }

        actionCells.forEach(actionCell => {
            actionCell.style.width = stabilizedWidthPx;
            actionCell.style.minWidth = stabilizedWidthPx;
            actionCell.style.maxWidth = stabilizedWidthPx;
        });
    }

    // The button a row action is made of, or null when it is something that
    // can't go in a menu (a form with fields to fill in, a dropdown, text).
    function rowActionButton(node) {
        if (node.nodeType !== Node.ELEMENT_NODE) {
            return null;
        }
        if (node.matches('a.btn, button.btn')) {
            return node.dataset.bsToggle === 'dropdown' ? null : node;
        }
        if (node.matches('form')) {
            const buttons = node.querySelectorAll('button.btn');
            const fields = node.querySelectorAll('input:not([type="hidden"]), select, textarea');
            return buttons.length === 1 && fields.length === 0 ? buttons[0] : null;
        }
        return null;
    }

    // Rows with three or more buttons keep the main one (or those marked
    // data-row-action="visible") and move the rest into a "More" menu.
    // The original elements are moved, so their links, forms and click
    // handlers keep working.
    function collapseRowActions(actionCell) {
        if (actionCell.querySelector('.dropdown-menu')) {
            return;
        }

        const group = actionCell.querySelector(':scope > .app-action-group, :scope > .action-btns, :scope > .inventory-action-group, :scope > .btn-group, :scope > .d-flex, :scope > .d-inline-flex');
        if (!group) {
            return;
        }

        const actions = Array.from(group.children)
            .map(node => ({ node: node, button: rowActionButton(node) }))
            .filter(action => action.button && !action.node.classList.contains('d-none') && !action.button.classList.contains('d-none'));
        if (actions.length < 3) {
            return;
        }

        const nameOf = button => (button.textContent.trim() || button.title || button.dataset.bsOriginalTitle || button.getAttribute('aria-label') || '').trim();
        // An action nobody can name must stay on show as its own icon.
        const named = actions.filter(action => nameOf(action.button) !== '');
        let visible = actions.filter(action => action.button.dataset.rowAction === 'visible');
        if (visible.length === 0) {
            visible = [actions.find(action => /^(view|show|open|details)/i.test(nameOf(action.button))) || actions[0]];
        }
        const extra = named.filter(action => !visible.includes(action));
        if (extra.length < 2) {
            return;
        }

        const wrapper = document.createElement('div');
        wrapper.className = 'dropdown d-inline-flex';
        wrapper.innerHTML = '<button type="button" class="btn btn-sm row-menu-toggle" data-bs-toggle="dropdown" data-bs-boundary="viewport" data-bs-popper-config=\'{"strategy":"fixed"}\' aria-expanded="false" aria-label="More actions" title="More actions"><i data-lucide="more-horizontal"></i></button><ul class="dropdown-menu dropdown-menu-end row-menu"></ul>';
        const menu = wrapper.querySelector('ul');

        extra.forEach(action => {
            const button = action.button;
            const name = nameOf(button);
            const isDanger = /btn-(outline-)?danger/.test(button.className);
            if (button.textContent.trim() === '') {
                const label = document.createElement('span');
                label.textContent = name;
                button.appendChild(label);
            }
            button.removeAttribute('title');
            Array.from(button.classList)
                .filter(name => name === 'btn' || /^btn-(sm|lg|icon|icon-sm|(outline-)?(primary|secondary|success|danger|warning|info|light|dark))$/.test(name) || /^text-(white|dark)$/.test(name))
                .forEach(name => button.classList.remove(name));
            button.classList.add('dropdown-item');
            button.classList.toggle('is-danger', isDanger);

            const item = document.createElement('li');
            item.appendChild(action.node);
            menu.appendChild(item);
        });

        group.appendChild(wrapper);
    }

    // Wide enough for the widest row of buttons
    function measureActionWidth(cells) {
        let widest = 0;
        cells.forEach(cell => {
            const group = cell.querySelector(':scope > .app-action-group, :scope > .action-btns, :scope > .inventory-action-group');
            const nodes = Array.from((group || cell).children);
            widest = Math.max(widest, nodes.reduce((sum, node) => sum + node.offsetWidth + 4, 0));
        });
        return widest > 0 ? Math.max(88, Math.ceil(widest) + 30) : 112;
    }

    // Room for a text column to read in about two lines, in rem. Without a floor
    // the browser squeezes text columns first when a table has many columns.
    function textColumnWidth(longest, isDense) {
        const perLine = Math.max(longest > 18 ? 14 : 0, Math.ceil(longest / 2) + 2);
        return Math.min(perLine, isDense ? 22 : 28) * 0.48 + (isDense ? 1 : 1.7);
    }

    // Commas in amounts, numbers lined up on the right, codes on one line
    function formatNumberColumns(table) {
        const headerRow = getHeaderRow(table);
        const rows = Array.from(table.tBodies || []).flatMap(tbody => Array.from(tbody.rows || []))
            .filter(row => headerRow && row.cells.length === headerRow.cells.length);
        if (rows.length === 0) {
            return;
        }

        // Tables with many columns use tighter spacing
        const isDense = headerRow.cells.length > 10;
        table.classList.toggle('app-table-dense', isDense);

        // Read every cell before changing any, so the page is laid out once
        const longestLines = Array.from(headerRow.cells).map((th, index) => Math.max(...rows.map(row =>
            Math.max(...row.cells[index].innerText.split('\n').map(line => line.trim().length)))));

        Array.from(headerRow.cells).forEach((th, index) => {
            if (th.classList.contains('table-actions-head')) {
                return;
            }

            const cells = rows.map(row => row.cells[index]);
            if (cells.some(cell => cell.querySelector('input, select, textarea, .skeleton'))) {
                return;
            }

            let numbers = 0;
            let others = 0;
            cells.forEach(cell => {
                const text = (cell.textContent || '').trim();
                if (/^-?\u20B1\s?-?[\d,]+(\.\d+)?$/.test(text) || /^-?[\d,]+(\.\d+)?$/.test(text)) {
                    numbers += 1;
                } else if (!/^(|-|\u2014|\u2013|N\/A)$/.test(text)) {
                    others += 1;
                }

                if (cell.childNodes.length === 1 && cell.firstChild.nodeType === Node.TEXT_NODE && /^-?\u20B1-?\d{4,}\.\d{2}$/.test(text)) {
                    cell.textContent = text.replace(/\d{4,}/, digits => digits.replace(/\B(?=(\d{3})+$)/g, ','));
                }
                // Order numbers, vouchers and dates read as one piece
                cell.classList.toggle('cell-nowrap', text.length > 0 && text.length <= 32 && /\d/.test(text) && !/\s\S+\s\S+\s\S+\s/.test(text));
            });

            // The first column names the row (an ID or number), so it stays left
            const isNumberColumn = index > 0 && numbers > 0 && others === 0;
            th.classList.toggle('cell-number', isNumberColumn);
            if (others > 0) {
                th.style.setProperty('min-width', textColumnWidth(longestLines[index], isDense).toFixed(2) + 'rem', 'important');
            } else {
                th.style.removeProperty('min-width');
            }
            cells.forEach(cell => cell.classList.toggle('cell-number', isNumberColumn));
        });
    }

    function markScrollableTable(table) {
        const wrapper = table.closest('.app-table-scroll');
        if (wrapper) {
            wrapper.classList.toggle('is-scrollable', wrapper.scrollWidth > wrapper.clientWidth + 1);
        }
    }

    function attachTableSorting(table) {
        const headerRow = getHeaderRow(table);
        if (!headerRow) {
            return;
        }

        const isServerSortTable = table.dataset.serverSort === '1';
        const isServerPageSortTable = table.dataset.serverPageSort === '1';
        const activeSort = new URLSearchParams(window.location.search).get('sort') || '';
        const activeDirection = (new URLSearchParams(window.location.search).get('direction') || '').toLowerCase() === 'asc' ? 'asc' : 'desc';
        const headers = Array.from(headerRow.cells || []);
        headers.forEach((th, index) => {
            if (th.dataset.sortEnhanced === '1') {
                return;
            }

            const isActionColumn = (th.textContent || '').trim().toLowerCase().includes('action');
            if (isActionColumn) {
                return;
            }

            // Never enhance selection/checkbox columns or headers that opt out.
            if (th.dataset.noSort === '1' || th.querySelector('input[type="checkbox"]')) {
                return;
            }

            if (isServerPageSortTable && !(th.dataset.sortKey || '').trim()) {
                return;
            }

            const originalContent = document.createElement('span');
            originalContent.className = 'table-sort-label';
            while (th.firstChild) {
                originalContent.appendChild(th.firstChild);
            }

            const explicitSortKey = (th.dataset.sortKey || '').trim();
            const sortKey = explicitSortKey || (isServerSortTable ? '' : getSortKey(th, originalContent));
            if (sortKey) {
                th.dataset.sortKey = sortKey;
            }

            const sortBtn = document.createElement('button');
            sortBtn.type = 'button';
            sortBtn.className = 'table-sort-btn';
            sortBtn.setAttribute('aria-label', 'Sort by ' + (originalContent.textContent || 'column').trim());

            const isActiveServerSort = isServerPageSortTable && activeSort === sortKey;
            sortBtn.setAttribute('data-direction', isActiveServerSort ? activeDirection : 'none');
            sortBtn.innerHTML = isActiveServerSort
                ? (activeDirection === 'asc' ? '<i data-lucide="chevron-up"></i>' : '<i data-lucide="chevron-down"></i>')
                : '<i data-lucide="chevrons-up"></i>';

            if (isActiveServerSort) {
                th.classList.add('table-sort-active');
            }

            sortBtn.addEventListener('click', function(event) {
                event.preventDefault();
                event.stopPropagation();

                const currentDirection = sortBtn.getAttribute('data-direction');
                const nextDirection = currentDirection === 'asc' ? 'desc' : 'asc';

                headers.forEach(headerCell => {
                    const btn = headerCell.querySelector('.table-sort-btn');
                    if (!btn) {
                        return;
                    }
                    btn.setAttribute('data-direction', 'none');
                    btn.innerHTML = '<i data-lucide="chevrons-up"></i>';
                });

                sortBtn.setAttribute('data-direction', nextDirection);
                sortBtn.innerHTML = nextDirection === 'asc'
                    ? '<i data-lucide="chevron-up"></i>'
                    : '<i data-lucide="chevron-down"></i>';

                if (isServerSortTable) {
                    table.dispatchEvent(new CustomEvent('welheim:table-sort', {
                        detail: {
                            tableId: table.id || '',
                            sortKey: sortKey,
                            direction: nextDirection,
                            columnIndex: index,
                        }
                    }));
                } else if (isServerPageSortTable) {
                    sortServerRenderedTable(table, sortKey, nextDirection);
                } else {
                    sortTableByColumn(table, index, nextDirection);
                    applyActionColumnClasses(table);
                    stabilizeActionColumnWidth(table);
                }

                if (typeof window.refreshLucideIcons === 'function') {
                    window.refreshLucideIcons();
                }
            });

            originalContent.addEventListener('click', function(event) {
                event.preventDefault();
                event.stopPropagation();
                sortBtn.click();
            });

            th.appendChild(originalContent);
            th.appendChild(sortBtn);
            th.classList.add('table-sortable');
            th.dataset.sortEnhanced = '1';
        });
    }

    function autoFormatCells(table) {
        if (!table || !table.tBodies) {
            return;
        }

        const STATUS_MAP = {
            'active': 'active',
            'inactive': 'inactive',
            'expired': 'expired',
            'pending': 'pending',
            'cancelled': 'cancelled',
            'canceled': 'cancelled',
            'paid': 'paid',
            'unpaid': 'unpaid',
            'approved': 'approved',
            'rejected': 'rejected',
            'claimed': 'claimed',
            'closed': 'closed',
            'submitted': 'submitted',
            'processing': 'processing',
            'void': 'void',
        };

        Array.from(table.tBodies).forEach(function(tbody) {
            Array.from(tbody.rows).forEach(function(row) {
                Array.from(row.cells).forEach(function(cell) {
                    if (cell.classList.contains('table-actions-cell')) {
                        return;
                    }
                    if (cell.dataset.autoFormatted === '1') {
                        return;
                    }
                    if (cell.querySelector('.badge-status, .btn, a[href], form')) {
                        return;
                    }

                    const rawText = (cell.textContent || '').trim();
                    const lowerText = rawText.toLowerCase();

                    if (Object.prototype.hasOwnProperty.call(STATUS_MAP, lowerText)) {
                        const statusClass = STATUS_MAP[lowerText];
                        cell.innerHTML = `<span class="badge badge-status badge-${statusClass}">${rawText}</span>`;
                        cell.dataset.autoFormatted = '1';
                    }
                });
            });
        });
    }

    function enhanceAllTables() {
        document.querySelectorAll('.main-content table.table').forEach(table => {
            if (table.closest('.modal') || table.dataset.noTableEnhance === '1') {
                return;
            }

            ensureCustomTableShell(table);
            applyActionColumnClasses(table);
            attachTableSorting(table);
            stabilizeActionColumnWidth(table);
            autoFormatCells(table);
            formatNumberColumns(table);
        });
        document.querySelectorAll('.main-content table.app-table').forEach(markScrollableTable);

        if (typeof window.refreshLucideIcons === 'function') {
            window.refreshLucideIcons();
        }
    }

    window.WelheimUI.enhanceTables = enhanceAllTables;
    window.addEventListener('resize', () => document.querySelectorAll('.main-content table.app-table').forEach(markScrollableTable));
    enhanceAllTables();

    const ajaxTableSelector = '.main-content .card, .main-content [data-ajax-table-container]';
    let ajaxTableRequest = null;

    function getAjaxTableContainers(root) {
        return Array.from((root || document).querySelectorAll(ajaxTableSelector))
            .filter(container => container.querySelector('table'))
            // Opt-out escape hatch: pages that mark their results card with
            // data-static-pagination keep plain full-page navigation for
            // their <table>'s Laravel pagination links. This positional
            // (index-based) AJAX swap re-matches "the Nth card with a table"
            // between the current DOM and a freshly fetched one — on pages
            // where that count can differ per request (extra stat/filter
            // cards, conditional sections), the wrong card gets swapped in,
            // which is exactly what made report table pagination look broken.
            .filter(container => !container.closest('[data-static-pagination]'))
            .filter((container, index, containers) => containers.indexOf(container) === index);
    }

    function markAjaxTableContainers(root) {
        getAjaxTableContainers(root).forEach((container, index) => {
            container.dataset.ajaxTableContainer = '1';
            container.dataset.ajaxTableIndex = String(index);

            container.querySelectorAll('form[method="GET"], form:not([method])').forEach(form => {
                if (!form.closest('[data-ajax-table-container="1"]')) {
                    return;
                }
                form.querySelectorAll('select[onchange]').forEach(select => {
                    select.removeAttribute('onchange');
                });
            });
        });
    }

    function updateBrowserUrl(url, replaceState) {
        if (!window.history || !window.history.pushState) {
            return;
        }

        const nextUrl = new URL(url, window.location.href);
        const currentUrl = new URL(window.location.href);
        if (nextUrl.pathname !== currentUrl.pathname) {
            return;
        }

        const state = { ajaxTable: true, url: nextUrl.toString() };
        if (replaceState) {
            window.history.replaceState(state, '', nextUrl.toString());
            return;
        }

        window.history.pushState(state, '', nextUrl.toString());
    }

    function setAjaxTableLoading(container, isLoading) {
        if (!container) {
            return;
        }

        container.classList.toggle('ajax-table-loading', isLoading);
        container.setAttribute('aria-busy', isLoading ? 'true' : 'false');
    }

    function loadTableUrl(url, sourceElement, options) {
        const targetContainer = sourceElement
            ? sourceElement.closest('[data-ajax-table-container="1"]')
            : document.querySelector('[data-ajax-table-container="1"]');

        if (!targetContainer) {
            return false;
        }

        const requestUrl = new URL(url, window.location.href);
        if (requestUrl.origin !== window.location.origin) {
            return false;
        }

        const targetIndex = Number(targetContainer.dataset.ajaxTableIndex || 0);

        if (ajaxTableRequest) {
            ajaxTableRequest.abort();
        }

        ajaxTableRequest = new AbortController();
        setAjaxTableLoading(targetContainer, true);

        fetch(requestUrl.toString(), {
            method: 'GET',
            headers: {
                'Accept': 'text/html',
                'X-Requested-With': 'XMLHttpRequest'
            },
            signal: ajaxTableRequest.signal
        })
            .then(response => {
                if (!response.ok) {
                    throw new Error('Unable to load table.');
                }
                return response.text();
            })
            .then(html => {
                const parser = new DOMParser();
                const doc = parser.parseFromString(html, 'text/html');
                markAjaxTableContainers(doc);

                const replacement = getAjaxTableContainers(doc)[targetIndex] || getAjaxTableContainers(doc)[0];
                if (!replacement) {
                    window.location.assign(requestUrl.toString());
                    return;
                }

                // Preserve the focused search input across the swap so typing
                // is never interrupted while results refresh.
                const activeInput = document.activeElement;
                const searchState = activeInput
                    && activeInput.matches('input[name="search"]')
                    && targetContainer.contains(activeInput)
                    ? {
                        value: activeInput.value,
                        start: activeInput.selectionStart,
                        end: activeInput.selectionEnd,
                    }
                    : null;

                const newContainer = document.importNode(replacement, true);
                targetContainer.replaceWith(newContainer);

                if (searchState) {
                    const newSearch = newContainer.querySelector('input[name="search"]');
                    if (newSearch) {
                        newSearch.value = searchState.value;
                        newSearch.focus({ preventScroll: true });
                        try {
                            newSearch.setSelectionRange(searchState.start, searchState.end);
                        } catch (e) { /* input types without selection support */ }
                    }
                }

                markAjaxTableContainers(document);
                enhanceAllTables();
                updateBrowserUrl(requestUrl.toString(), options && options.replaceState);
            })
            .catch(error => {
                if (error.name === 'AbortError') {
                    return;
                }
                window.location.assign(requestUrl.toString());
            })
            .finally(() => {
                const currentContainer = document.querySelector(`[data-ajax-table-index="${targetIndex}"]`);
                setAjaxTableLoading(currentContainer, false);
                ajaxTableRequest = null;
            });

        return true;
    }

    function formUrl(form) {
        const url = new URL(form.getAttribute('action') || window.location.href, window.location.href);
        const formData = new FormData(form);
        const params = new URLSearchParams();

        formData.forEach((value, key) => {
            if (value !== null && String(value) !== '') {
                params.append(key, String(value));
            }
        });

        url.search = params.toString();
        return url;
    }

    function attachAjaxTableEvents() {
        markAjaxTableContainers(document);

        document.addEventListener('click', function(event) {
            const link = event.target.closest('[data-ajax-table-container="1"] .pagination a[href], [data-ajax-table-container="1"] .datatable-pagination a[href], [data-ajax-table-container="1"] a[data-ajax-table-link]');
            if (!link) {
                return;
            }

            const href = link.getAttribute('href');
            if (!href || href === '#') {
                return;
            }

            event.preventDefault();
            loadTableUrl(href, link);
        });

        document.addEventListener('submit', function(event) {
            const form = event.target.closest('[data-ajax-table-container="1"] form');
            if (!form || String(form.method || 'GET').toUpperCase() !== 'GET') {
                return;
            }

            event.preventDefault();
            loadTableUrl(formUrl(form).toString(), form);
        });

        document.addEventListener('change', function(event) {
            const control = event.target.closest('[data-ajax-table-container="1"] form select');
            if (!control || !control.form || String(control.form.method || 'GET').toUpperCase() !== 'GET') {
                return;
            }

            loadTableUrl(formUrl(control.form).toString(), control.form);
        });

        // Search runs on Enter / the search button (form submit), not on
        // every keystroke — the submit listener above handles it.

        window.addEventListener('popstate', function() {
            loadTableUrl(window.location.href, document.querySelector('[data-ajax-table-container="1"]'), { replaceState: true });
        });
    }

    window.WelheimUI.loadTableUrl = loadTableUrl;
    attachAjaxTableEvents();

    function mutationNeedsTableEnhance(mutations) {
        if (window.__isRefreshingLucideIcons) {
            return false;
        }

        return Array.from(mutations).some(function(mutation) {
            return Array.from(mutation.addedNodes || []).concat(Array.from(mutation.removedNodes || [])).some(function(node) {
                if (!node || node.nodeType !== Node.ELEMENT_NODE) {
                    return false;
                }

                if (node.matches('svg.lucide, svg.lucide *') || node.closest('svg.lucide')) {
                    return false;
                }

                return node.matches('table, thead, tbody, tfoot, tr, td, th, .table-responsive, .table-wrapper, .datatable-container, .app-table-scroll, [data-ajax-table-container], .card')
                    || Boolean(node.querySelector('table, thead, tbody, tfoot, tr, td, th'));
            });
        });
    }

    let enhanceTimer = null;
    const tableObserver = new MutationObserver(function(mutations) {
        if (!mutationNeedsTableEnhance(mutations)) {
            return;
        }

        if (enhanceTimer) {
            window.clearTimeout(enhanceTimer);
        }
        enhanceTimer = window.setTimeout(function() {
            enhanceAllTables();
        }, 120);
    });

    tableObserver.observe(document.body, {
        childList: true,
        subtree: true
    });
});
