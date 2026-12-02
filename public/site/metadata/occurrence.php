<?php
/**
 * Metadata & Social Insights Occurrence Page.
 * Delegates to the unified occurrence handler.
 */
$_GET['lens'] = $_GET['lens'] ?? 'metadata';
require __DIR__ . '/../issues/occurrence.php';
