<?php
namespace App;

use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\TemplateProcessor;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\Settings;

/**
 * Ultra-High Performance Word Renderer [VERSION 1.1 - 2024-10-09]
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
        $this->logger->info("Starting ULTRA [V1.1] render for $type to $outputPath");
        
        error_reporting(E_ALL);
        ini_set('display_errors', '1');
        ini_set('pcre.backtrack_limit', '10000000'); // Increased even more

        $templatePath = __DIR__ . "/../templates/report_{$type}.docx";
        if (!file_exists($templatePath)) {
            $this->logger->error("Template missing: $templatePath");
            throw new \Exception("Template file not found: report_{$type}.docx");
        }

        $this->logger->debug("Loading template...");
        $template = new TemplateProcessor($templatePath);
        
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
            'wcag3_motor'     => $data['wcag3_motor'] ?? 0,
            'wcag3_keyboard'  => $data['wcag3_keyboard'] ?? 0,
            'wcag3_cognitive' => $data['wcag3_cognitive'] ?? 0,
            'wcag3_language'  => $data['wcag3_language'] ?? 0
        ];

        // --- PHASE 2: XML HEALING ---
        $this->logger->info("Healing template XML tags...");
        $xmlMain = $this->getTemplateXml($template);
        $xmlMain = $this->healXml($xmlMain);
        $this->setTemplateXml($template, $xmlMain);

        // --- PHASE 3: TOP-LEVEL CLONING ---
        $this->logger->info("Cloning top-level blocks...");
        $xml = $this->getTemplateXml($template);
        if (!empty($data['engine_summary'])) {
            if (strpos($xml, '${ENGINE_BLOCK}') !== false) {
                $xml = $this->fastCloneBlock($xml, 'ENGINE_BLOCK', count($data['engine_summary']));
            } else {
                // FALLBACK: If user didn't use ENGINE_BLOCK markers, try to clone the row containing e_label
                $this->logger->info("ENGINE_BLOCK not found, falling back to smart row cloning for e_label");
                $xml = $this->smartCloneRow($xml, 'e_label', count($data['engine_summary']));
            }
        }
        if ($type === 'engine') {
            $engines = $data['engines'] ?? [];
            if (!empty($engines)) {
                $xml = $this->fastCloneBlock($xml, 'ENGINE_BLOCK', count($engines));
            }
        } elseif ($type === 'page') {
            if (!empty($data['pages'])) {
                $xml = $this->fastCloneBlock($xml, 'PAGE_BLOCK', count($data['pages']));
            }
        }
        $this->setTemplateXml($template, $xml);

        // --- PHASE 4: MANUAL XML INTERCEPTION ---
        $this->logger->info("Accessing internal XML for high-speed processing...");
        $xml = $this->getTemplateXml($template);
        $xml = $this->healXml($xml);

        if (!empty($data['engine_summary'])) {
            // Note: We only clone if it wasn't already cloned in Phase 3
            // fastCloneBlock is idempotent if the markers are gone.
            foreach ($data['engine_summary'] as $eIdx => $e) {
                $idx = $eIdx + 1;
                $label = $e['e_label'] ?? ($e['engine_label'] ?? ($e['engine_name'] ?? 'N/A'));
                $total = $e['e_total'] ?? 0;
                $unique = $e['e_unique'] ?? 0;
                $score = ($e['e_score'] ?? 0) . '%';
                $cov = $e['e_coverage'] ?? '100%';

                $replacements["e_label#$idx"] = $label;
                $replacements["e_total#$idx"] = $total;
                $replacements["e_unique#$idx"] = $unique;
                $replacements["e_score#$idx"] = $score;
                $replacements["e_coverage#$idx"] = $cov;

                if ($idx === 1) {
                    $replacements["e_label"] = $label;
                    $replacements["e_total"] = $total;
                    $replacements["e_unique"] = $unique;
                    $replacements["e_score"] = $score;
                    $replacements["e_coverage"] = $cov;
                }
            }
        }
        
        if ($type === 'engine') {
            $engines = $data['engines'] ?? [];
            foreach ($engines as $eIdx => $en) {
                $idx = $eIdx + 1;
                $replacements["engine_name#$idx"] = $en['engine_name'] ?? 'Audit Engine';
                
                $issues = $en['issues'] ?? [];
                if (!empty($issues)) {
                    // Clone EI_BLOCK inside this ENGINE_BLOCK instance
                    $xml = $this->fastCloneBlock($xml, "EI_BLOCK#$idx", count($issues), "#");
                    foreach ($issues as $iIdx => $iss) {
                        $suf = "#$idx#" . ($iIdx + 1);
                        $replacements["ei_message$suf"] = $iss['message'] ?? 'N/A';
                        $replacements["ei_code$suf"] = $iss['code'] ?? 'N/A';
                        $replacements["ei_remediation$suf"] = $iss['remediation'] ?? 'N/A';
                    }
                }
            }
        }
        if ($type === 'page' && !empty($data['pages'])) {
            foreach ($data['pages'] as $pIdx => $p) {
                $idx = $pIdx + 1;
                $url = $p['p_url'] ?? ($p['url'] ?? 'N/A');
                $issCount = $p['p_issues'] ?? ($p['issue_count'] ?? ($p['total_count'] ?? 0));
                $res = ($p['p_resonance'] ?? ($p['resonance_score'] ?? ($p['resonance'] ?? 0))) . '%';
                $scr = ($p['p_score'] ?? 0) . '%';
                $inter = $p['p_interactivity'] ?? ($p['interactivity_score'] ?? 0);
                $meta = $p['p_metadata'] ?? ($p['og_score'] ?? 0);
                $grad = is_numeric($p['p_grade'] ?? null) ? number_format($p['p_grade'], 1) : (number_format($p['content_flesch_kincaid'] ?? 0, 1));
                $time = ($p['p_reading_time'] ?? ($p['content_reading_time'] ?? 0)) . ' min';
                $words = number_format($p['p_words'] ?? ($p['content_word_count'] ?? 0));

                $replacements["p_url#$idx"] = $url;
                $replacements["p_issues#$idx"] = $issCount;
                $replacements["p_resonance#$idx"] = $res;
                $replacements["p_score#$idx"] = $scr;
                $replacements["p_interactivity#$idx"] = $inter;
                $replacements["p_metadata#$idx"] = $meta;
                $replacements["p_grade#$idx"] = $grad;
                $replacements["p_reading_time#$idx"] = $time;
                $replacements["p_words#$idx"] = $words;

                if ($idx === 1) {
                    $replacements["p_url"] = $url;
                    $replacements["p_issues"] = $issCount;
                    $replacements["p_resonance"] = $res;
                    $replacements["p_score"] = $scr;
                    $replacements["p_interactivity"] = $inter;
                    $replacements["p_metadata"] = $meta;
                    $replacements["p_grade"] = $grad;
                    $replacements["p_reading_time"] = $time;
                    $replacements["p_words"] = $words;
                }
            }
        }

        if ($type === 'page' && !empty($data['pages'])) {
            foreach ($data['pages'] as $pIdx => $pg) {
                $idx = $pIdx + 1;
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
                    $this->logger->debug("Cloning " . count($paIssues) . " issues for page $idx");
                    // We must find the PI_BLOCK structure within this specific page's XML segment
                    // Since we've already indexed the page tags, we look for PI_BLOCK#idx
                    $xml = $this->fastCloneBlock($xml, "PI_BLOCK#$idx", count($paIssues), "#");
                    
                    foreach ($paIssues as $iIdx => $iss) {
                        $suf = "#$idx#" . ($iIdx + 1);
                        $replacements["pi_message$suf"] = $iss['message'] ?? ($iss['pi_message'] ?? 'N/A');
                        $replacements["pe_label$suf"] = $iss['pe_label'];
                        $replacements["pi_count$suf"] = $iss['count'] ?? 1;
                        $replacements["pi_remediation$suf"] = $iss['remediation'] ?? 'N/A';
                    }
                }

                // --- NEW: Page-Level Brand Values Block ---
                if (!empty($pg['brand_values'])) {
                    $this->logger->debug("Cloning " . count($pg['brand_values']) . " brand values for page $idx");
                    $xml = $this->fastCloneBlock($xml, "PV_BLOCK#$idx", count($pg['brand_values']), "#");
                    foreach ($pg['brand_values'] as $vIdx => $val) {
                        $suf = "#$idx#" . ($vIdx + 1);
                        $replacements["pv_name$suf"] = $val['pv_name'] ?? 'N/A';
                        $replacements["pv_score$suf"] = $val['pv_score'] ?? '0%';
                        $replacements["pv_core$suf"] = $val['pv_core'] ?? 'None';
                        $replacements["pv_expanded$suf"] = $val['pv_expanded'] ?? 'None';
                    }
                }
            }
        }

        // --- PHASE 5: THE GREAT REPLACEMENT ---
        $this->logger->info("Performing massive variable injection (" . count($replacements) . " variables)...");
        $xml = $this->fastSetValues($xml, $replacements);

        if ($xml) {
            $this->setTemplateXml($template, $xml);
        }

        $this->logger->info("Saving final document to $outputPath...");
        $template->saveAs($outputPath);
        
        // Final sanity check on replacements
        $this->logger->info("ULTRA Render Complete! Final variable count: " . count($replacements));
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
        // Safe join: only join text tags that are immediately adjacent or separated by run tags
        $xml = preg_replace('/<\/w:t><\/w:r><w:r><w:t>/', '', $xml);
        $xml = preg_replace('/<\/w:t><w:t>/', '', $xml);
        
        // Final pass: ensure ${tag} is clean and greedy
        return preg_replace_callback('/\$\{[^}]+\}+/s', function($m) {
            $inner = trim(strip_tags($m[0]), '${} ');
            return '${' . $inner . '}';
        }, $xml);
    }

    private function fastCloneBlock($xml, $blockName, $count, $sufPrefix = '#') {
        $pattern = '/\$\{'.$blockName.'\}(.*?)\$\{\/'.$blockName.'\}/s';
        if (preg_match($pattern, $xml, $matches)) {
            if ($count <= 0) {
                // Remove the block and its content entirely
                return str_replace($matches[0], '', $xml);
            }
            $blockXml = $matches[1];
            $clones = '';
            for ($i = 1; $i <= $count; $i++) {
                $newBlock = $blockXml;
                // Add indexing to all placeholders inside this block copy
                $newBlock = preg_replace_callback('/\$\{[^}]+\}/', function($m) use ($i, $sufPrefix) {
                    $baseTag = strip_tags($m[0]);
                    $baseTag = trim($baseTag, '${} ');
                    // Don't suffix if it already has a suffix of our type (avoid recursion bugs if any)
                    if (strpos($baseTag, $sufPrefix . $i) !== false) return $m[0];
                    return '${' . $baseTag . $sufPrefix . $i . '}';
                }, $newBlock);
                $clones .= $newBlock;
            }
            return str_replace($matches[0], $clones, $xml);
        }
        return $xml;
    }

    private function smartCloneRow($xml, $anchorTag, $count) {
        if ($count <= 1) return $xml;
        // Find the <tr> containing the anchor tag
        $pattern = '/<w:tr(?:(?!<w:tr).)*?\$\{' . preg_quote($anchorTag) . '\}.*?<\/w:tr>/s';
        if (preg_match($pattern, $xml, $matches)) {
            $rowXml = $matches[0];
            $clones = '';
            for ($i = 1; $i <= $count; $i++) {
                $newRow = $rowXml;
                // Suffix ALL tags in this row to ensure they match replacement keys
                $newRow = preg_replace_callback('/\$\{[^}]+\}/', function($m) use ($i) {
                    $tag = trim(strip_tags($m[0]), '${} ');
                    if (strpos($tag, '#') !== false) return $m[0];
                    return '${' . $tag . '#' . $i . '}';
                }, $newRow);
                $clones .= $newRow;
            }
            // Safe replacement without preg_replace to avoid PCRE limits on large XML strings
            $pos = strpos($xml, $rowXml);
            if ($pos !== false) {
                return substr_replace($xml, $clones, $pos, strlen($rowXml));
            }
        }
        return $xml;
    }

    private function fastSetValues($xml, $replacements) {
        $stats = ['found' => 0, 'replaced' => 0, 'missing' => []];
        // Match tag and ANY number of closing braces (brace-greedy)
        $result = preg_replace_callback('/\$\{[^}]+\}+/', function($m) use ($replacements, &$stats) {
            $stats['found']++;
            $fullMatch = $m[0];
            $tag = trim(strip_tags($fullMatch), '${} ');
            $tag = preg_replace('/\s+/', '', $tag);
            
            if (isset($replacements[$tag])) {
                $stats['replaced']++;
                return htmlspecialchars((string)$replacements[$tag]);
            }
            $stats['missing'][] = $tag;
            return $fullMatch;
        }, $xml);

        $missingKeys = array_unique($stats['missing']);
        $this->logger->info("Replacement Stats: Found {$stats['found']}, Replaced {$stats['replaced']}. Missing (" . count($missingKeys) . "): " . implode(', ', array_slice($missingKeys, 0, 10)));
        
        return $result ?? $xml;
    }
}
