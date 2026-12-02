<?php
/**
 * @file EditorialReportDataBuilder.php
 * @description Aggregates and filters audit issues that require text rewriting, copywriting, 
 * or editorial intervention (readability, image alt text, ambiguous links, plain English, 
 * walls of text, and metadata). Generates structured data for HTML, Markdown, Word, and CSV exports.
 * 
 * @package Site Audit\Export
 * @author  Site Audit
 */

namespace App;

use PDO;

class EditorialReportDataBuilder {
    private Database $db;
    private PDO $pdo;
    private ReportRepository $reportRepo;
    private RemediationService $remediationService;
    private ViolationRepository $violationRepo;

    /**
     * Category keys and their human-readable labels and descriptions.
     */
    public const CATEGORIES = [
        'titles_and_metadata' => [
            'label' => 'Page Titles & Metadata',
            'icon' => 'bi-window-stack',
            'description' => 'Page titles, search engine meta descriptions, and social card snippets that require copy editing for searchability and clarity.'
        ],
        'links_and_navigation' => [
            'label' => 'Links & Calls to Action',
            'icon' => 'bi-link-45deg',
            'description' => 'Ambiguous link phrasing ("click here", "read more"), unlabelled icon links, and repetitive anchor text needing descriptive destinations.'
        ],
        'media_and_alt_text' => [
            'label' => 'Images & Media Descriptions',
            'icon' => 'bi-image',
            'description' => 'Missing, generic, or filename-based alternative text (alt text), video frame titles, and data table summaries.'
        ],
        'readability_and_plain_english' => [
            'label' => 'Readability & Plain English',
            'icon' => 'bi-chat-square-text',
            'description' => 'Complex sentences, high reading age, passive voice, unexpanded acronyms, clichés, and jargon that require simplification.'
        ],
        'cognitive_and_structure' => [
            'label' => 'Content Structure & Clarity',
            'icon' => 'bi-layout-text-window-reverse',
            'description' => 'Dense walls of text, skipped heading hierarchies, multiple main headings, and instructions relying solely on visual characteristics.'
        ]
    ];

    public function __construct(Database $db, ?RemediationService $remediationService = null) {
        $this->db = $db;
        $this->pdo = $db->getPdo();
        $this->reportRepo = new ReportRepository($db);
        $this->remediationService = $remediationService ?: new RemediationService();
        $this->violationRepo = new ViolationRepository($db);
    }

    /**
     * Determine if an issue code and engine represents an editorial/copywriting task.
     *
     * @param string $code
     * @param string $sourceType
     * @return bool
     */
    public function isEditorialIssue(string $code, string $sourceType): bool {
        return $this->categorizeIssue($code, $sourceType) !== null;
    }

    /**
     * Classify an issue into one of the 6 editorial report categories.
     *
     * @param string $code
     * @param string $sourceType
     * @return string|null Category key or null if not an editorial issue
     */
    public function categorizeIssue(string $code, string $sourceType): ?string {
        $c = strtolower(trim($code));
        $st = strtolower(trim($sourceType));

        // 1. Titles & Metadata
        if (
            $c === 'document-title' ||
            str_starts_with($c, 'og-missing') ||
            str_starts_with($c, 'og-title') ||
            str_starts_with($c, 'og-desc') ||
            str_starts_with($c, 'tw-missing') ||
            $c === 'meta-description-missing' ||
            $c === 'seo-missing-description' ||
            $c === 'seo-missing-structured-data'
        ) {
            return 'titles_and_metadata';
        }

        // 2. Links & Calls to Action
        if (
            $c === 'coga-ambiguous-link' ||
            $c === 'coga_heuristic_ambiguous_link' ||
            $c === 'link-name' ||
            $c === 'button-name' ||
            $c === 'coga_g1_icon_label' ||
            $c === 'coga_g1_empty_link'
        ) {
            return 'links_and_navigation';
        }

        // 3. Images & Media Descriptions
        if (
            $c === 'image-alt' ||
            $c === 'image-redundant-alt' ||
            $c === 'area-alt' ||
            $c === 'input-image-alt' ||
            $c === 'svg-img-alt' ||
            $c === 'frame-title' ||
            $c === 'table-caption' ||
            $c === 'table-summary'
        ) {
            return 'media_and_alt_text';
        }

        // 4. Readability & Plain English
        if (
            $c === 'reading-level-high' ||
            $c === 'coga-readability' ||
            $c === 'coga-simplify' ||
            $c === 'coga-passive' ||
            $c === 'coga-overuse' ||
            $c === 'coga-cliches' ||
            $c === 'coga-intensify' ||
            $c === 'coga-profane' ||
            $c === 'language-mismatch' ||
            $c === 'coga-equality' ||
            str_starts_with($c, 'nlp-') ||
            str_starts_with($c, 'readability-')
        ) {
            return 'readability_and_plain_english';
        }

        // 5. Content Structure & Clarity
        if (
            $c === 'coga_g3_wall_of_text' ||
            $c === 'neuro-wall-of-text' ||
            $c === 'adhd_dense_text' ||
            $c === 'coga-all-caps' ||
            $c === 'neuro-idiom-metaphor' ||
            $c === 'neuro-justified-text' ||
            $c === 'heading-order' ||
            $c === 'empty-heading' ||
            $c === 'coga_g2_multiple_h1' ||
            $c === 'coga_g2_heading_skip' ||
            $c === 'coga_g4_strict_pattern' ||
            $c === 'color-dependency' ||
            $c === 'label' ||
            $c === 'label-title-only'
        ) {
            return 'cognitive_and_structure';
        }

        // Fallback for content engine
        if ($st === 'content') {
            return 'readability_and_plain_english';
        }

        return null;
    }

    /**
     * Build the normalized editorial report dataset for a site.
     *
     * @param int $siteId
     * @param array $filters Optional filters (e.g. ['status' => 'active', 'category' => '...'])
     * @return array
     */
    public function build(int $siteId, array $filters = []): array {
        $site = $this->reportRepo->getSite($siteId);
        if (!$site) {
            throw new \InvalidArgumentException("Site not found for ID: {$siteId}");
        }

        $rawBaseUrl = rtrim((string)($site['base_url'] ?? ''), '/');
        $siteHost = parse_url($rawBaseUrl, PHP_URL_HOST) ?: 'example.com';
        $siteName = (string)($site['name'] ?? $siteHost);
        $orgName = !empty($site['org_name']) ? (string)$site['org_name'] : $siteName;

        // Fetch pages and issues
        $sql = "
            SELECT 
                i.id,
                i.page_id,
                i.code,
                i.type as severity,
                i.message,
                i.context,
                i.selector,
                i.wcag_criteria,
                i.source_type,
                i.status,
                i.match_hash,
                p.url as page_url,
                p.og_details as page_og_details
            FROM issues i
            JOIN pages p ON i.page_id = p.id
            WHERE p.site_id = ?
        ";

        $params = [$siteId];

        if (!empty($filters['status'])) {
            $sql .= " AND i.status = ?";
            $params[] = $filters['status'];
        }

        $sql .= " ORDER BY p.url ASC, i.type ASC, i.id ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $editorialItems = [];
        $categoryCounts = array_fill_keys(array_keys(self::CATEGORIES), 0);
        $severityCounts = ['error' => 0, 'warning' => 0, 'info' => 0];
        $pagesMap = [];
        $quickWins = [];

        foreach ($rows as $row) {
            $code = (string)($row['code'] ?? '');
            $sourceType = (string)($row['source_type'] ?? 'static');

            $category = $this->categorizeIssue($code, $sourceType);
            if (!$category) {
                continue; // Not an editorial issue
            }

            if (!empty($filters['category']) && $filters['category'] !== $category) {
                continue;
            }

            $rawMsg = (string)($row['message'] ?? '');
            $rawCrit = (string)($row['wcag_criteria'] ?? '');
            $rawContext = (string)($row['context'] ?? '');
            $pageUrl = (string)($row['page_url'] ?? '');
            
            // Resolve clean page title from og_details or URL path
            $pageTitle = '';
            if (!empty($row['page_og_details'])) {
                $og = json_decode((string)$row['page_og_details'], true);
                if (is_array($og)) {
                    if (!empty($og['data']['ogTitle'])) {
                        $pageTitle = trim((string)$og['data']['ogTitle']);
                    } elseif (!empty($og['title'])) {
                        $pageTitle = trim((string)$og['title']);
                    } elseif (!empty($og['og_title'])) {
                        $pageTitle = trim((string)$og['og_title']);
                    }
                }
            }
            if (empty($pageTitle)) {
                $rawPath = parse_url($pageUrl, PHP_URL_PATH) ?: '/';
                $cleanPath = trim($rawPath, '/');
                if (empty($cleanPath) || $cleanPath === 'index.php' || $cleanPath === 'index.html') {
                    $pageTitle = 'Home Page';
                } else {
                    $pageTitle = ucwords(str_replace(['-', '_', '/', '.php', '.html'], ' ', $cleanPath));
                }
            }
            $selector = (string)($row['selector'] ?? '');
            $severity = strtolower((string)($row['severity'] ?? 'warning'));
            if (!isset($severityCounts[$severity])) {
                $severity = 'warning';
            }

            // Extract readable text and guidance
            $currentText = $this->extractSnippet($rawContext, $rawMsg, $selector);
            $guidance = $this->getEditorialGuidance($code, $sourceType, $rawMsg, $currentText);
            $enrichedTitle = $this->violationRepo->enrichMessage($rawMsg, $rawCrit, $code);

            $pagePath = parse_url($pageUrl, PHP_URL_PATH) ?: '/';
            $query = parse_url($pageUrl, PHP_URL_QUERY);
            if ($query) {
                $pagePath .= '?' . $query;
            }

            $item = [
                'id' => (int)$row['id'],
                'page_id' => (int)$row['page_id'],
                'page_url' => $pageUrl,
                'page_path' => $pagePath,
                'page_title' => $pageTitle,
                'code' => $code,
                'source_type' => $sourceType,
                'category' => $category,
                'category_label' => self::CATEGORIES[$category]['label'],
                'severity' => ucfirst($severity),
                'severity_raw' => $severity,
                'wcag_criteria' => $rawCrit,
                'title' => $enrichedTitle,
                'message' => $rawMsg,
                'selector' => $selector,
                'current_text' => $currentText,
                'guidance' => $guidance,
                'status' => (string)($row['status'] ?? 'active'),
                'match_hash' => (string)($row['match_hash'] ?? '')
            ];

            $editorialItems[] = $item;
            $categoryCounts[$category]++;
            $severityCounts[$severity]++;

            // Group by page
            if (!isset($pagesMap[$pageUrl])) {
                $pagesMap[$pageUrl] = [
                    'url' => $pageUrl,
                    'path' => $pagePath,
                    'title' => $pageTitle,
                    'issue_count' => 0,
                    'items' => []
                ];
            }
            $pagesMap[$pageUrl]['issue_count']++;
            $pagesMap[$pageUrl]['items'][] = $item;

            // Identify high-impact quick wins (ambiguous links, missing alt text, meta descriptions)
            if (
                in_array($code, ['image-alt', 'input-image-alt', 'coga-ambiguous-link', 'COGA_HEURISTIC_AMBIGUOUS_LINK', 'meta-description-missing', 'og-missing-description', 'document-title'])
                && count($quickWins) < 15
            ) {
                $quickWins[] = $item;
            }
        }

        // Format pages with sequential index and nested category hierarchy
        $pageIndex = 1;
        foreach ($pagesMap as &$pageRef) {
            $pageRef['page_index'] = $pageIndex++;
            $groupedCats = [];
            foreach (self::CATEGORIES as $catKey => $catMeta) {
                $catItems = array_values(array_filter($pageRef['items'], fn($it) => $it['category'] === $catKey));
                if (!empty($catItems)) {
                    $groupedCats[] = [
                        'key' => $catKey,
                        'label' => $catMeta['label'],
                        'count' => count($catItems),
                        'items' => $catItems
                    ];
                }
            }
            $pageRef['categories'] = $groupedCats;
        }
        unset($pageRef);

        // Attach page_index to quick wins for document cross-referencing
        foreach ($quickWins as &$qw) {
            if (isset($pagesMap[$qw['page_url']])) {
                $qw['page_index'] = $pagesMap[$qw['page_url']]['page_index'];
            }
        }
        unset($qw);

        // Prepare category metadata with counts
        $categoriesReport = [];
        foreach (self::CATEGORIES as $key => $meta) {
            $categoriesReport[$key] = [
                'key' => $key,
                'label' => $meta['label'],
                'icon' => $meta['icon'],
                'description' => $meta['description'],
                'count' => $categoryCounts[$key],
                'has_issues' => $categoryCounts[$key] > 0
            ];
        }

        return [
            'site_id' => $siteId,
            'site_name' => $siteName,
            'site_url' => $rawBaseUrl,
            'org_name' => $orgName,
            'generated_date' => date('Y-m-d H:i'),
            'total_editorial_issues' => count($editorialItems),
            'affected_pages_count' => count($pagesMap),
            'severity_counts' => $severityCounts,
            'category_counts' => $categoryCounts,
            'categories' => $categoriesReport,
            'quick_wins' => $quickWins,
            'pages' => array_values($pagesMap),
            'items' => $editorialItems
        ];
    }

    /**
     * Extracts a clean, human-readable text snippet from an issue's context string.
     *
     * @param string $context
     * @param string $message
     * @param string $selector
     * @return string
     */
    public function extractSnippet(string $context, string $message, string $selector = ''): string {
        $context = trim($context);
        if (empty($context)) {
            return '';
        }

        // 1. Handle retext/NLP delimiter (snippet ||| reason ||| metadata)
        if (str_contains($context, '|||')) {
            $parts = explode('|||', $context);
            $candidate = trim($parts[0]);
            if (!empty($candidate)) {
                $context = $candidate;
            }
        } elseif (str_contains($context, '||||||')) {
            $parts = explode('||||||', $context);
            $candidate = trim($parts[0]);
            if (!empty($candidate)) {
                $context = $candidate;
            }
        }

        // 2. Handle iframes (<iframe ...) - Never return raw executable iframe markup
        if (stripos($context, '<iframe') !== false) {
            $src = '';
            if (preg_match('/src=["\']([^"\']+)["\']/i', $context, $m)) {
                $src = $m[1];
            }
            $title = '';
            if (preg_match('/title=["\']([^"\']+)["\']/i', $context, $m)) {
                $title = trim($m[1]);
            }
            $frameDesc = 'Embedded Frame [iframe]';
            if (!empty($title)) {
                $frameDesc .= ' - title="' . $title . '"';
            } else {
                $frameDesc .= ' - [Missing title attribute]';
            }
            if (!empty($src)) {
                $frameDesc .= ' (Source: ' . $src . ')';
            }
            return $frameDesc;
        }

        // 3. Handle images (<img ...)
        if (stripos($context, '<img') !== false) {
            $alt = null;
            if (preg_match('/alt=["\']([^"\']*)["\']/i', $context, $m)) {
                $alt = trim($m[1]);
            }
            $src = '';
            if (preg_match('/src=["\']([^"\']+)["\']/i', $context, $m)) {
                $parsedPath = parse_url($m[1], PHP_URL_PATH) ?: $m[1];
                $src = basename($parsedPath);
            }
            if ($alt !== null) {
                return $alt !== '' ? 'alt="' . $alt . '"' : '[Empty alt attribute]';
            }
            return !empty($src) ? '[Image: ' . $src . ' - Missing alt attribute]' : '[Image - Missing alt attribute]';
        }

        // 4. Handle interactive links (<a ...)
        if (stripos($context, '<a') !== false) {
            $innerText = trim(strip_tags($context));
            if (!empty($innerText)) {
                return $innerText;
            }
            if (preg_match('/href=["\']([^"\']+)["\']/i', $context, $m)) {
                return '[Link without text] Target: ' . $m[1];
            }
            return '[Link without accessible text]';
        }

        // 5. Handle buttons (<button ...)
        if (stripos($context, '<button') !== false) {
            $innerText = trim(strip_tags($context));
            return !empty($innerText) ? $innerText : '[Button without text]';
        }

        // 6. Handle other HTML tags (strip all tags and normalize whitespace)
        $clean = preg_replace('/\s+/', ' ', strip_tags($context));
        $clean = trim($clean);

        if (empty($clean) && str_starts_with($context, '<')) {
            // It was an empty HTML element like <h2> or <div>
            if (preg_match('/<([a-z0-9_-]+)/i', $context, $m)) {
                return '[Empty <' . strtolower($m[1]) . '> tag]';
            }
        }

        return mb_substr($clean, 0, 200);
    }

    /**
     * Generate clear, actionable editorial advice for the copywriter or content editor.
     *
     * @param string $code
     * @param string $sourceType
     * @param string $message
     * @param string $snippet
     * @return string
     */
    public function getEditorialGuidance(string $code, string $sourceType, string $message, string $snippet = ''): string {
        $c = strtolower(trim($code));

        switch ($c) {
            case 'reading-level-high':
            case 'coga-readability':
            case 'nlp-reading-age':
                return 'This passage requires advanced reading ability. Break long sentences into 15-20 word statements, use everyday vocabulary, and introduce bullet points.';

            case 'coga-simplify':
            case 'nlp-complex-words':
                return 'This phrase or word is overly complex. Replace with a common, direct plain English equivalent (e.g., replace "utilize" with "use", "facilitate" with "help").';

            case 'coga-passive':
            case 'nlp-passive-voice':
                return 'Written in the passive voice. Rephrase in active voice so the subject performing the action is clear (e.g., "We will dispatch your order within 2 days" instead of "Orders will be dispatched").';

            case 'coga-overuse':
            case 'nlp-word-overuse':
                return 'This word is repeated excessively in this section. Replace with synonyms or rephrase to streamline the text.';

            case 'coga-cliches':
            case 'neuro-idiom-metaphor':
                return 'Contains an idiom, cliché, or figurative phrase. Autistic readers and non-native speakers often take idioms literally. Rewrite with concrete, direct language.';

            case 'coga-ambiguous-link':
            case 'coga_heuristic_ambiguous_link':
                return 'Link text is ambiguous or used repeatedly for different destinations. Rephrase the link text to clearly identify the destination (e.g., "Explore our art prints" instead of "Click here" or "Read more").';

            case 'link-name':
            case 'button-name':
            case 'coga_g1_icon_label':
            case 'coga_g1_empty_link':
                return 'This interactive link or button has no readable text. Add a concise, descriptive text label explaining the action.';

            case 'image-alt':
            case 'input-image-alt':
            case 'svg-img-alt':
                return 'Image is missing alternative text. Provide a 1-2 sentence description explaining what is visually depicted or the functional purpose of the graphic.';

            case 'image-redundant-alt':
                return 'Alt text includes redundant words like "image of" or uses a raw filename. Describe the subject directly without "photo of..." or ".jpg".';

            case 'coga_g3_wall_of_text':
            case 'neuro-wall-of-text':
            case 'adhd_dense_text':
                return 'Paragraph exceeds 150 words. Large blocks of unbroken text cause cognitive fatigue. Split into 2-3 shorter paragraphs or use a bulleted list.';

            case 'coga-all-caps':
                return 'Text is typed in ALL CAPS. Capital letters reduce reading speed by up to 15% and cause screen readers to spell out letters individually. Use normal sentence case.';

            case 'document-title':
                return 'Page is missing a unique, descriptive <title>. Write a title following the standard format: "[Page Subject] - [Organization Name]".';

            case 'meta-description-missing':
            case 'seo-missing-description':
            case 'og-missing-description':
            case 'tw-missing-description':
                return 'Missing meta description. Write an engaging 130-155 character overview of this page to display in search results and social previews.';

            case 'frame-title':
                return 'Embedded frame/video is missing a descriptive title. Add a brief title attribute explaining the embedded content (e.g., title="Video tutorial on account registration").';

            case 'table-caption':
            case 'table-summary':
                return 'Data table is missing a caption. Add a clear, brief summary above or within the table identifying the dataset.';

            case 'color-dependency':
                return 'Instructions rely solely on visual color (e.g., "press the green button"). Provide additional text or icon indicators so color-blind users can follow the instructions.';

            default:
                return 'Review this copy for clarity, concise language, and accessibility compliance.';
        }
    }

    /**
     * Export the editorial backlog dataset as RFC 4180 CSV with UTF-8 BOM.
     *
     * @param array $data Dataset returned by build()
     * @return string
     */
    public function toCsv(array $data): string {
        $output = fopen('php://temp', 'r+');

        // Excel UTF-8 Byte Order Mark
        fwrite($output, "\xEF\xBB\xBF");

        // Headers
        fputcsv($output, [
            'Issue ID',
            'Page Title',
            'Page URL',
            'Category',
            'Severity',
            'Issue Rule',
            'Current Text / Snippet',
            'Editorial Guidance / How to Rewrite',
            'Element Selector',
            'Status'
        ]);

        foreach ($data['items'] as $item) {
            fputcsv($output, [
                $item['id'],
                $item['page_title'],
                $item['page_url'],
                $item['category_label'],
                $item['severity'],
                $item['title'],
                $item['current_text'],
                $item['guidance'],
                $item['selector'],
                $item['status']
            ]);
        }

        rewind($output);
        $csv = stream_get_contents($output);
        fclose($output);

        return $csv;
    }

    /**
     * Export dataset as JSON.
     *
     * @param array $data
     * @return string
     */
    public function toJson(array $data): string {
        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Recursively HTML-escapes all strings in the dataset to prevent unclosed tags,
     * live frame execution, or XSS in HTML template rendering.
     *
     * @param mixed $data
     * @return mixed
     */
    public function escapeForHtml(mixed $data): mixed {
        if (is_array($data)) {
            $escaped = [];
            foreach ($data as $key => $val) {
                $escaped[$key] = $this->escapeForHtml($val);
            }
            return $escaped;
        }
        if (is_string($data)) {
            return htmlspecialchars($data, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }
        return $data;
    }

    /**
     * Recursively prepares strings for Markdown rendering, escaping pipe characters (|)
     * and stripping raw newlines to ensure Markdown table columns do not break.
     *
     * @param mixed $data
     * @return mixed
     */
    public function escapeForMarkdown(mixed $data): mixed {
        if (is_array($data)) {
            $escaped = [];
            foreach ($data as $key => $val) {
                $escaped[$key] = $this->escapeForMarkdown($val);
            }
            return $escaped;
        }
        if (is_string($data)) {
            $str = str_replace('|', '\|', $data);
            return preg_replace('/[\r\n]+/', ' ', $str);
        }
        return $data;
    }
}
