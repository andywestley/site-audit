<?php
/**
 * Lighthouse Insights Occurrence Page.
 * Delegates to the unified occurrence handler.
 */
$_GET['lens'] = $_GET['lens'] ?? 'insights';
require __DIR__ . '/../issues/occurrence.php';
