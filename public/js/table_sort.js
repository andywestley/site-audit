/**
 * Table Sorting Logic
 * Adds clickable headers to sort tables by column.
 * Respects data-type="numeric|text" for default sort order.
 */

document.addEventListener('DOMContentLoaded', function () {
    const tables = document.querySelectorAll('table.table'); // Target our Bootstrap tables

    tables.forEach(table => {
        const headers = table.querySelectorAll('thead th');

        headers.forEach((header, index) => {
            // Determine type
            let type = 'text';
            const textContent = header.textContent.trim().toLowerCase();

            // Heuristic or Explicit Type
            if (header.dataset.type) {
                type = header.dataset.type;
            } else if (['count', 'issues', 'instances', 'pages affected', 'total instances'].some(key => textContent.includes(key))) {
                type = 'numeric';
            }

            header.dataset.type = type;
            header.style.cursor = 'pointer';
            header.style.userSelect = 'none';
            header.title = `Click to sort by ${header.textContent.trim()}`;

            // Add Sort Icon Placeholder
            // We can add a small span or just toggle class

            header.addEventListener('click', () => {
                const tbody = table.querySelector('tbody');
                const rows = Array.from(tbody.querySelectorAll('tr'));

                // Determine Sort Direction
                let dir = 'asc';
                const currentDir = header.getAttribute('aria-sort');

                if (currentDir) {
                    // Toggle
                    dir = currentDir === 'ascending' ? 'desc' : 'asc';
                } else {
                    // Initial Sort Defaults
                    if (type === 'numeric') dir = 'desc';
                    else dir = 'asc';
                }

                // Reset other headers
                headers.forEach(h => {
                    h.removeAttribute('aria-sort');
                    // distinct style reset if needed
                });

                // Set current header state
                header.setAttribute('aria-sort', dir === 'asc' ? 'ascending' : 'descending');

                // Sort Rows
                rows.sort((a, b) => {
                    const aCell = a.children[index];
                    const bCell = b.children[index];

                    let aVal = aCell.textContent.trim();
                    let bVal = bCell.textContent.trim();

                    if (type === 'numeric') {
                        // Extract numbers (handle "5 Issues", "Line 10")
                        aVal = parseFloat(aVal.replace(/[^0-9.-]/g, '')) || 0;
                        bVal = parseFloat(bVal.replace(/[^0-9.-]/g, '')) || 0;

                        return dir === 'asc' ? aVal - bVal : bVal - aVal;
                    } else {
                        // Text Sort
                        return dir === 'asc'
                            ? aVal.localeCompare(bVal)
                            : bVal.localeCompare(aVal);
                    }
                });

                // Append sorted rows
                rows.forEach(row => tbody.appendChild(row));
            });
        });
    });
});
