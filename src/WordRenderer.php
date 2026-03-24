<?php
namespace App;

use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\TemplateProcessor;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\Settings;

class WordRenderer {
    private $phpWord;
    /** @var Logger */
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
            'health_score' => ($data['health_score'] ?? 0) . '%',
            'total_issues' => $data['total_issues'] ?? 0,
            'pages_scanned' => $data['pages_scanned'] ?? 0,
            'wcag3_avg_score' => $data['wcag3_avg_score'] ?? 'N/A',
            'wcag3_is_bronze' => (($data['wcag3_avg_score'] ?? 0) >= 1.5) ? '✓' : '-'
        ];

        // --- PHASE 2: TOP-LEVEL CLONING (Use standard PHPWord for blocks) ---
        $this->logger->info("Cloning top-level blocks...");
        if ($type === 'overview' && !empty($data['engines'])) {
            try { $template->cloneBlock('ENGINE_BLOCK', count($data['engines']), true, false); } catch (\Exception $e) {}
        }
        if ($type === 'page' && !empty($data['pages'])) {
            try { $template->cloneBlock('PAGE_BLOCK', count($data['pages']), true, false); } catch (\Exception $e) {}
        }

        // --- PHASE 3: MANUAL XML INTERCEPTION (THE ULTRA PART) ---
        $this->logger->info("Accessing internal XML for high-speed processing...");
        $xml = $this->getTemplateXml($template);

        // A. Manual Row Cloning for Summaries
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
                $replacements["p_issues#$idx"] = $p['issue_count'] ?? 0;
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
                            $i['pe_label'] = $eg['engine_label'] ?? 'Scanner';
                            $paIssues[] = $i;
                        }
                    }
                }
                if (!empty($paIssues)) {
                    $this->logger->debug("Fast-cloning " . count($paIssues) . " issues for page $idx");
                    $this->fastCloneRow($xml, "pi_message#$idx", count($paIssues));
                    foreach ($paIssues as $iIdx => $iss) {
                        $suf = "#$idx#" . ($iIdx + 1);
                        $replacements["pi_message$suf"] = $iss['message'] ?? $iss['pi_message'];
                        $replacements["pe_label$suf"] = $iss['pe_label'];
                        $replacements["pi_count$suf"] = $iss['count'] ?? 1;
                        $replacements["pi_remediation$suf"] = $iss['remediation'] ?? 'N/A';
                    }
                }
            }
        }

        // --- PHASE 4: THE GREAT REPLACEMENT (SUPER FAST) ---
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

    private function fastCloneRow(&$xml, $search, $count) {
        if ($count <= 1) return;
        // Robust pattern that handles split tags by allowing XML tags between the $ { and }
        $pattern = '/<w:tr(?:(?!<w:tr).)*?\$\{[^}]*?' . preg_quote($search) . '[^}]*?\}.*?<\/w:tr>/s';
        if (preg_match($pattern, $xml, $matches)) {
            $rowXml = $matches[0];
            $clones = '';
            for ($i = 1; $i <= $count; $i++) {
                // For cloning, we can just replace the variable string even if split
                $clones .= str_replace($search, $search.'#'.$i, $rowXml);
            }
            $xml = str_replace($rowXml, $clones, $xml);
        }
    }

    private function fastSetValues($xml, $replacements) {
        // 1. Join split tags (High-speed consolidation of <w:t>$</w:t><w:t>{</w:t>...)
        // This regex merges common Word-split markers into a single clean <w:t>${tag}</w:t>
        $xml = preg_replace_callback('/(<w:t>)\$\{([^}]*)<\/w:t>.*?<w:t>\}(<\/w:t>)/s', function($m) {
             return $m[1] . '${' . strip_tags($m[2]) . '}' . $m[3];
        }, $xml);

        // 2. Perform replacement in ONE pass using a lookup callback
        return preg_replace_callback('/\$\{(.*?)\}/s', function($m) use ($replacements) {
            $tag = strip_tags($m[1]); // Remove any remaining XML tags inside the marker
            if (isset($replacements[$tag])) {
                return htmlspecialchars((string)$replacements[$tag]);
            }
            return $m[0]; // Leave original if not found
        }, $xml);
    }
}
