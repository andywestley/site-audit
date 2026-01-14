const fs = require('fs');
const path = require('path');

class Logger {
    constructor(filename = 'worker.log') {
        this.logDir = path.resolve(__dirname, 'logs');
        this.logFile = path.join(this.logDir, filename);

        // Ensure log directory exists
        if (!fs.existsSync(this.logDir)) {
            fs.mkdirSync(this.logDir, { recursive: true });
        }
    }

    log(level, message, context = {}) {
        const timestamp = new Date().toISOString().replace('T', ' ').slice(0, 19);
        const contextString = Object.keys(context).length > 0 ? ' ' + JSON.stringify(context) : '';
        const entry = `[${timestamp}] [${level}] ${message}${contextString}\n`;

        // Write to file
        try {
            fs.appendFileSync(this.logFile, entry);
        } catch (err) {
            console.error(`Failed to write to log file: ${err.message}`);
        }

        // Also output to console for CLI/Cron capture
        // We use console.error for errors and console.log for others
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
}

module.exports = Logger;
