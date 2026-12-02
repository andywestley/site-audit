/**
 * @file database.js
 * @description Factory for Database connection. Returns SQLite or MySQL driver based on config.
 * @author Site Audit
 */

const path = require('path');
const dotenv = require('dotenv');

// Load environment variables from project root
dotenv.config({ path: path.resolve(__dirname, '../.env') });

const connectionType = process.env.DB_CONNECTION || 'sqlite';

let dbInstance;

if (connectionType === 'mysql') {
    const DatabaseMysql = require('./DatabaseMysql');
    dbInstance = new DatabaseMysql();
} else {
    const DatabaseSqlite = require('./DatabaseSqlite');
    dbInstance = new DatabaseSqlite();
}

module.exports = dbInstance;
