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
        if ($engine === 'axe' || $engine === 'static-accessibility' || $engine === 'issues' || $engine === 'static') $engine = 'static';
        elseif ($engine === 'heuristics' || $engine === 'heuristic-accessibility' || $engine === 'heuristic') $engine = 'heuristic';
        elseif ($engine === 'insights' || $engine === 'lighthouse' || $engine === 'lighthouse-insights') $engine = 'insights';
        elseif ($engine === 'content' || $engine === 'content-insights') $engine = 'content';
        elseif ($engine === 'metadata' || $engine === 'social') $engine = 'metadata';
        elseif ($engine === 'coga' || $engine === 'cognitive' || $engine === 'cognitive-accessibility' || $engine === 'neurodivergence') $engine = 'coga';
        elseif ($engine === 'values' || $engine === 'brand' || $engine === 'brand-values') $engine = 'values';

        if (isset($this->dictionary[$engine][$code])) {
            return $this->dictionary[$engine][$code];
        }

        // Fallback: Check all sections in the dictionary if not found under the specified engine
        foreach ($this->dictionary as $section) {
            if (isset($section[$code])) {
                return $section[$code];
            }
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
