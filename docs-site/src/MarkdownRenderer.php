<?php
namespace App\Docs;

class MarkdownRenderer
{
    /**
     * Convert markdown text to clean HTML.
     */
    public function render(string $markdown): string
    {
        // 1. Normalize line endings
        $text = str_replace(["\r\n", "\r"], "\n", $markdown);

        // 2. Fenced Code Blocks (protect from other markdown parsing)
        $codeBlocks = [];
        $text = preg_replace_callback('/```([a-zA-Z0-9_\-\+]*)\n([\s\S]*?)\n```/m', function ($matches) use (&$codeBlocks) {
            $key = "%%CODE_BLOCK_" . count($codeBlocks) . "%%";
            $lang = htmlspecialchars(trim($matches[1]));
            $code = htmlspecialchars($matches[2]);
            $langClass = $lang ? " language-$lang" : "";
            $header = $lang ? "<div class=\"code-header\"><span class=\"badge bg-secondary\">$lang</span><button class=\"btn btn-sm btn-outline-light copy-btn\" onclick=\"copyCode(this)\"><i class=\"bi bi-clipboard\"></i> Copy</button></div>" : "<div class=\"code-header\"><button class=\"btn btn-sm btn-outline-light copy-btn\" onclick=\"copyCode(this)\"><i class=\"bi bi-clipboard\"></i> Copy</button></div>";
            $html = "<div class=\"code-block-wrapper my-3\">{$header}<pre class=\"m-0\"><code class=\"{$langClass}\">{$code}</code></pre></div>";
            $codeBlocks[$key] = $html;
            return $key;
        }, $text);

        // 3. GitHub Style Alerts (> [!NOTE], > [!TIP], > [!IMPORTANT], > [!WARNING], > [!CAUTION])
        $text = preg_replace_callback('/^>\s*\[!(NOTE|TIP|IMPORTANT|WARNING|CAUTION)\]\s*\n((?:^>[^\n]*\n?)*)/m', function ($matches) {
            $type = strtoupper($matches[1]);
            $lines = explode("\n", $matches[2]);
            $cleanLines = [];
            foreach ($lines as $line) {
                $cleanLines[] = preg_replace('/^>\s?/', '', $line);
            }
            $body = trim(implode("\n", $cleanLines));
            
            $config = [
                'NOTE' => ['class' => 'alert-info', 'icon' => 'bi-info-circle-fill', 'title' => 'Note'],
                'TIP' => ['class' => 'alert-success', 'icon' => 'bi-lightbulb-fill', 'title' => 'Tip'],
                'IMPORTANT' => ['class' => 'alert-primary', 'icon' => 'bi-exclamation-circle-fill', 'title' => 'Important'],
                'WARNING' => ['class' => 'alert-warning', 'icon' => 'bi-exclamation-triangle-fill', 'title' => 'Warning'],
                'CAUTION' => ['class' => 'alert-danger', 'icon' => 'bi-shield-fill-x', 'title' => 'Caution'],
            ];
            $cfg = $config[$type] ?? $config['NOTE'];
            return "<div class=\"alert {$cfg['class']} d-flex align-items-start my-3 shadow-sm rounded-3\" role=\"alert\">
                <i class=\"bi {$cfg['icon']} fs-4 me-3 mt-1\"></i>
                <div class=\"alert-content flex-grow-1\">
                    <h6 class=\"alert-heading fw-bold mb-1\">{$cfg['title']}</h6>
                    <div>" . nl2br(htmlspecialchars($body)) . "</div>
                </div>
            </div>\n";
        }, $text);

        // 4. Tables (GFM pipe tables)
        $text = preg_replace_callback('/((?:^\|.+?\|\n)+)/m', function ($matches) {
            $lines = array_filter(explode("\n", trim($matches[1])));
            if (count($lines) < 2) return $matches[0];

            $headerLine = array_shift($lines);
            $separatorLine = array_shift($lines);

            $headers = array_map('trim', explode('|', trim($headerLine, '|')));
            $tableHtml = "<div class=\"table-responsive my-3\"><table class=\"table table-hover table-bordered align-middle shadow-sm rounded-3 overflow-hidden\"><thead class=\"table-dark\"><tr>";
            foreach ($headers as $th) {
                $tableHtml .= "<th>" . $this->parseInline($th) . "</th>";
            }
            $tableHtml .= "</tr></thead><tbody>";

            foreach ($lines as $rowLine) {
                $cells = array_map('trim', explode('|', trim($rowLine, '|')));
                $tableHtml .= "<tr>";
                foreach ($cells as $td) {
                    $tableHtml .= "<td>" . $this->parseInline($td) . "</td>";
                }
                $tableHtml .= "</tr>";
            }
            $tableHtml .= "</tbody></table></div>";
            return $tableHtml;
        }, $text);

        // 5. Headings with Slug IDs
        $text = preg_replace_callback('/^(#{1,6})\s*(.+)$/m', function ($matches) {
            $level = strlen($matches[1]);
            $title = trim($matches[2]);
            $slug = $this->slugify($title);
            return "<h{$level} id=\"{$slug}\" class=\"docs-heading\"><a href=\"#{$slug}\" class=\"heading-anchor\">#</a> " . $this->parseInline($title) . "</h{$level}>";
        }, $text);

        // 6. Horizontal Rules
        $text = preg_replace('/^(?:---|\*\*\*|___)\s*$/m', '<hr class="my-4 border-secondary opacity-25">', $text);

        // 7. Blockquotes (standard)
        $text = preg_replace_callback('/^>\s*(.+)$/m', function ($matches) {
            return "<blockquote class=\"blockquote border-start border-4 border-primary ps-3 my-3 text-muted\">" . $this->parseInline($matches[1]) . "</blockquote>";
        }, $text);

        // 8. Lists (Unordered with Task list support)
        $text = preg_replace_callback('/((?:^(?:-|\*|\+)\s+.+\n?)+)/m', function ($matches) {
            $items = explode("\n", trim($matches[1]));
            $html = "<ul class=\"docs-list my-2\">";
            foreach ($items as $item) {
                $itemText = preg_replace('/^(?:-|\*|\+)\s+/', '', $item);
                if (preg_match('/^\[(x| )\]\s*(.+)/', $itemText, $taskMatch)) {
                    $checked = $taskMatch[1] === 'x' ? 'checked disabled' : 'disabled';
                    $html .= "<li class=\"task-item list-unstyled d-flex align-items-center mb-1\"><input type=\"checkbox\" class=\"form-check-input me-2 mt-0\" {$checked}> <span>" . $this->parseInline($taskMatch[2]) . "</span></li>";
                } else {
                    $html .= "<li class=\"mb-1\">" . $this->parseInline($itemText) . "</li>";
                }
            }
            $html .= "</ul>";
            return $html;
        }, $text);

        // 9. Ordered Lists
        $text = preg_replace_callback('/((?:^\d+\.\s+.+\n?)+)/m', function ($matches) {
            $items = explode("\n", trim($matches[1]));
            $html = "<ol class=\"docs-ordered-list my-2\">";
            foreach ($items as $item) {
                $itemText = preg_replace('/^\d+\.\s+/', '', $item);
                $html .= "<li class=\"mb-1\">" . $this->parseInline($itemText) . "</li>";
            }
            $html .= "</ol>";
            return $html;
        }, $text);

        // 10. Paragraphs
        $paragraphs = explode("\n\n", $text);
        $cleanParagraphs = [];
        foreach ($paragraphs as $p) {
            $p = trim($p);
            if (empty($p)) continue;
            if (preg_match('/^<(?:div|table|h[1-6]|ul|ol|blockquote|hr|pre)/i', $p) || strpos($p, '%%CODE_BLOCK_') === 0) {
                $cleanParagraphs[] = $p;
            } else {
                $cleanParagraphs[] = "<p class=\"docs-paragraph\">" . $this->parseInline($p) . "</p>";
            }
        }
        $text = implode("\n\n", $cleanParagraphs);

        // 11. Restore Code Blocks
        foreach ($codeBlocks as $key => $html) {
            $text = str_replace($key, $html, $text);
        }

        return $text;
    }

    /**
     * Parse inline markdown (links, images, bold, italics, inline code).
     */
    public function parseInline(string $text): string
    {
        // Inline code
        $text = preg_replace_callback('/`([^`]+)`/', function ($m) {
            return "<code class=\"docs-inline-code text-danger bg-light px-2 py-1 rounded\">" . htmlspecialchars($m[1]) . "</code>";
        }, $text);

        // Images: ![alt](url)
        $text = preg_replace_callback('/!\[([^\]]*)\]\(([^)]+)\)/', function ($m) {
            $alt = htmlspecialchars($m[1]);
            $url = htmlspecialchars($m[2]);
            return "<figure class=\"figure my-3 text-center d-block\"><a href=\"{$url}\" class=\"image-lightbox-trigger\"><img src=\"{$url}\" alt=\"{$alt}\" class=\"figure-img img-fluid rounded shadow-sm border\"></a><figcaption class=\"figure-caption text-center mt-1\">{$alt}</figcaption></figure>";
        }, $text);

        // Links: [title](url)
        $text = preg_replace_callback('/\[([^\]]+)\]\(([^)]+)\)/', function ($m) {
            $title = $m[1];
            $url = htmlspecialchars($m[2]);
            $isExternal = strpos($url, 'http://') === 0 || strpos($url, 'https://') === 0;
            $target = $isExternal ? ' target="_blank" rel="noopener noreferrer"' : '';
            return "<a href=\"{$url}\" class=\"text-decoration-none text-primary fw-semibold\"{$target}>{$title}</a>";
        }, $text);

        // Bold (**text** or __text__)
        $text = preg_replace('/(\*\*|__)(.*?)\1/', '<strong>$2</strong>', $text);

        // Italic (*text* or _text_)
        $text = preg_replace('/(\*|_)(.*?)\1/', '<em>$2</em>', $text);

        // Strikethrough (~~text~~)
        $text = preg_replace('/~~(.*?)~~/', '<del>$1</del>', $text);

        return $text;
    }

    /**
     * Extract headings for page Table of Contents.
     */
    public function extractHeadings(string $markdown): array
    {
        $headings = [];
        if (preg_match_all('/^(#{2,4})\s*(.+)$/m', $markdown, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $level = strlen($m[1]);
                $title = trim(strip_tags($this->parseInline($m[2])));
                $slug = $this->slugify($title);
                $headings[] = [
                    'level' => $level,
                    'title' => $title,
                    'slug' => $slug
                ];
            }
        }
        return $headings;
    }

    public function slugify(string $text): string
    {
        $text = strip_tags($text);
        $text = preg_replace('~[^\pL\d]+~u', '-', $text);
        $text = iconv('utf-8', 'us-ascii//TRANSLIT', $text);
        $text = preg_replace('~[^-\w]+~', '', $text);
        $text = trim($text, '-');
        $text = preg_replace('~-+~', '-', $text);
        $text = strtolower($text);
        return empty($text) ? 'heading-' . substr(md5(uniqid()), 0, 6) : $text;
    }
}
