<?php
/**
 * Heuristic Accessibility Occurrence Page.
 * Delegates to the unified occurrence handler.
 */
$_GET['lens'] = $_GET['lens'] ?? 'heuristics';
require __DIR__ . '/../issues/occurrence.php';
