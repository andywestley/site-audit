<?php
/**
 * Modern Analytics & Cookie Consent Head Snippet
 * Powered by Google Consent Mode v2, Google Tag Manager & Silktide Consent Manager
 *
 * Configured via .env variables:
 * - GA4_MEASUREMENT_ID       (e.g., G-XXXXXXXXXX)
 * - GTM_CONTAINER_ID         (e.g., GTM-XXXXXXX)
 * - SILKTIDE_COOKIE_CONSENT  (set to 'true' to enable the modern Silktide Consent Manager)
 * - SILKTIDE_CONSENT_MESSAGE (optional custom text)
 * - SILKTIDE_POLICY_URL      (optional link to privacy / accessibility statement)
 */

$ga4MeasurementId       = trim((string)($_ENV['GA4_MEASUREMENT_ID'] ?? getenv('GA4_MEASUREMENT_ID') ?: ''));
$gtmContainerId         = trim((string)($_ENV['GTM_CONTAINER_ID'] ?? getenv('GTM_CONTAINER_ID') ?: ''));
$silktideConsentEnabled = filter_var($_ENV['SILKTIDE_COOKIE_CONSENT'] ?? getenv('SILKTIDE_COOKIE_CONSENT') ?: false, FILTER_VALIDATE_BOOLEAN);
$silktideConsentMessage = trim((string)($_ENV['SILKTIDE_CONSENT_MESSAGE'] ?? getenv('SILKTIDE_CONSENT_MESSAGE') ?: ''));
$silktidePolicyUrl      = trim((string)($_ENV['SILKTIDE_POLICY_URL'] ?? getenv('SILKTIDE_POLICY_URL') ?: ''));

// If none of analytics, GTM, or Silktide consent is configured, exit early without outputting anything.
if (empty($ga4MeasurementId) && empty($gtmContainerId) && !$silktideConsentEnabled) {
    return;
}
?>

<!-- 1. Google Consent Mode v2 Initialization (Must precede GTM & GA4) -->
<script>
window.dataLayer = window.dataLayer || [];
function gtag(){window.dataLayer.push(arguments);}

// Silktide Consent Manager v2 default state mapping
gtag('consent', 'default', {
    'analytics_storage':     (localStorage.getItem('stcm.consent.analytics') === 'true' || localStorage.getItem('silktideCookieChoice_analytics') === 'true') ? 'granted' : 'denied',
    'ad_storage':            (localStorage.getItem('stcm.consent.marketing') === 'true' || localStorage.getItem('silktideCookieChoice_marketing') === 'true') ? 'granted' : 'denied',
    'ad_user_data':          (localStorage.getItem('stcm.consent.marketing') === 'true' || localStorage.getItem('silktideCookieChoice_marketing') === 'true') ? 'granted' : 'denied',
    'ad_personalization':    (localStorage.getItem('stcm.consent.marketing') === 'true' || localStorage.getItem('silktideCookieChoice_marketing') === 'true') ? 'granted' : 'denied',
    'functionality_storage': (localStorage.getItem('stcm.consent.essential') === 'true' || localStorage.getItem('silktideCookieChoice_necessary') === 'true') ? 'granted' : 'denied',
    'security_storage':      'granted',
    'wait_for_update':       500
});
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

<?php if ($silktideConsentEnabled): ?>
<!-- 4. Silktide Consent Manager v2 Assets & Initializer (Standalone when GTM is not present) -->
<?php if (empty($gtmContainerId)): ?>
<link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
<link rel="stylesheet" id="silktide-consent-manager-css" href="https://cdn.jsdelivr.net/gh/silktide/consent-manager@v2.0.1/silktide-consent-manager.css">
<script src="https://cdn.jsdelivr.net/gh/silktide/consent-manager@v2.0.1/silktide-consent-manager.js"></script>
<style>
#stcm-wrapper {
    --primaryColor: #0d6efd;
    --backgroundColor: #1e293b;
    --textColor: #f8fafc;
    --iconColor: #ffffff;
    --iconBackgroundColor: #0d6efd;
    --fontFamily: 'Inter', system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
}
</style>
<script>
function initSilktideStandalone() {
    if (typeof window.silktideConsentManager !== 'undefined' && typeof window.silktideConsentManager.init === 'function') {
        var bannerDesc = <?= !empty($silktideConsentMessage) ? json_encode('<p>' . htmlspecialchars($silktideConsentMessage, ENT_QUOTES, 'UTF-8') . (!empty($silktidePolicyUrl) ? ' <a href="' . htmlspecialchars($silktidePolicyUrl, ENT_QUOTES, 'UTF-8') . '">Learn more</a>' : '') . '</p>') : 'null' ?>;
        var config = {
            prompt: {
                position: 'bottomRight'
            },
            icon: {
                position: 'bottomLeft'
            },
            consentTypes: [
                {
                    id: 'analytics',
                    label: 'Analytics',
                    description: 'These cookies allow us to count visits and traffic sources to measure and improve site performance.',
                    defaultValue: false,
                    gtag: 'analytics_storage'
                },
                {
                    id: 'marketing',
                    label: 'Marketing',
                    description: 'These cookies may be set to build a profile of your interests and show you relevant content.',
                    defaultValue: false,
                    gtag: ['ad_storage', 'ad_user_data', 'ad_personalization']
                },
                {
                    id: 'essential',
                    label: 'Essential',
                    description: 'These cookies are required for basic site operations and security.',
                    required: true
                }
            ],
            text: {
                prompt: {
                    title: 'We value your privacy',
                    description: bannerDesc || '<p>This website uses cookies and analytics to ensure you get the best experience.<?= !empty($silktidePolicyUrl) ? ' <a href="' . htmlspecialchars($silktidePolicyUrl, ENT_QUOTES, 'UTF-8') . '">Learn more</a>' : '' ?></p>',
                    acceptAllButtonText: 'Allow Cookies',
                    rejectNonEssentialButtonText: 'Decline',
                    preferencesButtonText: 'Preferences'
                }
            }
        };
        window.silktideConsentManager.init(config);
    }
}
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initSilktideStandalone);
} else {
    initSilktideStandalone();
}
</script>
<?php endif; ?>
<!-- End Silktide Consent Manager v2 -->
<?php endif; ?>
