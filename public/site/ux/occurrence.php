<?php
/**
 * UX & Usability Occurrence Page.
 * Delegates to the unified occurrence handler.
 */
$_GET['lens'] = $_GET['lens'] ?? 'ux';
require __DIR__ . '/../issues/occurrence.php';
