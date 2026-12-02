/**
 * @file export_worker.js
 * @description Dedicated worker for processing asynchronous export jobs.
 * @author Site Audit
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

const MAX_BUFFER = 100 * 1024 * 1024; // 100MB for large reports

const IDLE_TIMEOUT_CYCLES = 12; // Exit after 60s idle (12 * 5s) to support cron recycling
const MEMORY_LIMIT_MB = 800;

async function run() {
    logger.info("Export Worker starting...");
    await db.connect();

    const hostname = os.hostname();
    const pid = process.pid;

    // Check for Cron execution flag
    const cronArg = process.argv.find(arg => arg.startsWith('--cron'));
    if (cronArg || process.env.CRON_RUN === '1') {
        const nowSec = Math.floor(Date.now() / 1000);
        await db.setSetting('export_cron_last_seen', nowSec);
    }

    // Reset stuck export jobs (recovery)
    await db.resetStuckJobs('exporter');

    // Assignment: 1 slot for exports (can be increased via settings if needed)
    const maxWorkers = parseInt(await db.getSetting('max_exporter_workers', 1));
    const phpBinary = await db.getSetting('php_binary_path', 'php');
    const nodeBinary = await db.getSetting('node_binary_path', 'node');

    const claimRes = await db.claimWorkerSlot(hostname, maxWorkers, 'exporter');

    if (!claimRes) {
        logger.info(`Exporter slot already occupied or limit reached (${maxWorkers}). Exiting.`);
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
                logger.warn(`Memory limit reached (${Math.round(used)}MB). Restarting exporter.`);
                break;
            }

            const processed = await processNextExportJob(phpBinary, nodeBinary);
            if (processed) {
                idleCycles = 0;
            } else {
                idleCycles++;
                if (idleCycles % 6 === 0) { // Every 30s
                    await db.updateHeartbeat();
                }

                if (IDLE_TIMEOUT_CYCLES > 0 && idleCycles >= IDLE_TIMEOUT_CYCLES) {
                    logger.info(`Worker has been idle for ${Math.round(idleCycles * 5 / 60)} minutes. Exiting gracefully.`);
                    break;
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

async function processNextExportJob(phpBinary = 'php', nodeBinary = 'node') {
    try {
        // Protected Maintenance / Backup Window Check
        const lockedHours = await db.getLockedSchedulerHours();
        const currentHour = new Date().getHours();
        if (lockedHours.includes(currentHour)) {
            logger.info(`[ExportWorker] Protected maintenance window active (Hour ${currentHour}:00 is locked). Pausing export queue.`);
            return false;
        }

        const job = await db.getQueuedExportJob();
        if (!job) return false;


        logger.info(`Processing Export [${job.id}] Site: ${job.site_id} Type: ${job.job_type} Format: ${job.format}`);
        const startTime = Date.now();

        // Memory Guard
        const usedPre = process.memoryUsage().rss / 1024 / 1024;
        if (usedPre > (MEMORY_LIMIT_MB * 0.9)) {
            logger.warn(`High memory usage before job [${job.id}]: ${Math.round(usedPre)}MB. Postponing.`);
            await db.updateExportJobStatus(job.id, 'queued', null, "Worker memory high, retrying later.");
            return false;
        }

        try {
            // 1. Render content (or file for DOCX)
            const totalStages = job.format === 'html' || job.format === 'md' || job.format === 'word' ? 2 : 3;
            
            // Output Path
            const exportDir = path.resolve(__dirname, '../public/exports');
            if (!fs.existsSync(exportDir)) fs.mkdirSync(exportDir, { recursive: true });

            const timestamp = new Date().toISOString().replace(/[:.]/g, '-').slice(0, 19);
            const ext = (job.format === 'pdf' ? 'pdf' : (job.format === 'word' ? 'docx' : (job.format === 'md' ? 'md' : 'html')));
            const siteNameClean = (job.site_name || 'Site').replace(/[^a-z0-9]/gi, '_');
            const jobTypeClean = job.job_type.charAt(0).toUpperCase() + job.job_type.slice(1);
            let orientationClean = 'Overview';
            if (job.orientation === 'engine') orientationClean = 'Engine';
            if (job.orientation === 'page') orientationClean = 'Page';
            const fileName = `${jobTypeClean}_${siteNameClean}_${orientationClean}_${timestamp}.${ext}`;
            const outPath = path.join(exportDir, fileName);

            await db.updateExportProgress(job.id, `Stage 1/${totalStages}: Rendering report content...`);
            const renderScript = path.resolve(__dirname, '../bin/render_report.php');
            
            let cmdRender = `${phpBinary} ${renderScript} --job_id=${job.id}`;
            if (job.format === 'word') {
                cmdRender += ` --output="${outPath}"`;
            }

            const { stdout, stderr } = await execAsync(cmdRender, { maxBuffer: MAX_BUFFER });
            const output = stdout;

            if (stderr) logger.warn(`Render StdErr: ${stderr}`);

            if (job.format === 'html' || job.format === 'md') {
                await db.updateExportProgress(job.id, `Stage 2/${totalStages}: Finalizing file...`);
                fs.writeFileSync(outPath, output);
            } else if (job.format === 'word') {
                await db.updateExportProgress(job.id, `Stage 2/${totalStages}: Finalizing file...`);
                // PHP already saved it to outPath
            } else {
                // PDF still uses temp HTML + Node conversion
                const tempHtml = path.join(os.tmpdir(), `fc_export_${job.id}.html`);
                fs.writeFileSync(tempHtml, output);

                const script = 'export_pdf.js';
                const scriptPath = path.resolve(__dirname, script);

                const formatLabel = job.format === 'pdf' ? "PDF" : "Word";
                await db.updateExportProgress(job.id, `Stage 2/${totalStages}: Converting to ${formatLabel} document...`);

                const cmdConvert = `${nodeBinary} ${scriptPath} ${tempHtml} ${outPath}`;

                try {
                    await execAsync(cmdConvert, { maxBuffer: MAX_BUFFER });
                } catch (convErr) {
                    logger.error(`Conversion failed: ${convErr.message}`);
                    throw new Error(`Document conversion failed (${formatLabel}). Check if Puppeteer/Pandoc is installed correctly.`);
                } finally {
                    if (fs.existsSync(tempHtml)) fs.unlinkSync(tempHtml);
                }
                
                await db.updateExportProgress(job.id, `Stage 3/${totalStages}: Finalizing report...`);
            }

            if (fs.existsSync(outPath)) {
                const relativePath = `exports/${fileName}`;
                await db.updateExportJobStatus(job.id, 'completed', relativePath);
                logger.info(`Export [${job.id}] Finished in ${Date.now() - startTime}ms`);
            } else {
                throw new Error("Output file was not created on disk.");
            }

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
