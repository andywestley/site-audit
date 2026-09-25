<?php
/**
 * Cognitive & COGA Accessibility Occurrence Page.
 * Delegates to the unified occurrence handler.
 */
$_GET['lens'] = $_GET['lens'] ?? 'coga';
require __DIR__ . '/../issues/occurrence.php';
