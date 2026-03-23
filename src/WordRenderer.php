<?php
namespace App;

use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\TemplateProcessor;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\Element\Table;

class WordRenderer {
    private $phpWord;

    public function __construct() {
        Settings::setOutputEscapingEnabled(true);
        $this->phpWord = new PhpWord();
        
        // Define some global styles
        $this->phpWord->addTitleStyle(1, ['size' => 20, 'bold' => true, 'color' => '333333']);
        $this->phpWord->addTitleStyle(2, ['size' => 16, 'bold' => true, 'color' => '666666']);
        $this->phpWord->addParagraphStyle('Normal', ['spaceAfter' => 120]);
    }

    /**
     * Render a DOCX report based on type and data.
     */
    public function render(string $type, array $data, string $outputPath): void {
        error_reporting(E_ALL);
        ini_set('display_errors', '1');
        ini_set('pcre.backtrack_limit', '10000000');

        $templatePath = __DIR__ . "/../templates/report_{$type}.docx";
        
        if (!file_exists($templatePath)) {
            throw new \Exception("Template file not found: report_{$type}.docx");
        }

        $template = new TemplateProcessor($templatePath);
        $template->setUpdateFields(true); // Prompt to update TOC on open

        // 1. Basic Site Info
        $template->setValues([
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
            'wcag22a_total'   => $data['wcag22a_count'] ?? 0,
            'wcag22aa_total'  => $data['wcag22aa_count'] ?? 0,
            'wcag22aaa_total' => $data['wcag22aaa_count'] ?? 0,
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
        ]);

        // 2. High-Level Issues (Overview)
        if (!empty($data['high_level_issues'])) {
            $hliValues = [];
            foreach ($data['high_level_issues'] as $i) {
                $hliValues[] = [
                    'i_message' => $i['message'],
                    'i_code'    => $i['code'],
                    'i_level'   => $i['level'],
                    'i_pages'   => $i['page_count'],
                    'i_total'   => $i['total_instances']
                ];
            }
            try {
                $template->cloneRowAndSetValues('i_message', $hliValues);
            } catch (\Exception $e) { /* skip */ }
        }

        // 3. Page List
        if (!empty($data['pages'])) {
            $pageListValues = [];
            foreach ($data['pages'] as $p) {
                $pageListValues[] = [
                    'p_url'       => $p['url'],
                    'p_issues'    => $p['issue_count'] ?? 0,
                    'p_resonance' => ($p['resonance_score'] ?? 0) . '%'
                ];
            }
            try {
                $template->cloneRowAndSetValues('p_url', $pageListValues);
            } catch (\Exception $e) { /* skip */ }
        }

        // 4. Engine Summary
        if (!empty($data['engines'])) {
            $engineValues = [];
            foreach ($data['engines'] as $e) {
                $engineValues[] = [
                    'e_label'    => $e['engine_label'] ?? 'N/A',
                    'e_unique'   => $e['e_unique'] ?? 0,
                    'e_total'    => $e['e_total'] ?? 0,
                    'e_coverage' => $e['e_coverage'] ?? 'N/A',
                    'e_score'    => ($e['e_score'] ?? 0) . '%'
                ];
            }
            try {
                $template->cloneRowAndSetValues('e_label', $engineValues);
            } catch (\Exception $e) { /* skip */ }
        }

        // 5. Nested Engine Reports
        if (!empty($data['engines'])) {
            try {
                $template->cloneBlock('ENGINE_BLOCK', count($data['engines']), true, false);
                $eIdx = 1;
                foreach ($data['engines'] as $en) {
                    $template->setValue('engine_name#' . $eIdx, $en['engine_name']);
                    
                    if (!empty($en['issues'])) {
                        // Priority 1: Row Cloning (Most Stable)
                        try {
                            $issueValues = [];
                            foreach ($en['issues'] as $iss) {
                                $issueValues[] = [
                                    "ei_message#{$eIdx}"      => $iss['message'],
                                    "ei_code#{$eIdx}"         => $iss['code'],
                                    "ei_remediation#{$eIdx}"  => $iss['remediation'] ?? 'N/A'
                                ];
                            }
                            $template->cloneRowAndSetValues("ei_message#{$eIdx}", $issueValues);
                        } catch (\Exception $ex1) {
                            // Priority 2: Block Cloning
                            try {
                                $template->cloneBlock("EI_BLOCK#{$eIdx}", count($en['issues']), true, false);
                                $allEI = [];
                                foreach ($en['issues'] as $iIdx => $iss) {
                                    $allEI = array_merge($allEI, $this->mapEngineIssue($iss, "#{$eIdx}#" . ($iIdx+1)));
                                }
                                $template->setValues($allEI);
                            } catch (\Exception $ex2) { /* skip */ }
                        }
                    } else {
                        try { $template->deleteBlock("EI_BLOCK#{$eIdx}"); } catch (\Exception $del) {}
                    }
                    $eIdx++;
                }
            } catch (\Exception $e) { /* skip */ }
        }

        // 6. Nested Page Reports
        if (!empty($data['pages'])) {
            try {
                $template->cloneBlock('PAGE_BLOCK', count($data['pages']), true, false);
                $pIdx = 1;
                foreach ($data['pages'] as $pg) {
                    $template->setValue('p_url#' . $pIdx, $pg['url']);
                    
                    // Flatten issues for this page if they are nested under engines
                    $paIssues = [];
                    if (!empty($pg['engines'])) {
                        foreach ($pg['engines'] as $eg) {
                            foreach ($eg['issues'] as $i) {
                                $i['pe_label'] = $eg['engine_label'];
                                $paIssues[] = $i;
                            }
                        }
                    }

                    if (!empty($paIssues)) {
                        // Priority 1: Row Cloning (Stable)
                        try {
                            $issueValues = [];
                            foreach ($paIssues as $iss) {
                                $issueValues[] = [
                                    "pi_message#{$pIdx}"     => $iss['message'] ?? $iss['pi_message'],
                                    "pe_label#{$pIdx}"       => $iss['pe_label'],
                                    "pi_count#{$pIdx}"       => $iss['count'] ?? 1,
                                    "pi_remediation#{$pIdx}" => $iss['remediation'] ?? 'N/A'
                                ];
                            }
                            $template->cloneRowAndSetValues("pi_message#{$pIdx}", $issueValues);
                        } catch (\Exception $px1) {
                            // Priority 2: Block Cloning
                            try {
                                $template->cloneBlock("PI_BLOCK#{$pIdx}", count($paIssues), true, false);
                                $allPI = [];
                                foreach ($paIssues as $iIdx => $iss) {
                                    $allPI = array_merge($allPI, $this->mapIssue($iss, "#{$pIdx}#" . ($iIdx+1)));
                                }
                                $template->setValues($allPI);
                            } catch (\Exception $px2) { /* skip */ }
                        }
                    } else {
                        try { $template->deleteBlock("PI_BLOCK#{$pIdx}"); } catch (\Exception $del) {}
                    }
                    $pIdx++;
                }
            } catch (\Exception $e) { /* skip */ }
        }

        $template->saveAs($outputPath);
    }

    private function mapEngineIssue(array $i, string $suffix): array {
        return [
            'ei_message' . $suffix => $i['message'],
            'ei_code' . $suffix => $i['code'],
            'ei_remediation' . $suffix => $i['remediation'] ?? 'N/A'
        ];
    }

    private function mapIssue(array $i, string $suffix): array {
        return [
            'pe_label' . $suffix => $i['pe_label'] ?? 'Scanner',
            'pi_message' . $suffix => $i['message'] ?? $i['pi_message'] ?? 'N/A',
            'pi_count' . $suffix => $i['count'] ?? 1,
            'pi_remediation' . $suffix => $i['remediation'] ?? 'How to Fix: Visit the WCAG guidelines.'
        ];
    }
}
