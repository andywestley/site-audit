<?php
/**
 * Analytics Head Snippet (GA4, Google Tag Manager, Silktide)
 *
 * Configured via .env variables:
 * - GA4_MEASUREMENT_ID (e.g., G-XXXXXXXXXX)
 * - GTM_CONTAINER_ID   (e.g., GTM-XXXXXXX)
 * - SILKTIDE_SITE_ID   (e.g., your-silktide-site-id-or-token)
 */

$ga4MeasurementId = trim((string)($_ENV['GA4_MEASUREMENT_ID'] ?? getenv('GA4_MEASUREMENT_ID') ?: ''));
$gtmContainerId   = trim((string)($_ENV['GTM_CONTAINER_ID'] ?? getenv('GTM_CONTAINER_ID') ?: ''));
$silktideSiteId   = trim((string)($_ENV['SILKTIDE_SITE_ID'] ?? getenv('SILKTIDE_SITE_ID') ?: ''));
?>
<?php if (!empty($gtmContainerId)): ?>
<!-- Google Tag Manager -->
<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':
new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],
j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src=
'https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);
})(window,document,'script','dataLayer','<?= htmlspecialchars($gtmContainerId, ENT_QUOTES, 'UTF-8') ?>');</script>
<!-- End Google Tag Manager -->
<?php endif; ?>

<?php if (!empty($ga4MeasurementId)): ?>
<!-- Google Analytics 4 (gtag.js) -->
<script async src="https://www.googletagmanager.com/gtag/js?id=<?= htmlspecialchars($ga4MeasurementId, ENT_QUOTES, 'UTF-8') ?>"></script>
<script>
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  gtag('js', new Date());
  gtag('config', '<?= htmlspecialchars($ga4MeasurementId, ENT_QUOTES, 'UTF-8') ?>');
</script>
<!-- End Google Analytics 4 -->
<?php endif; ?>

<?php if (!empty($silktideSiteId)): ?>
<!-- Silktide Analytics -->
<script async src="https://analytics.silktide.com/cookie-banner.js" data-token="<?= htmlspecialchars($silktideSiteId, ENT_QUOTES, 'UTF-8') ?>"></script>
<script>
  window.silktide = window.silktide || function(){(window.silktide.q=window.silktide.q||[]).push(arguments)};
</script>
<!-- End Silktide Analytics -->
<?php endif; ?>
