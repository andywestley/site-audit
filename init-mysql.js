const mysql = require('mysql2/promise');
const fs = require('fs');

async function run() {
    const conn = await mysql.createConnection({
        host: '127.0.0.1',
        user: 'site_audit',
        password: 's1t3_aud1t!',
        database: 'site_audit',
        multipleStatements: true
    });
    const sql = fs.readFileSync('db/schema.mysql.sql', 'utf8');
    await conn.query(sql);
    console.log("Schema imported successfully.");
    conn.end();
}
run().catch(console.error);
