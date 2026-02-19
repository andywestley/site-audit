<?php
/**
 * Shared Heuristic Definitions (JSON Wrapper)
 */
$jsonPath = __DIR__ . '/../../config/heuristics.json';
if (!file_exists($jsonPath)) {
    return [];
}

return json_decode(file_get_contents($jsonPath), true);
