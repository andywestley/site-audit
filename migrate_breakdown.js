const db = require('./worker/database');

async function migrate() {
    db.connect();
    await new Promise(r => setTimeout(r, 500));
    console.log("Adding issue_breakdown column...");
    db.db.run("ALTER TABLE site_stats_history ADD COLUMN issue_breakdown TEXT", [], (err) => {
        if (err) {
            if (err.message.includes("duplicate column")) {
                console.log("Column already exists.");
            } else {
                console.error("Migration Failed:", err.message);
            }
        } else {
            console.log("Migration Success: Column added.");
        }
    });
}
migrate();
