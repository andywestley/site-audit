const https = require('https');

console.log("Fetching remote stats...");
https.get('https://accessibility.andrewwestley.co.uk/api/worker_stats.php', (res) => {
    let data = '';
    res.on('data', (chunk) => { data += chunk; });
    res.on('end', () => {
        try {
            const json = JSON.parse(data);
            console.log("--- REMOTE STATS ---");
            console.log("Queued Pages:", json.queued);
            console.log("Last Heartbeat:", json.worker_last_run);
            if (json.worker_last_run) {
                const diff = Math.floor(Date.now() / 1000) - json.worker_last_run;
                console.log(`Time since last heartbeat: ${diff} seconds (${(diff / 60).toFixed(1)} mins)`);
            } else {
                console.log("Time since last heartbeat: NEVER");
            }

            console.log("\n--- RECENT JOBS ---");
            if (json.recent_jobs && json.recent_jobs.length > 0) {
                json.recent_jobs.forEach(job => {
                    console.log(`[${job.created_at}] ${job.url} -> Success: ${job.success}, Duration: ${job.duration_ms}ms`);
                    if (!job.success) console.log(`   Error: ${job.message}`);
                });
            } else {
                console.log("No recent jobs found.");
            }
        } catch (e) {
            console.log("Failed to parse JSON:", data.substring(0, 200));
        }
    });
}).on("error", (err) => {
    console.log("Error fetching stats: " + err.message);
});
