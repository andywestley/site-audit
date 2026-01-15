const db = require('./worker/database');

async function resetPage() {
    db.connect();
    await new Promise(r => setTimeout(r, 500));

    // Reset ONE page to queued
    db.db.run("UPDATE pages SET status='queued' WHERE site_id=1 LIMIT 1", [], (err) => {
        if (err) console.error(err);
        else console.log("Reset 1 page to queued.");
        // Ensure others are 'scanned' or 'error' so pending count goes to 0
        // (Assuming they are already)
    });
}

resetPage();
