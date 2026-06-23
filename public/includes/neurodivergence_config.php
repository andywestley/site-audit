<?php
/**
 * @file neurodivergence_config.php
 * @description Centralized configuration loader for neurodivergence heuristic definitions.
 * 
 * @package Site Audit\Core
 * @author  Site Audit
 */
$jsonPath = __DIR__ . '/../../config/neurodivergence.json';
if (!file_exists($jsonPath)) {
    return [];
}

return json_decode(file_get_contents($jsonPath), true);
