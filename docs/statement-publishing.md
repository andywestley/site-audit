# External Accessibility Statement Publishing Guide

`site-audit` supports publishing live, semantic Accessibility Statement fragments directly to external websites—without `iframe`s or cross-site redirects—so the statement becomes part of the host site for styling and search-engine indexing.

---

## 1. Shopify Setup (Admin API Push / Sync)

Shopify Liquid templates cannot make live outbound HTTP requests. Instead, `site-audit` pushes the clean statement HTML directly into a Shopify Page via the Shopify Admin REST API (`PUT /admin/api/2024-10/pages/{page_id}.json`).

1. **Create a Custom App in the Shopify Dev Dashboard:**
   - In Shopify Admin, go to **Settings -> Apps** and click **Develop apps** (top right) to open the **Shopify Dev Dashboard**.
   - Click **Create app** and fill in the **Create an app** form as follows:
     - **App name:** `Site Audit Statement Sync`
     - **Version name (optional):** Leave blank (or `1.0.0`)
     - **App URL:** Your `site-audit` URL (or leave `https://example.com` — not used for server-to-server sync)
     - **Embed app in Shopify admin:** **Uncheck** (this integration runs server-to-server, not inside Shopify Admin)
     - **Allowed redirection URL(s):** Leave **blank**
     - **Use legacy install flow:** Leave **unchecked**
     - **Scopes:** `write_content`
     - **Webhooks API version:** Leave the default (webhooks are not used)
   - Click **Create app** (top right), **Release** the version, and **Install** the app on your store.
   - Open your app's **Settings** in the Dev Dashboard and copy the **Client ID** and **Client Secret**. *(Shopify Dev Dashboard apps use the Client Credentials grant to exchange these for a 24-hour Admin API token automatically.)*
2. **Find your Shopify Page ID:**
   - In Shopify Admin, go to **Online Store -> Pages** and open (or create) your Accessibility Statement page.
   - Copy the numeric ID at the end of the URL (e.g., `.../admin/pages/123456789012`).
3. **Configure & Sync in `site-audit`:**
   - Open **Site Settings -> Statement / Governance -> Statement Format & Audience** and select **Private / Commercial Website** (recommended for Shopify/private stores to omit UK public-sector PSBAR/EHRC boilerplate, and optionally hide technical appendices/rule codes).
   - Under **External Publishing & Shopify Sync**, enable **Shopify Admin API Push / Sync**.
   - Enter your **Shopify Shop Domain** (e.g. `your-store.myshopify.com`), **Shopify Page ID**, **Client ID**, and **Client Secret**.
   - Click **Sync to Shopify Now**. The status line below the fields will confirm `OK: Synced to Shopify page #... successfully.`

> **Note:** Syncing overwrites the `body_html` of that target Shopify page. Keep manual edits in `site-audit` rather than editing the page directly in Shopify Admin.

---

## 2. Bespoke PHP / HTML5 / Bootstrap Sites

1. Open **Site Settings -> Statement / Governance -> External Publishing & Shopify Sync**.
2. Enable **Public Statement Fragment Endpoint** and click **Save** to generate your token-scoped URL.
3. Expand **Show PHP / WordPress cached integration snippet**, copy it, and paste it inside the `<main>` container of your site's Accessibility Statement page:

```php
<?php
$cacheFile = __DIR__ . '/cache/a11y_statement.html';
$ttl = 21600; // 6 hours
if (!file_exists($cacheFile) || (time() - filemtime($cacheFile)) > $ttl) {
    $ctx = stream_context_create(['http' => ['timeout' => 2]]);
    $fresh = @file_get_contents('YOUR_COPIED_EMBED_URL', false, $ctx);
    if ($fresh !== false && str_contains($fresh, 'a11y-statement')) {
        @mkdir(dirname($cacheFile), 0755, true);
        file_put_contents($cacheFile, $fresh);
    }
}
echo file_exists($cacheFile)
    ? file_get_contents($cacheFile)
    : '<p>Accessibility statement temporarily unavailable.</p>';
?>
```

- **Resilience:** Uses a 2-second timeout and silently falls back to the last cached file if `site-audit` is temporarily offline.
- **SEO & Accessibility:** Strips `<html>`, `<body>`, `<h1>`, and nested `<header>`/`<main>` landmarks so the host page retains valid HTML structure and inherits its own CSS.

---

## 3. WordPress Setup (Shortcode with Transient Cache)

1. Enable **Public Statement Fragment Endpoint** in `site-audit` Site Settings and copy the **Token-Scoped Fragment URL**.
2. Add the following shortcode to your theme's `functions.php` or a small custom plugin:

```php
add_shortcode('site_audit_statement', function () {
    $url = 'YOUR_COPIED_EMBED_URL';
    $cacheKey = 'site_audit_stmt_' . md5($url);
    $fallbackKey = $cacheKey . '_fallback';

    $html = get_transient($cacheKey);
    if ($html === false) {
        $res = wp_remote_get($url, ['timeout' => 3]);
        if (!is_wp_error($res) && wp_remote_retrieve_response_code($res) === 200) {
            $body = wp_remote_retrieve_body($res);
            if (str_contains($body, 'a11y-statement')) {
                set_transient($cacheKey, $body, 6 * HOUR_IN_SECONDS);
                update_option($fallbackKey, $body, false);
                return $body;
            }
        }
        return get_option($fallbackKey, '<p>Accessibility statement temporarily unavailable.</p>');
    }
    return $html;
});
```

3. Add `[site_audit_statement]` to your WordPress Accessibility Statement page.

---

## Endpoint Reference (`public/api/statement_embed.php`)

Query parameters:
- `site_id` (required): Site ID in `site-audit`.
- `token` (required): Per-site embed token (can be rotated in Site Settings).
- `format` (optional): `html` (default) or `json` (returns `html`, `site_name`, `site_url`, `date_reviewed`, `hash`, `generated_at`).
- `include_h1` (optional): `0` (default) or `1`.
- `include_toc` (optional): `1` (default) or `0`.
