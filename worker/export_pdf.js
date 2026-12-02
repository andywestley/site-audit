/**
 * @file export_pdf.js
 * @description CLI utility for generating PDF reports using Puppeteer.
 * @author Site Audit
 */

const puppeteer = require('puppeteer');
const fs = require('fs');
const path = require('path');

// Arguments: 0=node, 1=script, 2=url, 3=outputPath
const url = process.argv[2];
const outputPath = process.argv[3];

if (!url || !outputPath) {
    console.error("Usage: node export_pdf.js <url> <outputPath>");
    process.exit(1);
}

(async () => {
    try {
        console.log(`Starting PDF export for: ${url}`);
        const browser = await puppeteer.launch({
            headless: "new",
            args: ['--no-sandbox', '--disable-setuid-sandbox']
        });

        const page = await browser.newPage();

        // Go to URL - Handle local file paths robustly
        let finalUrl = url;
        if (!url.startsWith('http') && !url.startsWith('file://')) {
            // If it's an absolute path, prepend file://
            if (path.isAbsolute(url)) {
                finalUrl = 'file://' + url;
            } else {
                // If it's relative, make it absolute first
                finalUrl = 'file://' + path.resolve(url);
            }
        }

        console.log(`Navigating to: ${finalUrl}`);
        await page.goto(finalUrl, { waitUntil: 'networkidle0' });

        // Ensure styling is forced for print if needed, though pure CSS media queries usually handle it.
        await page.emulateMediaType('print');

        // Generate PDF
        await page.pdf({
            path: outputPath,
            format: 'A4',
            printBackground: true, // Print background graphics
            margin: {
                top: '20mm',
                bottom: '20mm',
                left: '20mm',
                right: '20mm'
            },
            displayHeaderFooter: true,
            headerTemplate: '<div style="font-size:10px; text-align:center; width:100%;">Accessibility Statement</div>',
            footerTemplate: '<div style="font-size:10px; text-align:center; width:100%;"><span class="pageNumber"></span> / <span class="totalPages"></span></div>'
        });

        console.log(`PDF successfully saved to: ${outputPath}`);
        await browser.close();
        process.exit(0);

    } catch (error) {
        console.error("Error generating PDF:", error);
        process.exit(1);
    }
})();
