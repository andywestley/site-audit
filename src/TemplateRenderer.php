<?php
/**
 * @file TemplateRenderer.php
 * @description Lightweight template engine supporting loops, conditionals, and variables.
 * 
 * @package Site Audit\Core
 * @author  Site Audit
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
        return $this->renderString($content, $data);
    }

    /**
     * Internal recursive renderer for strings.
     */
    private function renderString($content, $data) {
        // 1. Handle Loops: {{#foreach items}} ... {{/foreach}}
        // Using balanced matching for loops as they are most likely to nest
        while (($startPos = strpos($content, '{{#foreach')) !== false) {
            $tagEnd = strpos($content, '}}', $startPos);
            if ($tagEnd === false) break;
            $header = substr($content, $startPos, $tagEnd + 2 - $startPos);
            $key = trim(substr($header, 10, -2));
            
            $match = $this->findBalancedTag($content, $startPos, '{{#foreach', '{{/foreach}}');
            if (!$match) break;
            
            $block = $match['block'];
            $fullTag = $match['full'];
            
            $output = '';
            if (isset($data[$key]) && is_array($data[$key])) {
                foreach ($data[$key] as $item) {
                    $output .= $this->renderString($block, array_merge($data, $item));
                }
            }
            $content = substr_replace($content, $output, $startPos, strlen($fullTag));
        }

        // 2. Handle Conditionals: {{#if ...}} ... {{/if}}
        // We use non-greedy regex here as we don't have nested IFs in the current templates
        $content = preg_replace_callback('/\{\{#if\s+(\w+)\}\}(.*?)\{\{\/if\}\}/s', function($matches) use ($data) {
            $key = $matches[1];
            $block = $matches[2];
            if (!empty($data[$key])) {
                return $this->renderString($block, $data);
            }
            return '';
        }, $content);

        // 3. Handle Inverse Conditionals: {{^...}} ... {{/if}}
        $content = preg_replace_callback('/\{\{\^(\w+)\}\}(.*?)\{\{\/if\}\}/s', function($matches) use ($data) {
            $key = $matches[1];
            $block = $matches[2];
            if (empty($data[$key])) {
                return $this->renderString($block, $data);
            }
            return '';
        }, $content);

        // 4. Handle Raw Variables: {{{variable}}}
        foreach ($data as $key => $value) {
            if (is_scalar($value)) {
                $content = str_replace('{{{' . $key . '}}}', (string)$value, $content);
            }
        }

        // 5. Handle Simple Variables: {{variable}}
        foreach ($data as $key => $value) {
            if (is_scalar($value)) {
                $content = str_replace('{{' . $key . '}}', (string)$value, $content);
            }
        }

        return $content;
    }

    /**
     * Finds a balanced tag block (optimized for foreach).
     */
    private function findBalancedTag($content, $startPos, $openTag, $closeTag) {
        $depth = 1;
        $headerEnd = strpos($content, '}}', $startPos);
        if ($headerEnd === false) return null;
        
        $currentPos = $headerEnd + 2;
        while ($depth > 0) {
            $nextOpen = strpos($content, $openTag, $currentPos);
            $nextClose = strpos($content, $closeTag, $currentPos);
            
            if ($nextClose === false) return null;
            
            if ($nextOpen !== false && $nextOpen < $nextClose) {
                $depth++;
                $currentPos = $nextOpen + strlen($openTag);
            } else {
                $depth--;
                if ($depth === 0) {
                    return [
                        'block' => substr($content, $headerEnd + 2, $nextClose - ($headerEnd + 2)),
                        'full' => substr($content, $startPos, $nextClose + strlen($closeTag) - $startPos)
                    ];
                }
                $currentPos = $nextClose + strlen($closeTag);
            }
        }
        return null;
    }
}
