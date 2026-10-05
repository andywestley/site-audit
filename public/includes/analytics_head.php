<?php
/**
 * Analytics Head Snippet (GA4, Google Tag Manager, Silktide Cookie Consent)
 *
 * Configured via .env variables:
 * - GA4_MEASUREMENT_ID       (e.g., G-XXXXXXXXXX)
 * - GTM_CONTAINER_ID         (e.g., GTM-XXXXXXX)
 * - SILKTIDE_COOKIE_CONSENT  (set to 'true' to enable the free Silktide Cookie Consent banner - no login needed)
 * - SILKTIDE_CONSENT_MESSAGE (optional custom text)
 * - SILKTIDE_POLICY_URL      (optional link to privacy / accessibility statement)
 * - SILKTIDE_SITE_ID         (optional enterprise site token)
 */

$ga4MeasurementId       = trim((string)($_ENV['GA4_MEASUREMENT_ID'] ?? getenv('GA4_MEASUREMENT_ID') ?: ''));
$gtmContainerId         = trim((string)($_ENV['GTM_CONTAINER_ID'] ?? getenv('GTM_CONTAINER_ID') ?: ''));
$silktideConsentEnabled = filter_var($_ENV['SILKTIDE_COOKIE_CONSENT'] ?? getenv('SILKTIDE_COOKIE_CONSENT') ?: false, FILTER_VALIDATE_BOOLEAN);
$silktideConsentMessage = trim((string)($_ENV['SILKTIDE_CONSENT_MESSAGE'] ?? getenv('SILKTIDE_CONSENT_MESSAGE') ?: 'This website uses cookies and analytics to ensure you get the best experience.'));
$silktidePolicyUrl      = trim((string)($_ENV['SILKTIDE_POLICY_URL'] ?? getenv('SILKTIDE_POLICY_URL') ?: ''));
$silktideSiteId         = trim((string)($_ENV['SILKTIDE_SITE_ID'] ?? getenv('SILKTIDE_SITE_ID') ?: ''));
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

<?php if ($silktideConsentEnabled || !empty($silktideSiteId)): ?>
<!-- Free Silktide Cookie Consent Manager -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/cookieconsent@3/build/cookieconsent.min.css">
<script src="https://cdn.jsdelivr.net/npm/cookieconsent@3/build/cookieconsent.min.js" data-cfasync="false"></script>
<script>
window.addEventListener('load', function() {
    if (typeof window.cookieconsent !== 'undefined') {
        window.cookieconsent.initialise({
            palette: {
                popup: { background: '#1e293b', text: '#f8fafc' },
                button: { background: '#0d6efd', text: '#ffffff' }
            },
            theme: 'classic',
            position: 'bottom-right',
            content: {
                message: <?= json_encode($silktideConsentMessage) ?>,
                dismiss: 'Got it',
                link: <?= !empty($silktidePolicyUrl) ? json_encode('Learn more') : 'null' ?>,
                href: <?= !empty($silktidePolicyUrl) ? json_encode($silktidePolicyUrl) : 'null' ?>
            }
        });
    }
});
</script>
<!-- End Free Silktide Cookie Consent Manager -->
<?php endif; ?>
