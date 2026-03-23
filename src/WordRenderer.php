<?php
namespace App;

use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\TemplateProcessor;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\Element\Table;

class WordRenderer {
    private $phpWord;
    /** @var Logger */
    private $logger;

    public function __construct() {
        Settings::setOutputEscapingEnabled(true);
        $this->phpWord = new PhpWord();
        $this->logger = new Logger('render.log');
        
        // Define some global styles
        $this->phpWord->addTitleStyle(1, ['size' => 20, 'bold' => true, 'color' => '333333']);
        $this->phpWord->addTitleStyle(2, ['size' => 16, 'bold' => true, 'color' => '666666']);
        $this->phpWord->addParagraphStyle('Normal', ['spaceAfter' => 120]);
    }

    /**
     * Render a DOCX report based on type and data.
     */
    public function render(string $type, array $data, string $outputPath): void {
        $this->logger->info("Starting render for $type to $outputPath");
        
        error_reporting(E_ALL);
        ini_set('display_errors', '1');
        ini_set('pcre.backtrack_limit', '5000000');

        $templatePath = __DIR__ . "/../templates/report_{$type}.docx";
        
        if (!file_exists($templatePath)) {
            $this->logger->error("Template missing: $templatePath");
            throw new \Exception("Template file not found: report_{$type}.docx");
        }

        $this->logger->debug("Loading template");
        $template = new TemplateProcessor($templatePath);
        // $template->setUpdateFields(true); // Disable for now to test stability

        // --- PHASE 1: PRE-CALCULATE ALL DATA AND INDEXED REPLACEMENTS ---
        $metaValues = [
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
        ];

        $this->logger->info("Starting Phase 2: Top-level cloning");
        // --- PHASE 2: CLONE TOP-LEVEL BLOCKS ---
        if ($type === 'overview' && !empty($data['engines'])) {
            try { $template->cloneBlock('ENGINE_BLOCK', count($data['engines']), true, false); } catch (\Exception $e) {}
        }
        if ($type === 'page' && !empty($data['pages'])) {
            try { $template->cloneBlock('PAGE_BLOCK', count($data['pages']), true, false); } catch (\Exception $e) {}
        }

        $this->logger->info("Starting Phase 3: Global row cloning");
        // --- PHASE 3: CLONE NESTED BLOCKS AND ROWS ---
        $deferredValues = [];

        // Engine Summary (Single Table)
        if (!empty($data['engines'])) {
            $eVals = [];
            foreach ($data['engines'] as $e) {
                $eVals[] = [
                    'e_label' => $e['engine_label'] ?? 'N/A',
                    'e_unique' => $e['e_unique'] ?? 0,
                    'e_total' => $e['e_total'] ?? 0,
                    'e_score' => ($e['e_score'] ?? 0) . '%'
                ];
            }
            try { $template->cloneRowAndSetValues('e_label', $eVals); } catch (\Exception $e) {}
        }

        // Page List (Single Table)
        if (!empty($data['pages'])) {
            $pVals = [];
            foreach ($data['pages'] as $p) {
                $pVals[] = ['p_url' => $p['url'], 'p_issues' => $p['issue_count'] ?? 0, 'p_resonance' => ($p['resonance_score'] ?? 0) . '%'];
            }
            try { $template->cloneRowAndSetValues('p_url', $pVals); } catch (\Exception $e) {}
        }

        $this->logger->info("Starting Phase 4: Detailed nested cloning");
        // --- PHASE 4: DETAILED NESTED CLONING ---
        if ($type === 'overview' && !empty($data['engines'])) {
            $eIdx = 1;
            foreach ($data['engines'] as $en) {
                $this->logger->debug("Processing Engine #$eIdx: " . $en['engine_name']);
                $deferredValues["engine_name#{$eIdx}"] = $en['engine_name'];
                if (!empty($en['issues'])) {
                    $this->logger->debug("Cloning " . count($en['issues']) . " issues for engine #$eIdx");
                    // Try Row Cloning first (Most stable)
                    try {
                        $issueRows = [];
                        foreach ($en['issues'] as $iss) {
                            $issueRows[] = [
                                "ei_message#{$eIdx}" => $iss['message'],
                                "ei_code#{$eIdx}"    => $iss['code'],
                                "ei_remediation#{$eIdx}" => $iss['remediation'] ?? 'N/A'
                            ];
                        }
                        $template->cloneRowAndSetValues("ei_message#{$eIdx}", $issueRows);
                    } catch (\Exception $e) {
                        $this->logger->debug("Row clone failed for engine #$eIdx, attempting block fallback");
                        // Fallback to Block Cloning
                        try {
                            $template->cloneBlock("EI_BLOCK#{$eIdx}", count($en['issues']), true, false);
                            foreach ($en['issues'] as $iIdx => $iss) {
                                $deferredValues["ei_message#{$eIdx}#" . ($iIdx+1)] = $iss['message'];
                                $deferredValues["ei_code#{$eIdx}#" . ($iIdx+1)] = $iss['code'];
                                $deferredValues["ei_remediation#{$eIdx}#" . ($iIdx+1)] = $iss['remediation'] ?? 'N/A';
                            }
                        } catch (\Exception $e2) {
                            $this->logger->debug("Block clone also failed for engine #$eIdx");
                        }
                    }
                }
                $eIdx++;
            }
        }

        if ($type === 'page' && !empty($data['pages'])) {
            $pIdx = 1;
            foreach ($data['pages'] as $pg) {
                $this->logger->debug("Processing Page #$pIdx: " . $pg['url']);
                $deferredValues["p_url#{$pIdx}"] = $pg['url'];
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
                    $this->logger->debug("Cloning " . count($paIssues) . " issues for page #$pIdx");
                    // Try Row Cloning
                    try {
                        $issueRows = [];
                        foreach ($paIssues as $iss) {
                            $issueRows[] = [
                                "pi_message#{$pIdx}" => $iss['message'] ?? $iss['pi_message'],
                                "pe_label#{$pIdx}"   => $iss['pe_label'],
                                "pi_count#{$pIdx}"   => $iss['count'] ?? 1,
                                "pi_remediation#{$pIdx}" => $iss['remediation'] ?? 'N/A'
                            ];
                        }
                        $template->cloneRowAndSetValues("pi_message#{$pIdx}", $issueRows);
                    } catch (\Exception $e) {
                        $this->logger->debug("Row clone failed for page #$pIdx, attempting block fallback");
                        // Fallback to Block Cloning
                        try {
                            $template->cloneBlock("PI_BLOCK#{$pIdx}", count($paIssues), true, false);
                            foreach ($paIssues as $iIdx => $iss) {
                                $suf = "#{$pIdx}#" . ($iIdx+1);
                                $deferredValues["pe_label{$suf}"] = $iss['pe_label'];
                                $deferredValues["pi_message{$suf}"] = $iss['message'] ?? $iss['pi_message'];
                                $deferredValues["pi_count{$suf}"] = $iss['count'] ?? 1;
                                $deferredValues["pi_remediation{$suf}"] = $iss['remediation'] ?? 'N/A';
                            }
                        } catch (\Exception $e2) {
                            $this->logger->debug("Block clone also failed for page #$pIdx");
                        }
                    }
                }
                $pIdx++;
            }
        }

        $this->logger->info("Starting Phase 5: Final replacement");
        // --- PHASE 5: SINGLE FINAL MASSIVE REPLACEMENT ---
        try {
            $template->setValues(array_merge($metaValues, $deferredValues));
            $this->logger->info("Saving to $outputPath");
            $template->saveAs($outputPath);
            $this->logger->info("Render Complete!");
        } catch (\Exception $e) {
            $this->logger->error("FATAL ERROR: " . $e->getMessage());
            throw $e;
        }
    }
}
