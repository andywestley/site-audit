/**
 * URL and Text Filtering Utility with Plain Text and Regular Expression support.
 * 
 * Supports:
 * - Plain text substring matching (case-insensitive)
 * - Regex with delimiters: /pattern/flags (e.g. /^\/blog\/\d+/i)
 * - Raw Regex pattern matching with fallback on incomplete expressions
 * 
 * @package Site Audit\UI\JS
 */

function matchUrlFilter(urlText, query) {
    if (!query) return true;
    query = query.trim();
    if (!query) return true;
    if (typeof urlText !== 'string') urlText = String(urlText || '');

    // 1. Check for explicit /pattern/flags format
    const slashMatch = query.match(/^\/(.*)\/([gimsuy]*)$/);
    if (slashMatch) {
        try {
            const regex = new RegExp(slashMatch[1], slashMatch[2] || 'i');
            return regex.test(urlText);
        } catch (e) {
            // Incomplete or invalid regex while typing, fall back to plain text
        }
    }

    // 2. Check if raw query contains regex metacharacters
    if (/[\\^$*+?.()|[\]{}]/.test(query)) {
        try {
            const regex = new RegExp(query, 'i');
            return regex.test(urlText);
        } catch (e) {
            // Fall back to plain text while pattern is incomplete
        }
    }

    // 3. Plain text case-insensitive substring
    return urlText.toLowerCase().includes(query.toLowerCase());
}

/**
 * Initializes interactive live URL filtering on an HTML table.
 * 
 * @param {Object} config
 * @param {HTMLInputElement|string} config.input Filter input element or CSS selector
 * @param {HTMLTableSectionElement|string} config.tbody Table tbody element or CSS selector
 * @param {number} [config.colIndex=0] 0-based index of column containing URL
 * @param {HTMLElement|string} [config.counter] Optional element to update page count
 * @param {HTMLElement|string} [config.clearBtn] Optional button to clear filter
 * @param {Function} [config.onFilter] Optional callback after filtering runs
 */
function initTableUrlFilter(config) {
    const input = typeof config.input === 'string' ? document.querySelector(config.input) : config.input;
    const tbody = typeof config.tbody === 'string' ? document.querySelector(config.tbody) : config.tbody;
    if (!input || !tbody) return;

    const colIndex = config.colIndex ?? 0;
    const counter = typeof config.counter === 'string' ? document.querySelector(config.counter) : config.counter;
    const clearBtn = typeof config.clearBtn === 'string' ? document.querySelector(config.clearBtn) : config.clearBtn;

    function escapeHtmlHelper(str) {
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function applyFilter() {
        const query = input.value.trim();
        const rows = Array.from(tbody.querySelectorAll('tr')).filter(r => !r.classList.contains('js-no-filter-match-row'));
        let visibleCount = 0;

        const existingNoMatch = tbody.querySelector('.js-no-filter-match-row');
        if (existingNoMatch) existingNoMatch.remove();

        rows.forEach(row => {
            const cell = row.cells[colIndex];
            const text = cell ? cell.textContent.trim() : '';
            const matches = matchUrlFilter(text, query);

            if (matches) {
                row.style.display = '';
                visibleCount++;
            } else {
                row.style.display = 'none';
            }
        });

        if (visibleCount === 0 && rows.length > 0) {
            const colCount = tbody.closest('table')?.querySelectorAll('thead th')?.length || 6;
            const noMatchRow = document.createElement('tr');
            noMatchRow.className = 'js-no-filter-match-row text-center text-muted';
            noMatchRow.innerHTML = `<td colspan="${colCount}" class="py-4 bg-light"><i class="bi bi-funnel me-2"></i>No pages match the filter "<strong>${escapeHtmlHelper(query)}</strong>"</td>`;
            tbody.appendChild(noMatchRow);
        }

        if (counter) {
            if (query) {
                counter.innerHTML = `Showing <strong>${visibleCount}</strong> of ${rows.length} pages`;
            } else {
                counter.innerHTML = `Showing ${rows.length} pages`;
            }
        }

        if (clearBtn) {
            clearBtn.classList.toggle('d-none', !query);
        }

        if (typeof config.onFilter === 'function') {
            config.onFilter({ query, visibleCount, totalCount: rows.length });
        }
    }

    input.addEventListener('input', applyFilter);

    if (clearBtn) {
        clearBtn.addEventListener('click', () => {
            input.value = '';
            input.focus();
            applyFilter();
        });
    }

    // Run initial filter if input had pre-filled value
    if (input.value) {
        applyFilter();
    }
}

/**
 * Initializes interactive live issue/heuristic filtering on an HTML table.
 * 
 * @param {Object} config
 * @param {HTMLInputElement|string} config.input Filter input element or CSS selector
 * @param {HTMLTableSectionElement|string} config.tbody Table tbody element or CSS selector
 * @param {number} [config.colIndex=0] 0-based index of column containing issue title
 * @param {HTMLElement|string} [config.counter] Optional element to update issue count
 * @param {HTMLElement|string} [config.clearBtn] Optional button to clear filter
 * @param {Function} [config.onFilter] Optional callback after filtering runs
 */
function initTableIssueFilter(config) {
    const input = typeof config.input === 'string' ? document.querySelector(config.input) : config.input;
    const tbody = typeof config.tbody === 'string' ? document.querySelector(config.tbody) : config.tbody;
    if (!input || !tbody) return;

    const colIndex = config.colIndex ?? 0;
    const counter = typeof config.counter === 'string' ? document.querySelector(config.counter) : config.counter;
    const clearBtn = typeof config.clearBtn === 'string' ? document.querySelector(config.clearBtn) : config.clearBtn;

    function escapeHtmlHelper(str) {
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function applyFilter() {
        const query = input.value.trim();
        const rows = Array.from(tbody.querySelectorAll('tr')).filter(r => !r.classList.contains('js-no-filter-match-row'));
        let visibleCount = 0;

        const existingNoMatch = tbody.querySelector('.js-no-filter-match-row');
        if (existingNoMatch) existingNoMatch.remove();

        rows.forEach(row => {
            const cell = row.cells[colIndex];
            const text = cell ? cell.textContent.trim() : '';
            const matches = matchUrlFilter(text, query);

            if (matches) {
                row.style.display = '';
                visibleCount++;
            } else {
                row.style.display = 'none';
            }
        });

        if (visibleCount === 0 && rows.length > 0) {
            const colCount = tbody.closest('table')?.querySelectorAll('thead th')?.length || 6;
            const noMatchRow = document.createElement('tr');
            noMatchRow.className = 'js-no-filter-match-row text-center text-muted';
            noMatchRow.innerHTML = `<td colspan="${colCount}" class="py-4 bg-light"><i class="bi bi-funnel me-2"></i>No issues match the filter "<strong>${escapeHtmlHelper(query)}</strong>"</td>`;
            tbody.appendChild(noMatchRow);
        }

        if (counter) {
            if (query) {
                counter.innerHTML = `Showing <strong>${visibleCount}</strong> of ${rows.length} issues`;
            } else {
                counter.innerHTML = `${rows.length} issues`;
            }
        }

        if (clearBtn) {
            clearBtn.classList.toggle('d-none', !query);
        }

        if (typeof config.onFilter === 'function') {
            config.onFilter({ query, visibleCount, totalCount: rows.length });
        }
    }

    input.addEventListener('input', applyFilter);

    if (clearBtn) {
        clearBtn.addEventListener('click', () => {
            input.value = '';
            input.focus();
            applyFilter();
        });
    }

    if (input.value) {
        applyFilter();
    }
}
