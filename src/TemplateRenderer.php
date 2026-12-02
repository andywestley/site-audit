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
                // To prevent exponential memory bloat during nested loop rendering:
                // Only inherit scalar and non-list properties from parent scope, plus unsetting the active key
                $parentScope = [];
                foreach ($data as $k => $v) {
                    if ($k === $key) {
                        continue;
                    }
                    // If $v is a large numeric list (array of arrays), child loops do not need it
                    if (is_array($v) && isset($v[0]) && is_array($v[0])) {
                        continue;
                    }
                    $parentScope[$k] = $v;
                }
                foreach ($data[$key] as $item) {
                    $childData = is_array($item) ? array_merge($parentScope, $item) : $parentScope;
                    $output .= $this->renderString($block, $childData);
                }
            }
            $content = substr_replace($content, $output, $startPos, strlen($fullTag));
        }

        // 2. Handle Conditionals: {{#if ...}} ... {{/if}} and {{^...}} ... {{/if}}
        // Using balanced matching to fully support nested conditionals
        while (true) {
            if (!preg_match('/\{\{(?:#if\s+(\w+)|\^(\w+))\}\}/', $content, $matches, PREG_OFFSET_CAPTURE)) {
                break;
            }

            $startPos = $matches[0][1];
            $isInverse = !empty($matches[2][0]);
            $key = $isInverse ? $matches[2][0] : $matches[1][0];

            $match = $this->findBalancedConditional($content, $startPos);
            if (!$match) {
                break;
            }

            $block = $match['block'];
            $fullTag = $match['full'];

            $condition = $isInverse ? empty($data[$key]) : !empty($data[$key]);
            $output = $condition ? $this->renderString($block, $data) : '';

            $content = substr_replace($content, $output, $startPos, strlen($fullTag));
        }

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

    /**
     * Finds a balanced conditional block supporting nested {{#if}} and {{^...}} tags.
     */
    private function findBalancedConditional($content, $startPos) {
        $headerEnd = strpos($content, '}}', $startPos);
        if ($headerEnd === false) return null;

        $depth = 1;
        $currentPos = $headerEnd + 2;

        while ($depth > 0) {
            if (!preg_match('/(\{\{(?:#if\s+\w+|\^\w+)\}\})|(\{\{\/if\}\})/', $content, $m, PREG_OFFSET_CAPTURE, $currentPos)) {
                return null;
            }

            if (!empty($m[1][0])) {
                // Nested opening conditional
                $depth++;
                $currentPos = $m[0][1] + strlen($m[0][0]);
            } else {
                // Closing {{/if}}
                $depth--;
                if ($depth === 0) {
                    return [
                        'block' => substr($content, $headerEnd + 2, $m[0][1] - ($headerEnd + 2)),
                        'full' => substr($content, $startPos, ($m[0][1] + strlen('{{/if}}')) - $startPos)
                    ];
                }
                $currentPos = $m[0][1] + strlen('{{/if}}');
            }
        }
        return null;
    }
}
