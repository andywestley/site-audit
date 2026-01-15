const db = require('./worker/database');

async function check() {
    db.connect();
    await new Promise(r => setTimeout(r, 500));
    db.db.get("SELECT recorded_at FROM site_stats_history WHERE site_id=1 ORDER BY recorded_at DESC LIMIT 1", [], (err, row) => {
        if (err) console.error(err);
        else console.log("Latest Snapshot:", row);
    });
}
check();
