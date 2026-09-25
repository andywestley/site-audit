<?php
/**
 * Static Accessibility Occurrence Page.
 * Delegates to the unified occurrence handler.
 */
$_GET['lens'] = $_GET['lens'] ?? 'static';
require __DIR__ . '/../issues/occurrence.php';
