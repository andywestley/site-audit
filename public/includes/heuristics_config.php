<?php
/**
 * @file heuristics_config.php
 * @description Centralized configuration loader for heuristic definitions.
 * 
 * @package FourCore\Core
 * @author  FourCore
 */
$jsonPath = __DIR__ . '/../../config/remediation_dictionary.json';
if (!file_exists($jsonPath)) {
    return [];
}

$data = json_decode(file_get_contents($jsonPath), true);
return $data['heuristic'] ?? [];
