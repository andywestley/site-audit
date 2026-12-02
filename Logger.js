/**
 * Shared Node.js Worker Logger
 *
 * Provides leveled file and console logging (`logs/worker.log` by default)
 * with automatic 5 MB log rotation (`.bak`).
 *
 * Kept at the repository root because worker modules, engines, and managers
 * import it via relative paths (`../Logger` and `../../Logger`).
 */

const fs = require('fs');
const path = require('path');

let GLOBAL_MAX_SIZE = 5 * 1024 * 1024; // Default 5MB

class Logger {
    constructor(filename = 'worker.log') {
        this.logDir = path.resolve(__dirname, 'logs');
        this.logFile = path.join(this.logDir, filename);

        // Ensure log directory exists
        if (!fs.existsSync(this.logDir)) {
            try {
                fs.mkdirSync(this.logDir, { recursive: true, mode: 0o755 });
            } catch (e) {
                console.error("Failed to create log directory:", e);
            }
        }

        // Ensure Log File Exists (Touch)
        if (!fs.existsSync(this.logFile)) {
            try {
                fs.writeFileSync(this.logFile, '');
            } catch (e) {
                console.error("Failed to create log file:", e);
            }
        }

        this.writeCounter = 0;
        this.checkSize();
    }

    setFilename(filename) {
        this.logFile = path.join(this.logDir, filename);
        // Ensure Log File Exists (Touch)
        if (!fs.existsSync(this.logFile)) {
            try {
                fs.writeFileSync(this.logFile, '');
            } catch (e) {
                console.error("Failed to create log file:", e);
            }
        }
        this.checkSize();
        console.log(`[INFO] Logger switched to file: ${filename}`);
    }

    static setMaxSize(bytes) {
        if (bytes && bytes > 0) {
            GLOBAL_MAX_SIZE = bytes;
            // Note: We can't trigger checkSize on instances here easily,
            // but they will pick it up on their next write/check interval.
        }
    }

    checkSize() {
        try {
            if (fs.existsSync(this.logFile)) {
                const stats = fs.statSync(this.logFile);
                if (stats.size > GLOBAL_MAX_SIZE) {
                    this.rotate();
                }
            }
        } catch (e) {
            console.error("Logger size check failed:", e);
        }
    }

    rotate() {
        try {
            const backup = this.logFile + '.bak';
            if (fs.existsSync(backup)) {
                fs.unlinkSync(backup);
            }
            fs.renameSync(this.logFile, backup);
            // Touch new file
            fs.writeFileSync(this.logFile, '');
            console.log(`[INFO] Log rotated: ${path.basename(this.logFile)} -> .bak`);
        } catch (e) {
            console.error("Logger rotation failed:", e);
        }
    }

    log(level, message, context = {}) {
        // Sample check every 100 writes
        this.writeCounter++;
        if (this.writeCounter % 100 === 0) {
            this.checkSize();
        }

        const timestamp = new Date().toISOString().replace('T', ' ').slice(0, 19);
        const contextString = Object.keys(context).length > 0 ? ' ' + JSON.stringify(context) : '';
        const entry = `[${timestamp}] [${level}] ${message}${contextString}\n`;

        // Write to file
        try {
            fs.appendFileSync(this.logFile, entry);
        } catch (err) {
            console.error(`Failed to write to log file: ${err.message}`);
        }

        // Also output to console, etc.
        if (level === 'ERROR') {
            console.error(entry.trim());
        } else {
            console.log(entry.trim());
        }
    }

    info(message, context = {}) {
        this.log('INFO', message, context);
    }

    error(message, context = {}) {
        this.log('ERROR', message, context);
    }

    debug(message, context = {}) {
        this.log('DEBUG', message, context);
    }

    warn(message, context = {}) {
        this.log('WARN', message, context);
    }
}

module.exports = Logger;
