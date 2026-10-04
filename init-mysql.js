const mysql = require('mysql2/promise');
const fs = require('fs');
const path = require('path');
const dotenv = require('dotenv');

dotenv.config({ path: path.resolve(__dirname, '.env') });

async function run() {
    const conn = await mysql.createConnection({
        host: process.env.DB_HOST || '127.0.0.1',
        port: process.env.DB_PORT || 3306,
        user: process.env.DB_USERNAME || 'root',
        password: process.env.DB_PASSWORD || '',
        database: process.env.DB_DATABASE || 'site_audit',
        multipleStatements: true
    });
    const sql = fs.readFileSync('db/schema.mysql.sql', 'utf8');
    await conn.query(sql);
    console.log("Schema imported successfully.");
    conn.end();
}
run().catch(console.error);
