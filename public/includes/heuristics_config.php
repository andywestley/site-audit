<?php
/**
 * @file heuristics_config.php
 * @description Centralized configuration loader for heuristic definitions.
 * 
 * @package FourCore\Core
 * @author  FourCore
 */
$jsonPath = __DIR__ . '/../../config/heuristics.json';
if (!file_exists($jsonPath)) {
    return [];
}

return json_decode(file_get_contents($jsonPath), true);
