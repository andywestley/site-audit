/**
 * @file export_worker.js
 * @description Dedicated worker for processing asynchronous export jobs.
 * @author FourCore
 */

const db = require('./database');
const Logger = require('../Logger');
const logger = new Logger();
const os = require('os');
const fs = require('fs');
const path = require('path');
const { exec } = require('child_process');
const { promisify } = require('util');
const execAsync = promisify(exec);

const IDLE_TIMEOUT_CYCLES = 0; // Keep online
const MEMORY_LIMIT_MB = 800;

async function run() {
    logger.info("Export Worker starting...");
    await db.connect();

    const hostname = os.hostname();
    const pid = process.pid;

    // Assignment: 1 slot for exports (can be increased via settings if needed)
    const maxWorkers = parseInt(await db.getSetting('max_exporter_workers', 1));
    const claimRes = await db.claimWorkerSlot(hostname, maxWorkers, 'exporter');

    // Reset stuck export jobs (recovery)
    await db.resetStuckJobs('exporter');

    if (!claimRes) {
        logger.info(`Exporter slot already occupied or limit reached. Exiting.`);
        process.exit(0);
    }

    const workerId = claimRes.id;
    logger.setFilename(`worker-exporter-${workerId}.log`);
    logger.info(`Export Worker Started. ID: ${workerId}`);

    // Heartbeat loop
    const hbInterval = setInterval(async () => {
        try {
            await db.updateHeartbeat();

            // Ghost Detection
            const workers = await db.getWorkers('exporter');
            const me = workers.find(w => w.id === db.workerId);
            if (!me || me.pid !== process.pid) {
                logger.warn(`GHOST DETECTED: Exiting exporter worker.`);
                process.exit(0);
            }
        } catch (e) {
            logger.error(`Heartbeat failed: ${e.message}`);
        }
    }, 10000);

    let idleCycles = 0;
    while (true) {
        try {
            const used = process.memoryUsage().rss / 1024 / 1024;
            if (used > MEMORY_LIMIT_MB) {
                logger.warn(`Memory limit reached. Restarting exporter.`);
                break;
            }

            const processed = await processNextExportJob();
            if (processed) {
                idleCycles = 0;
            } else {
                idleCycles++;
                if (idleCycles % 6 === 0) { // Every 30s
                    await db.updateHeartbeat();
                }
                await new Promise(r => setTimeout(r, 5000));
            }
        } catch (err) {
            logger.error(`Loop Error: ${err.message}`);
            await new Promise(r => setTimeout(r, 5000));
        }
    }

    clearInterval(hbInterval);
    process.exit(0);
}

async function processNextExportJob() {
    try {
        const job = await db.getQueuedExportJob();
        if (!job) return false;

        logger.info(`Processing Export [${job.id}] Site: ${job.site_id} Type: ${job.job_type} Format: ${job.format}`);
        const startTime = Date.now();

        try {
            // 1. Render HTML
            await db.updateExportProgress(job.id, "Rendering report HTML...");
            const renderScript = path.resolve(__dirname, '../bin/render_report.php');
            const cmdRender = `php ${renderScript} --job_id=${job.id}`;
            const { stdout } = await execAsync(cmdRender);
            const htmlContent = stdout;

            if (!htmlContent || htmlContent.trim() === "") {
                throw new Error("Rendered HTML was empty.");
            }

            // 2. Output Path
            const exportDir = path.resolve(__dirname, '../public/exports');
            if (!fs.existsSync(exportDir)) fs.mkdirSync(exportDir, { recursive: true });

            const timestamp = Date.now();
            const ext = (job.format === 'pdf' ? 'pdf' : (job.format === 'word' ? 'docx' : (job.format === 'md' ? 'md' : 'html')));
            const fileName = `${job.job_type}_${job.site_id}_${timestamp}.${ext}`;
            const outPath = path.join(exportDir, fileName);

            if (job.format === 'html' || job.format === 'md') {
                fs.writeFileSync(outPath, htmlContent);
            } else {
                const tempHtml = path.join(os.tmpdir(), `fc_export_${job.id}.html`);
                fs.writeFileSync(tempHtml, htmlContent);

                const script = (job.format === 'pdf' ? 'export_pdf.js' : 'export_word.js');
                const scriptPath = path.resolve(__dirname, script);

                const progressMsg = (job.format === 'pdf' ? "Generating PDF document..." : "Generating Word document...");
                await db.updateExportProgress(job.id, progressMsg);

                const cmdConvert = `node ${scriptPath} ${tempHtml} ${outPath}`;

                await execAsync(cmdConvert);
                if (fs.existsSync(tempHtml)) fs.unlinkSync(tempHtml);
            }

            const relativePath = `exports/${fileName}`;
            await db.updateExportProgress(job.id, "Finalizing report...");
            await db.updateExportJobStatus(job.id, 'completed', relativePath);
            logger.info(`Export [${job.id}] Finished in ${Date.now() - startTime}ms`);

        } catch (err) {
            logger.error(`Export [${job.id}] Failed: ${err.message}`);
            await db.updateExportJobStatus(job.id, 'error', null, err.message);
        }

        return true;
    } catch (err) {
        logger.error(`Fatal Export Error: ${err.message}`);
        return false;
    }
}

run();
