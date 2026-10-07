<?php
/**
 * Analytics Head Snippet (Google Consent Mode v2, GA4, GTM, Silktide Cookie Consent)
 *
 * Configured via .env variables:
 * - GA4_MEASUREMENT_ID       (e.g., G-XXXXXXXXXX)
 * - GTM_CONTAINER_ID         (e.g., GTM-XXXXXXX)
 * - SILKTIDE_COOKIE_CONSENT  (set to 'true' to enable the free Silktide Cookie Consent banner)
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

<!-- 1. Google Consent Mode v2 Initialization (Must precede GTM & GA4) -->
<script>
window.dataLayer = window.dataLayer || [];
function gtag(){window.dataLayer.push(arguments);}
<?php if ($silktideConsentEnabled || !empty($silktideSiteId)): ?>
// Default consent state: denied until visitor grants consent via Silktide banner
gtag('consent', 'default', {
    'analytics_storage': 'denied',
    'ad_storage': 'denied',
    'ad_user_data': 'denied',
    'ad_personalization': 'denied',
    'wait_for_update': 500
});
<?php endif; ?>
</script>

<?php if (!empty($gtmContainerId)): ?>
<!-- 2. Google Tag Manager Container -->
<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':
new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],
j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src=
'https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);
})(window,document,'script','dataLayer','<?= htmlspecialchars($gtmContainerId, ENT_QUOTES, 'UTF-8') ?>');</script>
<!-- End Google Tag Manager -->
<?php endif; ?>

<?php if (!empty($ga4MeasurementId)): ?>
<!-- 3. Direct Google Analytics 4 Tag (if not managed via GTM) -->
<script async src="https://www.googletagmanager.com/gtag/js?id=<?= htmlspecialchars($ga4MeasurementId, ENT_QUOTES, 'UTF-8') ?>"></script>
<script>
  gtag('js', new Date());
  gtag('config', '<?= htmlspecialchars($ga4MeasurementId, ENT_QUOTES, 'UTF-8') ?>');
</script>
<!-- End Google Analytics 4 -->
<?php endif; ?>

<?php if ($silktideConsentEnabled || !empty($silktideSiteId)): ?>
<!-- 4. Free Silktide Cookie Consent Manager with Google Consent Mode v2 Integration -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/cookieconsent@3/build/cookieconsent.min.css">
<script src="https://cdn.jsdelivr.net/npm/cookieconsent@3/build/cookieconsent.min.js" data-cfasync="false"></script>
<script>
window.addEventListener('load', function() {
    if (typeof window.cookieconsent === 'undefined') return;

    function updateConsentState(granted) {
        var status = granted ? 'granted' : 'denied';
        if (typeof window.gtag === 'function') {
            window.gtag('consent', 'update', {
                'analytics_storage': status,
                'ad_storage': status,
                'ad_user_data': status,
                'ad_personalization': status
            });
        }
        window.dataLayer = window.dataLayer || [];
        window.dataLayer.push({
            'event': 'cookie_consent_update',
            'consent_status': status
        });
    }

    window.cookieconsent.initialise({
        palette: {
            popup: { background: '#1e293b', text: '#f8fafc' },
            button: { background: '#0d6efd', text: '#ffffff' }
        },
        theme: 'classic',
        position: 'bottom-right',
        type: 'opt-in',
        content: {
            message: <?= json_encode($silktideConsentMessage) ?>,
            dismiss: 'Decline',
            allow: 'Allow Cookies',
            link: <?= !empty($silktidePolicyUrl) ? json_encode('Learn more') : 'null' ?>,
            href: <?= !empty($silktidePolicyUrl) ? json_encode($silktidePolicyUrl) : 'null' ?>
        },
        onInitialise: function(status) {
            if (this.hasConsented()) {
                updateConsentState(true);
            }
        },
        onStatusChange: function(status, chosenBefore) {
            updateConsentState(this.hasConsented());
        }
    });
});
</script>
<!-- End Free Silktide Cookie Consent Manager -->
<?php endif; ?>
