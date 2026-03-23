<?php
/**
 * @file WordRenderer.php
 * @description Service to generate native DOCX reports using PHPWord.
 */

namespace App;

use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\TemplateProcessor;
use PhpOffice\PhpWord\Shared\Converter;
use PhpOffice\PhpWord\Style\Table;

class WordRenderer {
    private $phpWord;

    public function __construct() {
        \PhpOffice\PhpWord\Settings::setOutputEscapingEnabled(true);
        $this->phpWord = new PhpWord();
        
        // Define some global styles
        $this->phpWord->addTitleStyle(1, ['size' => 24, 'bold' => true, 'color' => '2c3e50']);
        $this->phpWord->addTitleStyle(2, ['size' => 18, 'bold' => true, 'color' => '34495e', 'marginTop' => 240]);
        $this->phpWord->addTitleStyle(3, ['size' => 14, 'bold' => true, 'color' => '2980b9', 'marginTop' => 120]);
        
        $this->phpWord->setDefaultFontName('Arial');
        $this->phpWord->setDefaultFontSize(11);
    }

    /**
     * Render a DOCX report based on type and data.
     */
    public function render(string $type, array $data, string $outputPath): void {
        $templatePath = __DIR__ . "/../templates/report_{$type}.docx";
        
        if (file_exists($templatePath)) {
            $this->renderViaTemplate($templatePath, $data, $outputPath);
            return;
        }

        // Fallback to programmatic rendering
        $section = $this->phpWord->addSection();

        // Footer with Page Numbers
        $footer = $section->addFooter();
        $footer->addPreserveText('Page {PAGE} of {NUMPAGES}', null, ['alignment' => 'center']);

        // Title
        $section->addTitle($data['site_name'] . " - Audit Report", 1);
        $section->addText("Generated on: " . ($data['date'] ?? date('Y-m-d')));
        $section->addText("Audit Target: " . ($data['audit_target'] ?? 'N/A'));
        $section->addTextBreak(2);

        // Table of Contents
        if ($type === 'engine' || $type === 'page') {
            $section->addTitle("Table of Contents", 2);
            $section->addTOC(['size' => 11]);
            $section->addPageBreak();
        }

        switch ($type) {
            case 'overview':
                $this->renderOverview($section, $data);
                break;
            case 'engine':
                $this->renderEngine($section, $data);
                break;
            case 'page':
                $this->renderPage($section, $data);
                break;
        }

        $objWriter = IOFactory::createWriter($this->phpWord, 'Word2007');
        $objWriter->save($outputPath);
    }

    /**
     * Render using a Word template (.docx) with placeholders.
     */
    private function renderViaTemplate(string $templatePath, array $data, string $outputPath): void {
        $template = new TemplateProcessor($templatePath);
        $availableVars = $template->getVariables();

        // Helper to safely set value
        $set = function($key, $val) use ($template, $availableVars) {
            if (in_array($key, $availableVars)) {
                $template->setValue($key, $val);
            }
        };

        // 1. Basic Site Metadata
        $set('site_name', $data['site_name'] ?? 'N/A');
        $set('site_url', $data['site_url'] ?? 'N/A');
        $set('date', $data['date'] ?? date('Y-m-d'));
        $set('audit_target', $data['audit_target'] ?? 'N/A');
        $set('health_score', ($data['health_score'] ?? 0) . '%');
        $set('status', $data['status'] ?? 'N/A');
        $set('total_issues', $data['total_issues'] ?? 0);
        $set('total_unique_issues', $data['total_unique_issues'] ?? 0);
        $set('pages_scanned', $data['pages_scanned'] ?? 0);

        // 2. WCAG Summaries
        $set('count_a', $data['count_a'] ?? 0);
        $set('count_aa', $data['count_aa'] ?? 0);
        $set('count_aaa', $data['count_aaa'] ?? 0);
        $set('unique_a', $data['unique_a'] ?? 0);
        $set('unique_aa', $data['unique_aa'] ?? 0);
        $set('unique_aaa', $data['unique_aaa'] ?? 0);

        // 3. WCAG Granular Tags
        $set('wcag22a_total', $data['wcag22a_total'] ?? 0);
        $set('wcag22aa_total', $data['wcag22aa_total'] ?? 0);
        $set('wcag22aaa_total', $data['wcag22aaa_total'] ?? 0);
        $set('wcag22a_unique', $data['wcag22a_unique'] ?? 0);
        $set('wcag22aa_unique', $data['wcag22aa_unique'] ?? 0);
        $set('wcag22aaa_unique', $data['wcag22aaa_unique'] ?? 0);

        // 4. WCAG 3.0 Preview
        $set('wcag3_avg_score', $data['wcag3_avg_score'] ?? 0);
        $set('wcag3_status', $data['wcag3_status'] ?? 'N/A');
        $set('wcag3_is_bronze', ($data['wcag3_is_bronze'] ?? false) ? 'Yes' : 'No');
        
        // Individual Categories
        $categories = ['vision', 'visual', 'hearing', 'motor', 'keyboard', 'cognitive', 'language'];
        foreach ($categories as $cat) {
            $set('wcag3_' . $cat, $data['wcag3_' . $cat] ?? 0);
        }

        // 5. Repeating Table: Top Priority Issues
        if (!empty($data['top_issues']) && in_array('i_message', $availableVars)) {
            $issueValues = [];
            foreach ($data['top_issues'] as $i) {
                $issueValues[] = [
                    'i_message' => $i['message'],
                    'i_code'    => $i['code'],
                    'i_level'   => $i['level'] ?? 'N/A',
                    'i_pages'   => $i['page_count'] ?? 0,
                    'i_total'   => $i['total_count'] ?? 0
                ];
            }
            try {
                $template->cloneRowAndSetValues('i_message', $issueValues);
            } catch (\Exception $e) {
                // Silently skip if template structure is broken for this row
            }
        }

        // 6. Repeating Table: Page Inventory
        if (!empty($data['pages']) && in_array('p_url', $availableVars)) {
            $pageValues = [];
            foreach ($data['pages'] as $p) {
                $pageValues[] = [
                    'p_url'       => $p['url'],
                    'p_issues'    => $p['total_count'] ?? 0,
                    'p_resonance' => ($p['resonance'] ?? 0) . '%'
                ];
            }
            try {
                $template->cloneRowAndSetValues('p_url', $pageValues);
            } catch (\Exception $e) {
                // Silently skip
            }
        }

        // 7. Repeating Table: Engine/Scan Quality Summary
        if (!empty($data['engine_summary']) && in_array('e_label', $availableVars)) {
            $engineValues = [];
            foreach ($data['engine_summary'] as $e) {
                $engineValues[] = [
                    'e_label'    => $e['e_label'],
                    'e_unique'   => $e['e_unique'] ?? 0,
                    'e_total'    => $e['e_total'] ?? 0,
                    'e_coverage' => $e['e_coverage'] ?? 'N/A',
                    'e_score'    => ($e['e_score'] ?? 0) . '%'
                ];
            }
            try {
                $template->cloneRowAndSetValues('e_label', $engineValues);
            } catch (\Exception $e) {
                // Silently skip
            }
        }

        // 8. Granular Engine Report (Nested)
        if (!empty($data['engines'])) {
            try {
                // cloneBlock throws an exception if the block is not found
                $template->cloneBlock('ENGINE_BLOCK', count($data['engines']), true, false);
                $eIdx = 1;
                foreach ($data['engines'] as $en) {
                    $template->setValue('engine_name#' . $eIdx, $en['engine_name']);
                    
                    // Nested Issues for this engine
                    if (!empty($en['issues'])) {
                        // Option A: Recursive Block Cloning (More flexible, e.g. for headings/lists)
                        try {
                            $template->cloneBlock("EI_BLOCK#{$eIdx}", count($en['issues']), true, false);
                            $iIdx = 1;
                            foreach ($en['issues'] as $iss) {
                                $template->setValue("ei_message#{$eIdx}#{$iIdx}", $iss['message']);
                                $template->setValue("ei_code#{$eIdx}#{$iIdx}", $iss['code']);
                                $template->setValue("ei_remediation#{$eIdx}#{$iIdx}", $iss['remediation'] ?? 'N/A');
                                $template->setValue("ei_page_count#{$eIdx}#{$iIdx}", $iss['page_count'] ?? 0);
                                $template->setValue("ei_total_instances#{$eIdx}#{$iIdx}", $iss['total_instances'] ?? 0);
                                $iIdx++;
                            }
                        } catch (\Exception $e) {
                            // Fallback to Option B: Row Cloning (Standard for tables)
                            $issueValues = [];
                            foreach ($en['issues'] as $iss) {
                                $issueValues[] = [
                                    "ei_message#{$eIdx}"      => $iss['message'],
                                    "ei_code#{$eIdx}"         => $iss['code'],
                                    "ei_remediation#{$eIdx}"  => $iss['remediation'] ?? 'N/A',
                                    "ei_page_count#{$eIdx}"   => $iss['page_count'] ?? 0,
                                    "ei_total_instances#{$eIdx}" => $iss['total_instances'] ?? 0
                                ];
                            }
                            $template->cloneRowAndSetValues("ei_message#{$eIdx}", $issueValues);
                        }
                    }
                    $eIdx++;
                }
            } catch (\Exception $e) {
                // Silently skip if template doesn't have the block or structure is invalid
            }
        }

        // 9. Granular Page Report (Nested)
        if (!empty($data['pages'])) {
            try {
                $template->cloneBlock('PAGE_BLOCK', count($data['pages']), true, false);
                $pIdx = 1;
                foreach ($data['pages'] as $pg) {
                    $template->setValue('p_url#' . $pIdx, $pg['url']);
                    
                    // Nested Engines on this page
                    if (!empty($pg['engines'])) {
                        // Option A: Recursive Block Cloning (Page -> Issue)
                        try {
                            // Find total issues on this page to clone the block
                            $totalPageIssues = 0;
                            foreach ($pg['engines'] as $eg) { $totalPageIssues += count($eg['issues']); }
                            
                            if ($totalPageIssues > 0) {
                                $template->cloneBlock("PI_BLOCK#{$pIdx}", $totalPageIssues, true, false);
                                
                                $piIdx = 1;
                                foreach ($pg['engines'] as $eg) {
                                    foreach ($eg['issues'] as $iss) {
                                        $template->setValue("pe_label#{$pIdx}#{$piIdx}", $eg['engine_name']);
                                        $template->setValue("pi_message#{$pIdx}#{$piIdx}", $iss['message']);
                                        $template->setValue("pi_count#{$pIdx}#{$piIdx}", $iss['count'] ?? 0);
                                        $template->setValue("pi_code#{$pIdx}#{$piIdx}", $iss['code'] ?? 'N/A');
                                        $template->setValue("pi_wcag#{$pIdx}#{$piIdx}", $iss['wcag'] ?? 'N/A');
                                        $template->setValue("pi_remediation#{$pIdx}#{$piIdx}", $iss['remediation'] ?? 'N/A');
                                        $piIdx++;
                                    }
                                }
                            }
                        } catch (\Exception $e) {
                            // Fallback to Option B: Row Cloning
                            $paIssues = [];
                            foreach ($pg['engines'] as $eg) {
                                foreach ($eg['issues'] as $iss) {
                                    $paIssues[] = [
                                        "pe_label#{$pIdx}"       => $eg['engine_name'],
                                        "pi_message#{$pIdx}"     => $iss['message'],
                                        "pi_count#{$pIdx}"       => $iss['count'] ?? 0,
                                        "pi_code#{$pIdx}"        => $iss['code'] ?? 'N/A',
                                        "pi_wcag#{$pIdx}"        => $iss['wcag'] ?? 'N/A',
                                        "pi_remediation#{$pIdx}" => $iss['remediation'] ?? 'N/A'
                                    ];
                                }
                            }
                            if (!empty($paIssues)) {
                                $template->cloneRowAndSetValues("pi_message#{$pIdx}", $paIssues);
                            }
                        }
                    }
                    $pIdx++;
                }
            } catch (\Exception $e) {
                // Silently skip
            }
        }

        // Trigger Word to prompt for TOC update on open
        $template->setUpdateFields(true);

        $template->saveAs($outputPath);
    }

    private function renderOverview($section, $data) {
        $section->addTitle("Executive Summary", 2);
        
        // 1. Overall Score (Not in a table to avoid squashing)
        $section->addText("OVERALL ACCESSIBILITY SCORE", ['bold' => true, 'size' => 10, 'color' => '6c757d'], ['alignment' => 'center', 'spaceAfter' => 0]);
        
        $health = $data['health_score'] ?? 0;
        $scoreColor = 'dc3545'; // Red
        $status = "POOR";
        if ($health >= 90) { $scoreColor = '198754'; $status = "EXCELLENT"; }
        elseif ($health >= 70) { $scoreColor = 'ffc107'; $status = "FAIR"; }
        
        $section->addText($health . "%", ['size' => 72, 'bold' => true, 'color' => $scoreColor], ['alignment' => 'center', 'spaceAfter' => 0, 'spaceBefore' => 0]);
        $section->addText($status, ['size' => 24, 'bold' => true, 'color' => $scoreColor], ['alignment' => 'center', 'spaceAfter' => 240]);
        
        // 2. High-Level Metrics Table
        $section->addTitle("Key Metrics", 3);
        $table = $section->addTable(['alignment' => 'center', 'cellMargin' => 100, 'width' => 9000]);
        $table->addRow(400);
        $table->addCell(3000)->addText("Total Issues", ['bold' => true, 'color' => '6c757d'], ['alignment' => 'center']);
        $table->addCell(3000)->addText("Unique Issues", ['bold' => true, 'color' => '6c757d'], ['alignment' => 'center']);
        $table->addCell(3000)->addText("Pages Scanned", ['bold' => true, 'color' => '6c757d'], ['alignment' => 'center']);
        
        $table->addRow(800);
        $table->addCell(3000)->addText($data['total_issues'], ['size' => 28, 'bold' => true], ['alignment' => 'center']);
        $table->addCell(3000)->addText($data['total_unique_issues'] ?? 'N/A', ['size' => 28, 'bold' => true], ['alignment' => 'center']);
        $table->addCell(3000)->addText($data['pages_scanned'], ['size' => 28, 'bold' => true], ['alignment' => 'center']);
        
        $section->addTextBreak(1);

        // 3. WCAG Compliance Breakdown
        $section->addTitle("WCAG Compliance Breakdown", 3);
        $table = $section->addTable(['alignment' => 'center', 'width' => 9000]);
        $table->addRow(400);
        $table->addCell(3000, ['bgColor' => 'dc3545'])->addText("Level A", ['bold' => true, 'color' => 'ffffff'], ['alignment' => 'center']);
        $table->addCell(3000, ['bgColor' => 'ffc107'])->addText("Level AA", ['bold' => true], ['alignment' => 'center']);
        $table->addCell(3000, ['bgColor' => '20c997'])->addText("Level AAA", ['bold' => true, 'color' => 'ffffff'], ['alignment' => 'center']);
        
        $table->addRow(600);
        $table->addCell(3000, ['borderBottomSize' => 12])->addText($data['count_a'], ['size' => 22, 'bold' => true], ['alignment' => 'center']);
        $table->addCell(3000, ['borderBottomSize' => 12])->addText($data['count_aa'], ['size' => 22, 'bold' => true], ['alignment' => 'center']);
        $table->addCell(3000, ['borderBottomSize' => 12])->addText($data['count_aaa'], ['size' => 22, 'bold' => true], ['alignment' => 'center']);

        $section->addTextBreak(2);

        // 4. Top Priority Issues
        if (!empty($data['top_issues'])) {
            $section->addTitle("Top Priority Issues", 2);
            $section->addText("The following issues appear most frequently or affect the most pages.", ['italic' => true, 'color' => '666666']);
            $section->addTextBreak(1);
            
            $table = $section->addTable(['borderSize' => 6, 'borderColor' => 'dee2e6', 'cellMargin' => 80]);
            $table->addRow();
            $table->addCell(5000, ['bgColor' => 'f8f9fa'])->addText("Issue Description", ['bold' => true]);
            $table->addCell(1500, ['bgColor' => 'f8f9fa'])->addText("Level", ['bold' => true], ['alignment' => 'center']);
            $table->addCell(1500, ['bgColor' => 'f8f9fa'])->addText("Pages", ['bold' => true], ['alignment' => 'center']);
            $table->addCell(1500, ['bgColor' => 'f8f9fa'])->addText("Total", ['bold' => true], ['alignment' => 'center']);

            foreach ($data['top_issues'] as $i) {
                $table->addRow();
                $cell = $table->addCell(5000);
                $cell->addText($i['message'], ['bold' => true, 'size' => 10]);
                $cell->addText($i['code'], ['size' => 8, 'color' => '777777']);
                
                $table->addCell(1500)->addText($i['level'], null, ['alignment' => 'center']);
                $table->addCell(1500)->addText($i['page_count'], null, ['alignment' => 'center']);
                $table->addCell(1500)->addText($i['total_count'], null, ['alignment' => 'center']);
            }
        }

        // 5. Brand Values Analysis
        if (!empty($data['brand_values'])) {
            $section->addPageBreak();
            $section->addTitle("Brand Values Analysis", 2);
            $section->addText("Measurement of content resonance with core brand values.", ['italic' => true]);
            $section->addTextBreak(1);
            
            foreach ($data['brand_values'] as $bv) {
                $table = $section->addTable();
                $table->addRow();
                $table->addCell(6000)->addText($bv['name'], ['bold' => true, 'size' => 14]);
                $table->addCell(3000)->addText($bv['score'] . "% Resonance", ['bold' => true, 'size' => 14, 'color' => '2980b9'], ['alignment' => 'right']);
                
                $section->addText("Occurrences: " . $bv['occurrences'], ['size' => 9, 'color' => '666666']);
                if (!empty($bv['notes'])) {
                    $section->addText($bv['notes'], ['italic' => true, 'size' => 9, 'color' => '888888']);
                }
                $section->addTextBreak(1);
            }
        }

        // 6. Difficulty Breakdown
        if (isset($data['count_minor'])) {
            if (empty($data['brand_values'])) $section->addTextBreak(1);
            else $section->addPageBreak();
            
            $section->addTitle("Distribution by Difficulty", 2);
            $section->addText("Estimated effort required for remediation.", ['italic' => true]);
            $section->addTextBreak(1);
            
            $table = $section->addTable(['alignment' => 'center', 'cellMargin' => 80, 'width' => 9000]);
            $table->addRow(400);
            $table->addCell(3000, ['bgColor' => 'f8f9fa'])->addText("Minor", ['bold' => true], ['alignment' => 'center']);
            $table->addCell(3000, ['bgColor' => 'f8f9fa'])->addText("Moderate", ['bold' => true], ['alignment' => 'center']);
            $table->addCell(3000, ['bgColor' => 'f8f9fa'])->addText("Complex", ['bold' => true], ['alignment' => 'center']);
            
            $table->addRow(600);
            $table->addCell(3000)->addText($data['count_minor'], ['size' => 20], ['alignment' => 'center']);
            $table->addCell(3000)->addText($data['count_moderate'], ['size' => 20], ['alignment' => 'center']);
            $table->addCell(3000)->addText($data['count_complex'], ['size' => 20], ['alignment' => 'center']);
        }

        $section->addPageBreak();
        $section->addTitle("Page Inventory", 2);
        
        $table = $section->addTable(['borderSize' => 6, 'borderColor' => '999999', 'cellMargin' => 40]);
        $table->addRow();
        $table->addCell(5000, ['bgColor' => 'f8f9fa'])->addText("URL", ['bold' => true]);
        $table->addCell(2000, ['bgColor' => 'f8f9fa'])->addText("Total Issues", ['bold' => true]);
        $table->addCell(2000, ['bgColor' => 'f8f9fa'])->addText("Resonance", ['bold' => true]);

        foreach ($data['pages'] as $p) {
            $table->addRow();
            $table->addCell(5000)->addText($p['url'], ['size' => 9]);
            $table->addCell(2000)->addText($p['total_count']);
            $table->addCell(2000)->addText($p['resonance'] . "%");
        }
    }

    private function renderEngine($section, $data) {
        foreach ($data['engines'] as $engine) {
            $section->addTitle($engine['engine_name'], 2);
            
            if (empty($engine['issues'])) {
                $section->addText("No issues found for this engine.");
                continue;
            }

            foreach ($engine['issues'] as $issue) {
                $section->addTitle($issue['message'], 3);
                $section->addText("WCAG: " . $issue['code']);
                $section->addText("Remediation:", ['bold' => true]);
                $section->addText($issue['remediation']);
                
                $section->addText("Stats: Affected Pages: " . $issue['page_count'] . " | Total Instances: " . $issue['total_instances']);
                
                $section->addText("Top 10 Affected Pages:", ['bold' => true, 'italic' => true]);
                foreach ($issue['top_pages'] as $tp) {
                    $section->addListItem($tp['url'] . " (" . $tp['instances'] . ")");
                }
                $section->addTextBreak(1);
            }
        }
    }

    private function renderPage($section, $data) {
        foreach ($data['pages'] as $p) {
            $section->addTitle($p['url'], 2);
            
            foreach ($p['engines'] as $engine) {
                $section->addTitle($engine['engine_name'], 3);
                
                foreach ($engine['issues'] as $issue) {
                    $section->addText($issue['message'], ['bold' => true]);
                    $section->addText("Occurrences: " . $issue['count']);
                    $section->addText("Guidance: " . $issue['remediation'], ['italic' => true]);
                    $section->addTextBreak(1);
                }
            }
            $section->addPageBreak();
        }
    }
}
