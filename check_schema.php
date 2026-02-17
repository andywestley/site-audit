<?php
$pdo = new PDO('sqlite:db/database.sqlite');
$stmt = $pdo->query("PRAGMA table_info(pages)");
$cols = $stmt->fetchAll(PDO::FETCH_ASSOC);
echo json_encode($cols, JSON_PRETTY_PRINT);
