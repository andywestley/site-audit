<?php
/**
 * @file StatementPublishService.php
 * @description Renders embeddable Accessibility Statement HTML fragments and pushes updates to Shopify Pages via the Admin API.
 * @package Site Audit\Analytics
 */

namespace App;

class StatementPublishService {
    private Database $db;
    private string $templatesDir;

    public function __construct(Database $db, ?string $templatesDir = null) {
        $this->db = $db;
        $this->templatesDir = $templatesDir ?: __DIR__ . '/../templates';
    }

    /**
     * Render a clean, embeddable semantic HTML5 fragment for a site's Accessibility Statement.
     * Strips document wrapper, nested landmarks (<header>, <main>), print footer, and optionally <h1>
     * so the fragment inherits the host site's styles and remains valid WCAG HTML inside another page.
     *
     * @param int $siteId
     * @param array $options ['include_h1' => bool, 'include_toc' => bool]
     * @return array ['html' => string, 'site_name' => string, 'site_url' => string, 'date_reviewed' => string, 'hash' => string, 'generated_at' => string]
     */
    public function renderFragment(int $siteId, array $options = []): array {
        $builder = new StatementDataBuilder($this->db);
        $data = $builder->build($siteId);

        $renderer = new TemplateRenderer($this->templatesDir);
        $fullHtml = $renderer->render('statement.html', $data);

        $fragment = self::extractFragmentFromFullHtml($fullHtml, $options);

        return [
            'html'          => $fragment,
            'site_name'     => (string)($data['site_name'] ?? ''),
            'site_url'      => (string)($data['site_url'] ?? ''),
            'date_reviewed' => (string)($data['date_reviewed'] ?? ''),
            'hash'          => sha1($fragment),
            'generated_at'  => gmdate('c'),
        ];
    }

    /**
     * Extract a clean, host-safe HTML fragment from rendered statement.html output.
     */
    public static function extractFragmentFromFullHtml(string $fullHtml, array $options = []): string {
        $includeH1 = !empty($options['include_h1']);
        $includeToc = $options['include_toc'] ?? true;

        $body = $fullHtml;
        if (preg_match('/<body\b[^>]*>(.*)<\/body>/is', $fullHtml, $m)) {
            $body = $m[1];
        }

        // Remove print-only footer
        $body = preg_replace('/<footer\b[^>]*class=["\'][^"\']*print-only[^"\']*["\'][^>]*>.*?<\/footer>/is', '', $body);

        // Optionally strip <h1> (host page usually provides its own H1 title)
        if (!$includeH1) {
            $body = preg_replace('/<h1\b[^>]*>.*?<\/h1>/is', '', $body, 1);
        }

        // Optionally strip Table of Contents
        if (!$includeToc) {
            $body = preg_replace('/<nav\b[^>]*class=["\'][^"\']*toc-box[^"\']*["\'][^>]*>.*?<\/nav>/is', '', $body);
        }

        // Convert <header>/<main> into neutral <div> wrappers to avoid duplicate/nested landmarks on the host page
        $body = preg_replace('/<header(\b[^>]*)>/i', '<div class="a11y-statement-header">', $body);
        $body = preg_replace('/<\/header>/i', '</div>', $body);
        $body = preg_replace('/<main(\b[^>]*)>/i', '<div class="a11y-statement-body">', $body);
        $body = preg_replace('/<\/main>/i', '</div>', $body);

        return '<section class="a11y-statement" aria-label="Accessibility Statement">' . "\n" . trim($body) . "\n" . '</section>';
    }

    /**
     * Normalize a Shopify shop domain (e.g. "https://my-store.myshopify.com/" -> "my-store.myshopify.com").
     */
    public static function normalizeShopDomain(string $domain): string {
        $domain = trim(strtolower($domain));
        $domain = preg_replace('#^https?://#i', '', $domain);
        $domain = explode('/', $domain)[0];
        return rtrim($domain, '/');
    }

    /**
     * Push the rendered Accessibility Statement fragment directly to a Shopify Page via the Admin REST API.
     *
     * @param int $siteId
     * @return array ['success' => bool, 'message' => string, 'http_code' => int, 'synced_at' => string]
     */
    public function syncToShopify(int $siteId): array {
        $repo = new ReportRepository($this->db);
        $site = $repo->getSite($siteId);
        if (!$site) {
            return ['success' => false, 'message' => 'Site not found.', 'http_code' => 0, 'synced_at' => ''];
        }

        $shopDomain = self::normalizeShopDomain((string)($site['shopify_shop_domain'] ?? ''));
        $pageId = trim((string)($site['shopify_page_id'] ?? ''));
        $clientId = trim((string)($site['shopify_client_id'] ?? ''));
        $clientSecret = trim((string)($site['shopify_client_secret'] ?? ''));
        $token = trim((string)($site['shopify_admin_token'] ?? ''));

        if ($shopDomain === '' || !str_contains($shopDomain, '.')) {
            return $this->recordShopifySyncResult($repo, $siteId, false, 'Missing or invalid Shopify shop domain (expected e.g. your-store.myshopify.com).', 0);
        }
        if ($pageId === '' || !ctype_digit($pageId)) {
            return $this->recordShopifySyncResult($repo, $siteId, false, 'Missing or invalid numeric Shopify Page ID.', 0);
        }

        // Modern Shopify Dev Dashboard apps use Client Credentials Grant (Client ID + Client Secret)
        if ($clientId !== '' && $clientSecret !== '') {
            $tokenRes = $this->requestClientCredentialsToken($shopDomain, $clientId, $clientSecret);
            if (!$tokenRes['success']) {
                return $this->recordShopifySyncResult($repo, $siteId, false, $tokenRes['message'], $tokenRes['http_code']);
            }
            $token = $tokenRes['access_token'];
        }

        if ($token === '') {
            return $this->recordShopifySyncResult($repo, $siteId, false, 'Missing Shopify credentials (provide Client ID + Client Secret from Dev Dashboard, or a legacy Admin API token).', 0);
        }

        $fragmentData = $this->renderFragment($siteId, ['include_h1' => false, 'include_toc' => true]);
        $payload = json_encode([
            'page' => [
                'id'        => (int)$pageId,
                'body_html' => $fragmentData['html'],
            ],
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $endpoint = "https://{$shopDomain}/admin/api/2024-10/pages/{$pageId}.json";
        $res = $this->httpRequestJson('PUT', $endpoint, $payload, [
            'Content-Type: application/json',
            'Accept: application/json',
            'X-Shopify-Access-Token: ' . $token,
        ]);

        if ($res['http_code'] >= 200 && $res['http_code'] < 300) {
            return $this->recordShopifySyncResult($repo, $siteId, true, 'Synced to Shopify page #' . $pageId . ' successfully.', $res['http_code']);
        }

        $errDetail = $res['error'] ?: ('HTTP ' . $res['http_code']);
        $decoded = json_decode((string)$res['body'], true);
        if (is_array($decoded) && !empty($decoded['errors'])) {
            $errDetail .= ': ' . (is_string($decoded['errors']) ? $decoded['errors'] : json_encode($decoded['errors']));
        }

        return $this->recordShopifySyncResult($repo, $siteId, false, 'Shopify API sync failed (' . $errDetail . ').', $res['http_code']);
    }

    private function recordShopifySyncResult(ReportRepository $repo, int $siteId, bool $success, string $message, int $httpCode): array {
        $syncedAt = date('Y-m-d H:i:s');
        $statusText = ($success ? 'OK: ' : 'ERROR: ') . $message;
        try {
            $repo->updateSite($siteId, [
                'shopify_last_synced_at'   => $syncedAt,
                'shopify_last_sync_status' => $statusText,
            ]);
        } catch (\Throwable $e) {
            // Non-fatal if status update fails
        }

        return [
            'success'   => $success,
            'message'   => $message,
            'http_code' => $httpCode,
            'synced_at' => $syncedAt,
        ];
    }

    private function requestClientCredentialsToken(string $shopDomain, string $clientId, string $clientSecret): array {
        $endpoint = "https://{$shopDomain}/admin/oauth/access_token";
        $payload = json_encode([
            'client_id'     => $clientId,
            'client_secret' => $clientSecret,
            'grant_type'    => 'client_credentials',
        ], JSON_UNESCAPED_SLASHES);

        $res = $this->httpRequestJson('POST', $endpoint, $payload, [
            'Content-Type: application/json',
            'Accept: application/json',
        ]);

        $decoded = json_decode((string)$res['body'], true);
        if ($res['http_code'] >= 200 && $res['http_code'] < 300 && !empty($decoded['access_token'])) {
            return ['success' => true, 'access_token' => (string)$decoded['access_token'], 'http_code' => $res['http_code'], 'message' => ''];
        }

        $detail = $res['error'] ?: ('HTTP ' . $res['http_code']);
        if (is_array($decoded) && !empty($decoded['error_description'])) {
            $detail .= ': ' . $decoded['error_description'];
        } elseif (is_array($decoded) && !empty($decoded['errors'])) {
            $detail .= ': ' . (is_string($decoded['errors']) ? $decoded['errors'] : json_encode($decoded['errors']));
        }
        return ['success' => false, 'access_token' => '', 'http_code' => $res['http_code'], 'message' => 'Shopify OAuth token exchange failed (' . $detail . ').'];
    }

    private function httpRequestJson(string $method, string $url, string $jsonBody, array $headers): array {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_CUSTOMREQUEST  => $method,
                CURLOPT_POSTFIELDS     => $jsonBody,
                CURLOPT_HTTPHEADER     => $headers,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 15,
                CURLOPT_CONNECTTIMEOUT => 5,
            ]);
            $body = curl_exec($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);
            curl_close($ch);
            return ['http_code' => $httpCode, 'body' => $body ?: '', 'error' => $err ?: ''];
        }

        $context = stream_context_create([
            'http' => [
                'method'        => $method,
                'header'        => implode("\r\n", $headers),
                'content'       => $jsonBody,
                'timeout'       => 15,
                'ignore_errors' => true,
            ],
        ]);
        $body = @file_get_contents($url, false, $context);
        $httpCode = 0;
        if (!empty($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
            $httpCode = (int)$m[1];
        }
        return ['http_code' => $httpCode, 'body' => $body ?: '', 'error' => $body === false ? 'HTTP request failed' : ''];
    }
}
