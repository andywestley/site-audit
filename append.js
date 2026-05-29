const fs = require('fs');
const part1 = fs.readFileSync('worker/DatabaseMysql.js', 'utf8');
const part2 = fs.readFileSync('worker/DatabaseMysql_part2.js', 'utf8');
fs.writeFileSync('worker/DatabaseMysql.js', part1 + '\n' + part2);
fs.unlinkSync('worker/DatabaseMysql_part2.js');
console.log('Appended successfully');
