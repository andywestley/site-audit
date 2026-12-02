/**
 * time_utils.js - Local Time & Date formatting utilities
 * Automatically handles UTC timestamps from database and converts to user's local timezone and regional formatting.
 */
(function(window) {
    'use strict';

    function parseUtcDate(input) {
        if (!input) return null;
        if (input instanceof Date) return isNaN(input.getTime()) ? null : input;
        
        let str = String(input).trim();
        if (!str) return null;

        // If numeric timestamp (seconds or ms)
        if (/^\d+$/.test(str)) {
            const num = parseInt(str, 10);
            return new Date(str.length <= 10 ? num * 1000 : num);
        }

        // If string does not have timezone offset or Z, append Z because database timestamps are UTC
        if (!str.endsWith('Z') && !/[+-]\d{2}(:\d{2})?$/.test(str)) {
            str = str.replace(' ', 'T') + 'Z';
        }
        const d = new Date(str);
        return isNaN(d.getTime()) ? null : d;
    }

    function formatLocalDateTime(ts, options = {}) {
        const d = parseUtcDate(ts);
        if (!d) return ts || '-';
        
        const defaultOptions = {
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
            hour12: false
        };
        const opts = Object.assign({}, defaultOptions, options);
        try {
            return new Intl.DateTimeFormat(undefined, opts).format(d);
        } catch (e) {
            return d.toLocaleString([], opts);
        }
    }

    function formatLocalDate(ts, options = {}) {
        const d = parseUtcDate(ts);
        if (!d) return ts || '-';
        const defaultOptions = {
            year: 'numeric',
            month: 'short',
            day: 'numeric'
        };
        const opts = Object.assign({}, defaultOptions, options);
        try {
            return new Intl.DateTimeFormat(undefined, opts).format(d);
        } catch (e) {
            return d.toLocaleDateString([], opts);
        }
    }

    function formatLocalTime(ts, options = {}) {
        const d = parseUtcDate(ts);
        if (!d) return ts || '-';
        const defaultOptions = {
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
            hour12: false
        };
        const opts = Object.assign({}, defaultOptions, options);
        try {
            return new Intl.DateTimeFormat(undefined, opts).format(d);
        } catch (e) {
            return d.toLocaleTimeString([], opts);
        }
    }

    function formatFriendlyDateTime(ts) {
        const d = parseUtcDate(ts);
        if (!d) return ts || '-';
        const isCurrentYear = d.getFullYear() === new Date().getFullYear();
        const options = {
            month: 'short',
            day: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
            hour12: false
        };
        if (!isCurrentYear) {
            options.year = 'numeric';
        }
        try {
            return new Intl.DateTimeFormat(undefined, options).format(d);
        } catch (e) {
            return d.toLocaleString();
        }
    }

    function convertAllUtcElements(root = document) {
        if (!root || !root.querySelectorAll) return;
        const els = root.querySelectorAll('.utc-time, [data-utc]');
        els.forEach(el => {
            const raw = el.getAttribute('data-utc') || el.innerText.trim();
            if (raw && !el.dataset.converted) {
                const mode = el.getAttribute('data-format') || 'datetime';
                let formatted = raw;
                if (mode === 'date') formatted = formatLocalDate(raw);
                else if (mode === 'time') formatted = formatLocalTime(raw);
                else if (mode === 'friendly') formatted = formatFriendlyDateTime(raw);
                else formatted = formatLocalDateTime(raw);
                
                el.innerText = formatted;
                el.dataset.converted = "true";
                if (!el.title && raw !== formatted) {
                    el.title = `UTC: ${raw}`;
                }
            }
        });
    }

    window.parseUtcDate = parseUtcDate;
    window.formatLocalDateTime = formatLocalDateTime;
    window.formatLocalDate = formatLocalDate;
    window.formatLocalTime = formatLocalTime;
    window.formatFriendlyDateTime = formatFriendlyDateTime;
    window.convertAllUtcElements = convertAllUtcElements;

    if (typeof document !== 'undefined') {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', () => convertAllUtcElements());
        } else {
            convertAllUtcElements();
        }
    }
})(typeof window !== 'undefined' ? window : this);
