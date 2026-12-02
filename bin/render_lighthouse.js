#!/usr/bin/env node
/**
 * @file render_lighthouse.js
 * @description Fast on-demand renderer for compressed Lighthouse LHR snapshots.
 * Generates standalone HTML (with caveat banner), raw JSON, or CSV without storing static HTML files.
 * @package Site Audit
 */

const fs = require('fs');
const path = require('path');
const zlib = require('zlib');
const { generateReport } = require('lighthouse');

function parseArgs() {
    const args = process.argv.slice(2);
    const parsed = {
        format: 'html',
        pageId: null,
        input: null,
        output: null
    };

    for (const arg of args) {
        if (arg.startsWith('--pageId=')) {
            parsed.pageId = arg.split('=')[1].trim();
        } else if (arg.startsWith('--format=')) {
            parsed.format = arg.split('=')[1].trim().toLowerCase();
        } else if (arg.startsWith('--input=')) {
            parsed.input = arg.split('=')[1].trim();
        } else if (arg.startsWith('--output=')) {
            parsed.output = arg.split('=')[1].trim();
        }
    }
    return parsed;
}

function resolveInputPath(parsed) {
    if (parsed.input) {
        return path.resolve(parsed.input);
    }
    if (parsed.pageId) {
        return path.resolve(__dirname, '../data/lighthouse', `${parsed.pageId}.json.gz`);
    }
    throw new Error('Either --pageId or --input must be provided.');
}

function injectDisclaimerBanner(html, scanTime) {
    let formattedDate = 'unknown date';
    try {
        if (scanTime) {
            const d = new Date(scanTime);
            formattedDate = d.toUTCString();
        }
    } catch (_) {}

    const banner = `
<div style="background-color: #fff3cd; color: #664d03; border-bottom: 2px solid #ffe69c; padding: 12px 24px; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; font-size: 13.5px; line-height: 1.5; display: flex; align-items: center; gap: 12px; z-index: 99999; position: relative;">
    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" viewBox="0 0 16 16" style="flex-shrink: 0;"><path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"/><path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"/></svg>
    <div>
        <strong>Site Audit Snapshot Notice:</strong> This is an unmodified point-in-time report generated directly by Google Lighthouse on <strong>${formattedDate}</strong>. Manual remediations, tickets, or status updates performed within Site Audit are not reflected in this raw engine export.
    </div>
</div>
`;

    // Inject immediately after <body> or at top of file if <body> is missing
    const bodyIdx = html.indexOf('<body');
    if (bodyIdx !== -1) {
        const tagClose = html.indexOf('>', bodyIdx);
        if (tagClose !== -1) {
            return html.slice(0, tagClose + 1) + banner + html.slice(tagClose + 1);
        }
    }
    return banner + html;
}

async function main() {
    try {
        const parsed = parseArgs();
        const inputPath = resolveInputPath(parsed);

        if (!fs.existsSync(inputPath)) {
            console.error(`Snapshot file not found: ${inputPath}`);
            process.exit(1);
        }

        const rawBuffer = fs.readFileSync(inputPath);
        let jsonStr;

        // Check if gzipped (magic bytes 0x1f, 0x8b)
        if (rawBuffer.length >= 2 && rawBuffer[0] === 0x1f && rawBuffer[1] === 0x8b) {
            jsonStr = zlib.gunzipSync(rawBuffer).toString('utf8');
        } else {
            jsonStr = rawBuffer.toString('utf8');
        }

        const lhr = JSON.parse(jsonStr);
        let outputContent;

        if (parsed.format === 'json') {
            outputContent = JSON.stringify(lhr, null, 2);
        } else if (parsed.format === 'csv') {
            outputContent = generateReport(lhr, 'csv');
        } else {
            // Default HTML
            const rawHtml = generateReport(lhr, 'html');
            outputContent = injectDisclaimerBanner(rawHtml, lhr.fetchTime);
        }

        if (parsed.output) {
            const outPath = path.resolve(parsed.output);
            const outDir = path.dirname(outPath);
            if (!fs.existsSync(outDir)) fs.mkdirSync(outDir, { recursive: true });
            fs.writeFileSync(outPath, outputContent, 'utf8');
        } else {
            process.stdout.write(outputContent);
        }
    } catch (err) {
        console.error(`Render error: ${err.message}`);
        process.exit(1);
    }
}

main();
