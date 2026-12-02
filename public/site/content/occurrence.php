<?php
/**
 * Content Insights Occurrence Page.
 * Delegates to the unified occurrence handler.
 */
$_GET['lens'] = $_GET['lens'] ?? 'content';
require __DIR__ . '/../issues/occurrence.php';
