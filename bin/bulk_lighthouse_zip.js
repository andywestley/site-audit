#!/usr/bin/env node
/**
 * @file bulk_lighthouse_zip.js
 * @description Fast single-process batch generator for Lighthouse bulk ZIP archives.
 * Decompresses raw snapshots in memory and streams a single consolidated ZIP archive
 * with zero permanent static HTML files and a prominent snapshot caveat README.
 * 
 * @package Site Audit
 */

const fs = require('fs');
const path = require('path');
const zlib = require('zlib');
const JSZip = require('jszip');
const { generateReport } = require('lighthouse');

function parseArgs() {
    const args = process.argv.slice(2);
    const parsed = {};
    for (const arg of args) {
        if (arg.startsWith('--manifest=')) {
            parsed.manifest = arg.split('=')[1].trim();
        }
    }
    return parsed;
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

    const bodyIdx = html.indexOf('<body');
    if (bodyIdx !== -1) {
        const tagClose = html.indexOf('>', bodyIdx);
        if (tagClose !== -1) {
            return html.slice(0, tagClose + 1) + banner + html.slice(tagClose + 1);
        }
    }
    return banner + html;
}

function cleanSlug(url) {
    try {
        const u = new URL(url);
        let p = u.pathname.replace(/[^a-zA-Z0-9_\-]+/g, '_').replace(/^_+|_+$/g, '');
        return p || 'homepage';
    } catch (_) {
        return 'page';
    }
}

async function main() {
    try {
        const args = parseArgs();
        if (!args.manifest) {
            console.error(JSON.stringify({ error: 'Missing --manifest argument' }));
            process.exit(1);
        }

        const manifestPath = path.resolve(args.manifest);
        if (!fs.existsSync(manifestPath)) {
            console.error(JSON.stringify({ error: `Manifest file not found: ${manifestPath}` }));
            process.exit(1);
        }

        const manifest = JSON.parse(fs.readFileSync(manifestPath, 'utf8'));
        const { site_id, site_name, site_url, format = 'html', output_zip, pages = [] } = manifest;

        if (!output_zip) {
            console.error(JSON.stringify({ error: 'Missing output_zip in manifest' }));
            process.exit(1);
        }

        const zip = new JSZip();

        // 1. Add Prominent Notice README
        const currentDate = new Date().toUTCString();
        const readmeContent = `======================================================================
SITE AUDIT - GOOGLE LIGHTHOUSE SNAPSHOT ARCHIVE
======================================================================

Site:       ${site_name || 'Site #' + site_id}
Base URL:   ${site_url || 'N/A'}
Exported:   ${currentDate}
Total:      ${pages.length} pages included

IMPORTANT NOTICE REGARDING LIGHTHOUSE SNAPSHOTS:
These reports represent raw, unedited point-in-time audit snapshots 
generated directly by Google Lighthouse during the crawler run.

Remediations, manual status overrides (e.g. marked as remediated or
ignored), custom notes, and developer backlog assignments performed
within Site Audit are NOT reflected in these files.

To obtain verified compliance and current post-remediation status,
refer to the statutory Accessibility Statement or Developer Backlog
reports generated from the Site Audit Export Hub.
======================================================================
`;
        zip.file('README_SNAPSHOT_NOTICE.txt', readmeContent);

        let addedCount = 0;

        for (const page of pages) {
            const snapPath = page.snapshot_path;
            if (!snapPath || !fs.existsSync(snapPath)) {
                continue;
            }

            try {
                const rawBuffer = fs.readFileSync(snapPath);
                let jsonStr;
                if (rawBuffer.length >= 2 && rawBuffer[0] === 0x1f && rawBuffer[1] === 0x8b) {
                    jsonStr = zlib.gunzipSync(rawBuffer).toString('utf8');
                } else {
                    jsonStr = rawBuffer.toString('utf8');
                }

                const lhr = JSON.parse(jsonStr);
                const slug = cleanSlug(page.url);
                const ext = format === 'json' ? 'json' : 'html';
                const fileName = `lighthouse_${slug}_${page.id}.${ext}`;

                if (format === 'json') {
                    zip.file(fileName, JSON.stringify(lhr, null, 2));
                } else {
                    const rawHtml = generateReport(lhr, 'html');
                    const safeHtml = injectDisclaimerBanner(rawHtml, lhr.fetchTime);
                    zip.file(fileName, safeHtml);
                }
                addedCount++;
            } catch (pageErr) {
                // Log and continue with next page
                console.error(`Warning: failed to process page [${page.id}]: ${pageErr.message}`);
            }
        }

        if (addedCount === 0) {
            console.error(JSON.stringify({ error: 'No valid page snapshots could be processed into the zip.' }));
            process.exit(1);
        }

        const outDir = path.dirname(path.resolve(output_zip));
        if (!fs.existsSync(outDir)) fs.mkdirSync(outDir, { recursive: true });

        const zipBuffer = await zip.generateAsync({
            type: 'nodebuffer',
            compression: 'DEFLATE',
            compressionOptions: { level: 6 }
        });

        fs.writeFileSync(output_zip, zipBuffer);

        console.log(JSON.stringify({
            success: true,
            pagesProcessed: addedCount,
            zipBytes: zipBuffer.length,
            output: output_zip
        }));
    } catch (err) {
        console.error(JSON.stringify({ error: err.message }));
        process.exit(1);
    }
}

main();
