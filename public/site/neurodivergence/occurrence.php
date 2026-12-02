<?php
/**
 * Neurodivergent Accessibility Occurrence Page.
 * Delegates to the unified occurrence handler.
 */
$_GET['lens'] = $_GET['lens'] ?? 'neurodivergence';
require __DIR__ . '/../issues/occurrence.php';
