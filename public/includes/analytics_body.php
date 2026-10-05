<?php
/**
 * Analytics Body Snippet (Google Tag Manager noscript)
 *
 * Configured via .env variables:
 * - GTM_CONTAINER_ID (e.g., GTM-XXXXXXX)
 */

$gtmContainerId = trim((string)($_ENV['GTM_CONTAINER_ID'] ?? getenv('GTM_CONTAINER_ID') ?: ''));
?>
<?php if (!empty($gtmContainerId)): ?>
<!-- Google Tag Manager (noscript) -->
<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=<?= htmlspecialchars($gtmContainerId, ENT_QUOTES, 'UTF-8') ?>"
height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
<!-- End Google Tag Manager (noscript) -->
<?php endif; ?>
