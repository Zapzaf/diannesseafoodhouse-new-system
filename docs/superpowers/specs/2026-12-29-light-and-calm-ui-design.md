# Light and calm UI

Status: approved in chat on 2026-12-29 (style A).

## Why
Every link, icon and button was orange, so the important action did not stand
out. Tables were cramped on laptops and rows carried up to five bright buttons.

## Goals
- Orange only for the main button and the current page (darker, so white text is readable).
- Tables: order numbers on one line, amounts with commas and right-aligned, styled status labels.
- Row buttons: View (or stock in/out on Inventory) stays visible, the rest go in a "⋯" menu.
- Smaller page headers, tidier forms, same look on phones and in dark mode.

## Not changing
Menus, page addresses, permissions, workflows, loading skeletons, printed
receipts/PDFs. A custom sidebar color set in Settings still wins.

## Approaches considered
1. **Shared layer (chosen):** new `public/css/theme.css` loaded after `style.css`,
   plus the existing table script in `scripts.js`. One change reaches every page.
2. Rewriting `style.css`: cleaner result, but 5,000+ lines with 700+ `!important` rules makes breakage likely.
3. Editing each page: about 120 views, and they would drift apart again.

Style B (navy sidebar) was offered and not picked.

## Plan
1. Colors in `style.css`; drop `!important` from the global link color (why the sidebar was orange).
2. `theme.css`: sidebar, header, cards, forms, buttons, tables, status labels, dashboard, dark mode.
3. `scripts.js`: natural column widths, amount/number alignment, "⋯" row menu.
4. Layout and page markup: neutral branch and Back buttons, readable text on custom sidebar colors.
5. Check every sidebar page, phone width and dark mode; run the tests.
