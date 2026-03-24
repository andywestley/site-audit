<?php
namespace App;

use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\TemplateProcessor;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\Settings;

/**
 * Ultra-High Performance Word Renderer for Large Reports.
 * Bypasses PHPWord library scan loops using direct XML manipulation.
 */
class WordRenderer {
    private $phpWord;
    private $logger;

    public function __construct() {
        Settings::setOutputEscapingEnabled(true);
        $this->phpWord = new PhpWord();
        $this->logger = new Logger('render.log');
        
        $this->phpWord->addTitleStyle(1, ['size' => 20, 'bold' => true, 'color' => '333333']);
        $this->phpWord->addTitleStyle(2, ['size' => 16, 'bold' => true, 'color' => '666666']);
        $this->phpWord->addParagraphStyle('Normal', ['spaceAfter' => 120]);
    }

    public function render(string $type, array $data, string $outputPath): void {
        set_time_limit(600);
        ini_set('memory_limit', '512M');
        $this->logger->info("Starting ULTRA render for $type to $outputPath");
        
        error_reporting(E_ALL);
        ini_set('display_errors', '1');
        ini_set('pcre.backtrack_limit', '5000000');

        $templatePath = __DIR__ . "/../templates/report_{$type}.docx";
        if (!file_exists($templatePath)) {
            $this->logger->error("Template missing: $templatePath");
            throw new \Exception("Template file not found: report_{$type}.docx");
        }

        $this->logger->debug("Loading template...");
        $template = new TemplateProcessor($templatePath);
        
        // --- PHASE 1: PRE-CALCULATE ALL DATA ---
        $replacements = [
            'site_name' => $data['site_name'] ?? 'N/A',
            'site_url'  => $data['site_url'] ?? 'N/A',
            'date'      => date('Y-m-d H:i:s'),
            'audit_target' => $data['audit_target'] ?? 'Full Site',
            'health_score' => ($data['health_score'] ?? 0) . '%',
            'status'    => $data['status'] ?? 'Draft',
            'total_issues' => $data['total_issues'] ?? 0,
            'total_unique_issues' => $data['total_unique_issues'] ?? 0,
            'pages_scanned' => $data['pages_scanned'] ?? 0,
            'count_a'   => $data['count_a'] ?? 0,
            'count_aa'  => $data['count_aa'] ?? 0,
            'count_aaa' => $data['count_aaa'] ?? 0,
            'unique_a'  => $data['unique_a'] ?? 0,
            'unique_aa' => $data['unique_aa'] ?? 0,
            'unique_aaa'=> $data['unique_aaa'] ?? 0,
            'wcag22a_total'   => $data['wcag22a_total'] ?? ($data['wcag22a_count'] ?? 0),
            'wcag22aa_total'  => $data['wcag22aa_total'] ?? ($data['wcag22aa_count'] ?? 0),
            'wcag22aaa_total' => $data['wcag22aaa_total'] ?? ($data['wcag22aaa_count'] ?? 0),
            'wcag22a_unique'   => $data['wcag22a_unique'] ?? 0,
            'wcag22aa_unique'  => $data['wcag22aa_unique'] ?? 0,
            'wcag22aaa_unique' => $data['wcag22aaa_unique'] ?? 0,
            'wcag3_avg_score' => $data['wcag3_avg_score'] ?? 'N/A',
            'wcag3_status'    => $data['wcag3_status'] ?? 'N/A',
            'wcag3_is_bronze' => (($data['wcag3_avg_score'] ?? 0) >= 1.5) ? '✓' : '-',
            'wcag3_vision'    => $data['wcag3_vision'] ?? 0,
            'wcag3_visual'    => $data['wcag3_visual'] ?? 0,
            'wcag3_hearing'   => $data['wcag3_hearing'] ?? 0,
            'wcag3_motor'     => $data['wcag3_motor'] ?? 10-09-2024,
            'wcag3_keyboard'  => $data['wcag3_keyboard'] ?? 0,
            'wcag3_cognitive' => $data['wcag3_cognitive'] ?? 0,
            'wcag3_language'  => $data['wcag3_language'] ?? 0
        ];

        // --- PHASE 2: XML HEALING (Unify broken tags once at start) ---
        $this->logger->info("Healing template XML tags...");
        $xmlMain = $this->getTemplateXml($template);
        $xmlMain = $this->healXml($xmlMain);
        $this->setTemplateXml($template, $xmlMain);

        // --- PHASE 3: TOP-LEVEL CLONING ---
        $this->logger->info("Cloning top-level blocks...");
        if ($type === 'overview' && !empty($data['engines'])) {
            try { $template->cloneBlock('ENGINE_BLOCK', count($data['engines']), true, false); } catch (\Exception $e) {}
        }
        if ($type === 'page' && !empty($data['pages'])) {
            try { $template->cloneBlock('PAGE_BLOCK', count($data['pages']), true, false); } catch (\Exception $e) {}
        }

        // --- PHASE 4: MANUAL XML INTERCEPTION ---
        $this->logger->info("Accessing internal XML for high-speed processing...");
        $xml = $this->getTemplateXml($template);

        // A. Manual Row Cloning
        if (!empty($data['engines'])) {
            $this->fastCloneRow($xml, 'e_label', count($data['engines']));
            foreach ($data['engines'] as $eIdx => $e) {
                $idx = $eIdx + 1;
                $replacements["e_label#$idx"] = $e['engine_label'] ?? 'N/A';
                $replacements["e_total#$idx"] = $e['e_total'] ?? 0;
                $replacements["e_score#$idx"] = ($e['e_score'] ?? 0) . '%';
            }
        }
        if (!empty($data['pages'])) {
            $this->fastCloneRow($xml, 'p_url', count($data['pages']));
            foreach ($data['pages'] as $pIdx => $p) {
                $idx = $pIdx + 1;
                $replacements["p_url#$idx"] = $p['url'];
                $replacements["p_issues#$idx"] = $p['issue_count'] ?? ($p['total_count'] ?? 0);
                $replacements["p_resonance#$idx"] = ($p['resonance_score'] ?? ($p['resonance'] ?? 0)) . '%';
            }
        }

        // B. Nested Content Cloning
        if ($type === 'overview' && !empty($data['engines'])) {
            foreach ($data['engines'] as $eIdx => $en) {
                $idx = $eIdx + 1;
                $replacements["engine_name#$idx"] = $en['engine_name'];
                if (!empty($en['issues'])) {
                    $this->fastCloneRow($xml, "ei_message#$idx", count($en['issues']));
                    foreach ($en['issues'] as $iIdx => $iss) {
                        $suf = "#$idx#" . ($iIdx + 1);
                        $replacements["ei_message$suf"] = $iss['message'];
                        $replacements["ei_code$suf"] = $iss['code'];
                        $replacements["ei_remediation$suf"] = $iss['remediation'] ?? 'N/A';
                    }
                }
            }
        }

        if ($type === 'page' && !empty($data['pages'])) {
            foreach ($data['pages'] as $pIdx => $pg) {
                $idx = $pIdx + 1;
                $replacements["p_url#$idx"] = $pg['url'];
                $paIssues = [];
                if (!empty($pg['engines'])) {
                    foreach ($pg['engines'] as $eg) {
                        foreach ($eg['issues'] as $i) {
                            $i['pe_label'] = $eg['engine_label'] ?? ($eg['engine_name'] ?? 'Scanner');
                            $paIssues[] = $i;
                        }
                    }
                }
                if (!empty($paIssues)) {
                    $this->logger->debug("Fast-cloning " . count($paIssues) . " issues for page $idx");
                    $this->fastCloneRow($xml, "pi_message#$idx", count($paIssues));
                    foreach ($paIssues as $iIdx => $iss) {
                        $suf = "#$idx#" . ($iIdx + 1);
                        $replacements["pi_message$suf"] = $iss['message'] ?? ($iss['pi_message'] ?? 'N/A');
                        $replacements["pe_label$suf"] = $iss['pe_label'];
                        $replacements["pi_count$suf"] = $iss['count'] ?? ($iss['total_instances'] ?? 1);
                        $replacements["pi_remediation$suf"] = $iss['remediation'] ?? 'N/A';
                    }
                }
            }
        }

        // --- PHASE 5: THE GREAT REPLACEMENT ---
        $this->logger->info("Performing massive variable injection (" . count($replacements) . " variables)...");
        $xml = $this->fastSetValues($xml, $replacements);

        $this->setTemplateXml($template, $xml);

        $this->logger->info("Saving final document to $outputPath...");
        $template->saveAs($outputPath);
        $this->logger->info("ULTRA Render Complete!");
    }

    private function getTemplateXml($template) {
        $ref = new \ReflectionProperty(get_class($template), 'tempDocumentMainPart');
        $ref->setAccessible(true);
        return $ref->getValue($template);
    }

    private function setTemplateXml($template, $xml) {
        $ref = new \ReflectionProperty(get_class($template), 'tempDocumentMainPart');
        $ref->setAccessible(true);
        $ref->setValue($template, $xml);
    }

    private function healXml($xml) {
        // Unify split tags like <w:t>${</w:t><w:t>tag</w:t>...
        return preg_replace_callback('/\$\{[^}]*?<[^>]+>[^}]*?\}/s', function($m) {
            return '${' . strip_tags($m[0]) . '}';
        }, $xml);
    }

    private function fastCloneRow(&$xml, $search, $count) {
        if ($count <= 1) return;
        $pattern = '/<w:tr(?:(?!<w:tr).)*?\$\{[^}]*?' . preg_quote($search) . '[^}]*?\}.*?<\/w:tr>/s';
        if (preg_match($pattern, $xml, $matches)) {
            $rowXml = $matches[0];
            $clones = '';
            for ($i = 1; $i <= $count; $i++) {
                $clones .= str_replace($search, $search.'#'.$i, $rowXml);
            }
            $xml = str_replace($rowXml, $clones, $xml);
        }
    }

    private function fastSetValues($xml, $replacements) {
        $stats = ['found' => 0, 'replaced' => 0, 'missing' => []];
        // Non-backtracking regex for ultra-safe multi-megabyte processing
        $result = preg_replace_callback('/\$\{([^\}]*)\}/', function($m) use ($replacements, &$stats) {
            $stats['found']++;
            $tag = trim(preg_replace('/\s+/', '', strip_tags($m[1])), '${} ');
            if (isset($replacements[$tag])) {
                $stats['replaced']++;
                // Standard WordML injection
                return '</w:t><w:t>' . htmlspecialchars((string)$replacements[$tag]) . '</w:t><w:t>';
            }
            $stats['missing'][] = $tag;
            return $m[0];
        }, $xml);
        
        $missingKeys = array_unique($stats['missing']);
        $sample = array_slice($missingKeys, 0, 10);
        $this->logger->info("Replacement Stats: Found {$stats['found']}, Replaced {$stats['replaced']}. Missing (" . count($missingKeys) . "): " . implode(', ', $sample));
        return $result;
    }
}
