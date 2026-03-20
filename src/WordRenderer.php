<?php
/**
 * @file WordRenderer.php
 * @description Service to generate native DOCX reports using PHPWord.
 */

namespace App;

use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\Shared\Converter;
use PhpOffice\PhpWord\Style\Table;

class WordRenderer {
    private $phpWord;

    public function __construct() {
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
        $section = $this->phpWord->addSection();

        // Footer with Page Numbers
        $footer = $section->addFooter();
        $footer->addPreserveText('Page {PAGE} of {NUMPAGES}', null, ['alignment' => 'center']);

        // Title
        $section->addTitle($data['site_name'] . " - Audit Report", 1);
        $section->addText("Generated on: " . $data['date']);
        $section->addText("Audit Target: " . $data['audit_target']);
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

    private function renderOverview($section, $data) {
        $section->addTitle("Executive Summary", 2);
        
        $table = $section->addTable(['borderSize' => 6, 'borderColor' => '999999', 'cellMargin' => 80]);
        $table->addRow();
        $table->addCell(4000)->addText("Health Score", ['bold' => true]);
        $table->addCell(4000)->addText($data['health_score'] . "/100");
        
        $table->addRow();
        $table->addCell(4000)->addText("Total Issues", ['bold' => true]);
        $table->addCell(4000)->addText($data['total_issues']);

        $table->addRow();
        $table->addCell(4000)->addText("Pages Scanned", ['bold' => true]);
        $table->addCell(4000)->addText($data['pages_scanned']);

        $section->addTextBreak(1);
        $section->addTitle("WCAG Compliance Breakdown", 3);
        $section->addText("Level A: " . $data['count_a']);
        $section->addText("Level AA: " . $data['count_aa']);
        $section->addText("Level AAA: " . $data['count_aaa']);

        $section->addPageBreak();
        $section->addTitle("Page Inventory", 2);
        
        $table = $section->addTable(['borderSize' => 6, 'borderColor' => '999999', 'cellMargin' => 40]);
        $table->addRow();
        $table->addCell(5000, ['bgColor' => 'f8f9fa'])->addText("URL", ['bold' => true]);
        $table->addCell(2000, ['bgColor' => 'f8f9fa'])->addText("Total Issues", ['bold' => true]);
        $table->addCell(2000, ['bgColor' => 'f8f9fa'])->addText("Resonance", ['bold' => true]);

        foreach ($data['pages'] as $p) {
            $table->addRow();
            $table->addCell(5000)->addText($p['url']);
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
