<?php
/**
 * @file TemplateRenderer.php
 * @description Lightweight template engine supporting loops, conditionals, and variables.
 * 
 * @package FourCore\Core
 * @author  FourCore
 */

namespace App;

/**
 * Basic Template Engine
 */
class TemplateRenderer {
    /** @var string Base directory for templates. */
    private $templatePath;

    /**
     * Renderer constructor.
     * 
     * @param string $templatePath Root directory for template files.
     */
    public function __construct($templatePath) {
        $this->templatePath = $templatePath;
    }

    /**
     * Render a template file with provided data.
     * 
     * @param string $filename Template filename relative to root.
     * @param array $data Associative array of variables for the template.
     * @return string Final rendered content.
     * @throws \Exception If template file is missing.
     */
    public function render($filename, $data = []) {
        $path = $this->templatePath . '/' . $filename;
        if (!file_exists($path)) {
            throw new \Exception("Template not found: $filename");
        }

        $content = file_get_contents($path);

        // 1. Handle Loops: {{#foreach items}} ... {{/foreach}}
        // Regex to find blocks. Note: Simple implementation, doesn't support nested loops.
        $content = preg_replace_callback('/\{\{#foreach\s+(\w+)\}\}(.*?)\{\{\/foreach\}\}/s', function($matches) use ($data) {
            $key = $matches[1];
            $block = $matches[2];
            $output = '';

            if (isset($data[$key]) && is_array($data[$key])) {
                foreach ($data[$key] as $item) {
                    $itemOutput = $block;
                    // Replace simple variables within the loop
                    foreach ($item as $k => $v) {
                        if (is_scalar($v)) {
                            $itemOutput = str_replace('{{' . $k . '}}', (string)$v, $itemOutput);
                        }
                    }
                    $output .= $itemOutput;
                }
            }
            return $output;
        }, $content);

        // 2. Handle Conditionals: {{#if variable}} ... {{/if}}
        $content = preg_replace_callback('/\{\{#if\s+(\w+)\}\}(.*?)\{\{\/if\}\}/s', function($matches) use ($data) {
            $key = $matches[1];
            $block = $matches[2];
            // Check if variable exists and is truthy (not empty array, not false, etc)
            if (!empty($data[$key])) {
                return $block;
            }
            return '';
        }, $content);

        // 3. Handle Simple Variables: {{variable}}
        foreach ($data as $key => $value) {
            if (!is_array($value)) {
                $content = str_replace('{{' . $key . '}}', $value, $content);
            }
        }

        return $content;
    }
}
