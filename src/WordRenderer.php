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
        
        // NATIVE CLONE: Engine Summary (Usually a small table, native is safer for tables)
        if (!empty($data['engine_summary'])) {
            $eCount = count($data['engine_summary']);
            if ($eCount > 0) {
                $mainXml = $this->getTemplateXml($template);
                if (strpos($mainXml, '${ENGINE_BLOCK}') !== false) {
                    // If they have the block, use my fast cloner later in Phase 4
                } else {
                    $this->logger->info("Using native cloneRow for e_label ($eCount clones)");
                    try {
                        $template->cloneRow('e_label', $eCount);
                    } catch (\Throwable $t) {
                        $this->logger->error("Native cloneRow failed: " . $t->getMessage());
                    }
                }
            }
        }

        $xml = $this->getTemplateXml($template);
        if (!empty($data['engine_summary']) && strpos($xml, '${ENGINE_BLOCK}') !== false) {
            $xml = $this->fastCloneBlock($xml, 'ENGINE_BLOCK', count($data['engine_summary']));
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
            if (!empty($data['journeys'])) {
                $xml = $this->fastCloneBlock($xml, 'JOURNEY_BLOCK', count($data['journeys']));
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
                        $replacements["pi_remediation$suf"] = $iss['pi_remediation'] ?? ($iss['remediation'] ?? 'N/A');
                        $replacements["pi_impact$suf"] = $iss['pi_impact'] ?? 'N/A';
                        $replacements["pi_references$suf"] = $iss['pi_references'] ?? 'None';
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
        if ($type === 'engine' && !empty($data['engines'])) {
            $xml = $this->fastCloneBlock($xml, "ENGINE_BLOCK", count($data['engines']), "#");
            foreach ($data['engines'] as $eIdx => $en) {
                $eIdx1 = $eIdx + 1;
                $replacements["engine_name#$eIdx1"] = $en['engine_name'] ?? 'N/A';
                
                if (!empty($en['issues'])) {
                    $xml = $this->fastCloneBlock($xml, "EI_BLOCK#$eIdx1", count($en['issues']), "#");
                    foreach ($en['issues'] as $iIdx => $iss) {
                        $iIdx1 = $iIdx + 1;
                        $suf = "#$eIdx1#$iIdx1";
                        $replacements["ei_label$suf"] = $iss['ei_label'] ?? 'N/A';
                        $replacements["ei_category$suf"] = $iss['ei_category'] ?? 'N/A';
                        $replacements["ei_description$suf"] = $iss['ei_description'] ?? 'N/A';
                        $replacements["ei_impact$suf"] = $iss['ei_impact'] ?? 'N/A';
                        $replacements["ei_solution$suf"] = $iss['ei_solution'] ?? ($iss['solution'] ?? 'N/A');
                        $replacements["ei_remediation$suf"] = $replacements["ei_solution$suf"]; // Alias
                        $replacements["ei_references$suf"] = $iss['ei_references'] ?? 'None';
                        
                        // Support dynamic limit syntax: ${EIP_BLOCK:X}
                        $eipBlockName = "EIP_BLOCK";
                        $eipLimit = null;
                        if (preg_match('/\$\{EIP_BLOCK:(\d+)(#[0-9#]+)?\}/', $xml, $limitMatches)) {
                            $eipLimit = (int)$limitMatches[1];
                            $eipSuffix = $limitMatches[2] ?? "";
                            $eipBlockName = "EIP_BLOCK:$eipLimit" . $eipSuffix;
                        }

                        if (!empty($iss['ei_pages'])) {
                            // The EIP_BLOCK target needs to be the indexed version (e.g. EIP_BLOCK:20#1)
                            // But fastCloneBlock expects ONLY the base name or EIP_BLOCK:20.
                            // Wait, if it's already indexed, I'll pass that exact indexed block name.
                            $xml = $this->fastCloneBlock($xml, $eipBlockName, count($iss['ei_pages']), "#", $eipLimit);
                            foreach ($iss['ei_pages'] as $pIdx => $p) {
                                $pIdx1 = $pIdx + 1;
                                $pSuf = "$suf#$pIdx1";
                                $replacements["eip_path$pSuf"] = $p['eip_path'] ?? 'N/A';
                                $replacements["eip_count$pSuf"] = $p['eip_count'] ?? 0;
                            }
                        }
                    }
                }
            }
        }
        if ($type === 'page' && !empty($data['journeys'])) {
            foreach ($data['journeys'] as $jIdx => $j) {
                $idx = $jIdx + 1;
                $replacements["j_url#$idx"] = $j['j_url'] ?? 'N/A';
                $replacements["j_name#$idx"] = $j['j_name'] ?? 'N/A';
                $replacements["j_issues#$idx"] = $j['p_issues'] ?? 0;
                $replacements["j_score#$idx"] = ($j['p_score'] ?? 0) . '%';
                
                $jiIssues = [];
                if (!empty($j['engines'])) {
                    foreach ($j['engines'] as $eg) {
                        foreach ($eg['issues'] as $i) {
                            $i['je_label'] = $eg['engine_label'] ?? ($eg['engine_name'] ?? 'Scanner');
                            $jiIssues[] = $i;
                        }
                    }
                }
                if (!empty($jiIssues)) {
                    // Note: JI_BLOCK suffix uses #pageIdx so it's JI_BLOCK#1, etc.
                    $xml = $this->fastCloneBlock($xml, "JI_BLOCK#$idx", count($jiIssues), "#");
                    foreach ($jiIssues as $iIdx => $iss) {
                        $suf = "#$idx#" . ($iIdx + 1);
                        $replacements["ji_message$suf"] = $iss['message'] ?? ($iss['pi_message'] ?? 'N/A');
                        $replacements["je_label$suf"] = $iss['je_label'];
                        $replacements["ji_count$suf"] = $iss['count'] ?? 1;
                        $replacements["ji_remediation$suf"] = $iss['pi_remediation'] ?? ($iss['remediation'] ?? 'N/A');
                        $replacements["ji_impact$suf"] = $iss['pi_impact'] ?? ($iss['impact'] ?? 'N/A');
                        $replacements["ji_references$suf"] = $iss['pi_references'] ?? ($iss['references'] ?? 'None');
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

        // --- PHASE 6: FORCE TOC UPDATE ON OPEN ---
        $this->logger->info("Injecting field update settings into ZIP...");
        $zip = new \ZipArchive();
        if ($zip->open($outputPath) === true) {
            $settingsXml = $zip->getFromName('word/settings.xml');
            if ($settingsXml) {
                if (strpos($settingsXml, '<w:updateFields') === false) {
                    $settingsXml = str_replace('</w:settings>', '<w:updateFields w:val="true"/></w:settings>', $settingsXml);
                } else {
                    $settingsXml = preg_replace('/<w:updateFields [^>]*\/>/', '<w:updateFields w:val="true"/>', $settingsXml);
                }
                $zip->addFromString('word/settings.xml', $settingsXml);
            }
            $zip->close();
        }
        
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
        // Safe join: handle run tags even if they have attributes (RSIDs, etc.)
        $xml = preg_replace('/<\/w:t><\/w:r><w:r[^>]*><w:t>/', '', $xml);
        $xml = preg_replace('/<\/w:t><w:t>/', '', $xml);
        
        // Final pass: ensure ${tag} is clean and greedy
        return preg_replace_callback('/\$\{[^}]+\}+/s', function($m) {
            $inner = trim(strip_tags($m[0]), '${} ');
            return '${' . $inner . '}';
        }, $xml);
    }

    /**
     * Clones a text block in the XML.
     * V1.3: Added limit support and smart 'Row Expansion' to prevent header repeating.
     */
    private function fastCloneBlock($xml, $blockName, $count, $suffixChar = '#', $limit = null)
    {
        // Parse actual block name (strip limit if present for regex)
        $cleanBlockName = $blockName;
        if (strpos($blockName, ':') !== false) {
            $parts = explode(':', $blockName);
            $cleanBlockName = $parts[0];
            $limit = (int)$parts[1];
        }

        if ($limit !== null) {
            $count = min($count, $limit);
        }

        $startPlaceholder = "\${" . $blockName . "}";
        $endPlaceholder = "\${/" . $blockName . "}";

        if ($count <= 0) {
            // Remove block including markers
            $startPos = strpos($xml, $startPlaceholder);
            $endPos = strpos($xml, $endPlaceholder);
            if ($startPos === false || $endPos === false) return $xml;
            
            // Check for row expansion even on deletion to clean up empty rows
            $preContent = substr($xml, 0, $startPos);
            $trStart = strrpos($preContent, '<w:tr ');
            if ($trStart === false) $trStart = strrpos($preContent, '<w:tr>');
            
            $postContent = substr($xml, $endPos);
            $trEnd = strpos($postContent, '</w:tr>');
            
            if ($trStart !== false && $trEnd !== false) {
                $possibleRow = substr($xml, $trStart, (strlen($preContent) - $trStart) + $trEnd + 7);
                if (strpos($possibleRow, $startPlaceholder) !== false && strpos($possibleRow, $endPlaceholder) !== false) {
                    return substr($xml, 0, $trStart) . substr($xml, $trStart + strlen($possibleRow));
                }
            }
            return substr($xml, 0, $startPos) . substr($xml, $endPos + strlen($endPlaceholder));
        }

        $startPos = strpos($xml, $startPlaceholder);
        $endPos = strpos($xml, $endPlaceholder);

        if ($startPos === false || $endPos === false) return $xml;

        $contentStart = $startPos + strlen($startPlaceholder);
        $contentLen = $endPos - $contentStart;
        $blockContent = substr($xml, $contentStart, $contentLen);

        // --- ROW EXPANSION LOGIC ---
        $preContent = substr($xml, 0, $startPos);
        $trStart = strrpos($preContent, '<w:tr ');
        if ($trStart === false) $trStart = strrpos($preContent, '<w:tr>');
        
        $postContent = substr($xml, $endPos);
        $trEnd = strpos($postContent, '</w:tr>');

        $expanded = false;
        if ($trStart !== false && $trEnd !== false) {
            $possibleRow = substr($xml, $trStart, (strlen($preContent) - $trStart) + $trEnd + 7);
            if (strpos($possibleRow, $startPlaceholder) !== false && strpos($possibleRow, $endPlaceholder) !== false) {
                if (strpos($possibleRow, '</w:tbl>') === false) {
                    $blockContent = $possibleRow;
                    $startPos = $trStart;
                    $endPos = $trStart + strlen($possibleRow);
                    $blockContent = str_replace([$startPlaceholder, $endPlaceholder], '', $blockContent);
                    $expanded = true;
                }
            }
        }

        $clones = "";
        for ($i = 1; $i <= $count; $i++) {
            $clonedContent = $blockContent;
            $clonedContent = preg_replace_callback('/\$\{([a-z0-9_#:]+)\}/i', function($m) use ($suffixChar, $i) {
                return "\${" . $m[1] . $suffixChar . $i . "}";
            }, $clonedContent);
            $clones .= $clonedContent;
        }

        $prefix = substr($xml, 0, $startPos);
        $suffix = substr($xml, $expanded ? $endPos : $endPos + strlen($endPlaceholder));

        return $prefix . $clones . $suffix;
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
