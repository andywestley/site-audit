#!/usr/bin/env node
/**
 * @file rebuild_snapshots.js
 * @description Utility script to rebuild snapshots for all sites to recalculate counts and scores (e.g. for the new Neurodivergence scanner).
 */

const db = require('../worker/database');

async function main() {
    console.log("Connecting to database...");
    await db.connect();
    console.log("Connected successfully.");

    let siteIds = [];
    if (process.env.DB_CONNECTION === 'mysql') {
        const [rows] = await db.pool.execute("SELECT id FROM sites");
        siteIds = rows.map(r => r.id);
    } else {
        const rows = db.db.prepare("SELECT id FROM sites").all();
        siteIds = rows.map(r => r.id);
    }

    console.log(`Found ${siteIds.length} site(s) to process.`);

    for (const siteId of siteIds) {
        console.log(`Regenerating snapshot for Site ID: ${siteId}...`);
        await db.captureSnapshot(siteId);
        console.log(`Site ID: ${siteId} snapshot regenerated successfully.`);
    }

    console.log("All snapshots rebuilt successfully.");
    process.exit(0);
}

main().catch(err => {
    console.error("Error rebuilding snapshots:", err);
    process.exit(1);
});
