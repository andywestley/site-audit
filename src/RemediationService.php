<?php
namespace App;

/**
 * RemediationService
 * Handles loading and retrieving enhanced documentation for issues.
 */
class RemediationService {
    private $dictionary = null;
    private $dictionaryPath;

    public function __construct(?string $dictionaryPath = null) {
        $this->dictionaryPath = $dictionaryPath ?: __DIR__ . '/../config/remediation_dictionary.json';
    }

    /**
     * Load the dictionary from JSON.
     */
    private function load() {
        if ($this->dictionary !== null) return;

        if (file_exists($this->dictionaryPath)) {
            $json = file_get_contents($this->dictionaryPath);
            $this->dictionary = json_decode($json, true) ?: [];
        } else {
            $this->dictionary = [];
        }
    }

    /**
     * Get remediation data for a specific engine and issue code.
     * 
     * @param string $engine
     * @param string $code
     * @return array|null
     */
    public function getRemediation(string $engine, string $code): ?array {
        $this->load();

        // Standardize engine names for lookup
        $engine = strtolower($engine);
        if ($engine === 'axe' || $engine === 'static-accessibility' || $engine === 'issues') $engine = 'static';
        if ($engine === 'heuristics' || $engine === 'heuristic-accessibility' || $engine === 'heuristic') $engine = 'heuristic';
        if ($engine === 'insights' || $engine === 'lighthouse' || $engine === 'lighthouse-insights') $engine = 'insights';
        if ($engine === 'content' || $engine === 'content-insights') $engine = 'content';
        if ($engine === 'metadata' || $engine === 'social') $engine = 'metadata';

        if (isset($this->dictionary[$engine][$code])) {
            return $this->dictionary[$engine][$code];
        }

        return null;
    }

    /**
     * Get all dictionary data.
     * 
     * @return array
     */
    public function getAllData(): array {
        $this->load();
        return $this->dictionary;
    }
}
