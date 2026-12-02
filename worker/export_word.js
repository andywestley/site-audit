/**
 * @file export_word.js
 * @description CLI utility for converting HTML reports into DOCX format.
 * @author Site Audit
 */
const htmlToDocx = require('html-to-docx');
const fs = require('fs');

// Arguments: 0=node, 1=script, 2=inputFile, 3=outputFile
const inputFile = process.argv[2];
const outputFile = process.argv[3];

if (!inputFile || !outputFile) {
    console.error("Usage: node export_word.js <inputFile> <outputFile>");
    process.exit(1);
}

(async () => {
    try {
        const rawHtml = fs.readFileSync(inputFile, 'utf-8');
        // Clean CSS widths and problematic percentage rules that cause InvalidCharacterError in html-to-docx
        const htmlContent = rawHtml.replace(/style="[^"]*width:[^"]*"/gi, '');

        const fileBuffer = await htmlToDocx(htmlContent, null, {
            table: { row: { cantSplit: true } },
            footer: true,
            pageNumber: true,
            font: 'Calibri'
        });

        fs.writeFileSync(outputFile, fileBuffer);
        console.log(`DOCX saved to ${outputFile}`);
        process.exit(0);

    } catch (err) {
        console.error("Error generating DOCX:", err);
        process.exit(1);
    }
})();
