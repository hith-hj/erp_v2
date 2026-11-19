// Open collapsed report content for native printing, then restore the screen state.
export function installPrinting(root = document, host = window) {
    let closedDetails = null;
    let hiddenCells = [];

    host.addEventListener('beforeprint', () => {
        // A browser can emit beforeprint repeatedly while updating its preview.
        if (closedDetails !== null) return;
        closedDetails = [...root.querySelectorAll('.tenant-workspace details:not([open])')];
        for (const detail of closedDetails) detail.open = true;
        for (const heading of root.querySelectorAll('.tenant-workspace th[data-print-actions]')) {
            const table = heading.closest('table');
            if (!table) continue;
            for (const row of table.rows) {
                const cell = row.cells[heading.cellIndex];
                // Preserve colspan summary and empty-state rows.
                if (!cell || cell.colSpan !== 1 || cell.hasAttribute('data-print-hidden')) continue;
                cell.setAttribute('data-print-hidden', '');
                hiddenCells.push(cell);
            }
        }
    });
    host.addEventListener('afterprint', () => {
        if (closedDetails === null) return;
        for (const detail of closedDetails) detail.open = false;
        for (const cell of hiddenCells) cell.removeAttribute('data-print-hidden');
        closedDetails = null;
        hiddenCells = [];
    });
}
