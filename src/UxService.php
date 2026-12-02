<?php
namespace App;

/**
 * UxService
 * Handles human-readable rule descriptions, pillar categorization,
 * recommended solutions, and actionable code suggestions for the UX Heuristics Engine.
 */
class UxService {

    /**
     * Get the UX pillar category for a rule.
     *
     * @param string $code
     * @return string
     */
    public function getPillar(string $code): string {
        switch ($code) {
            case 'ux-inputmode-missing':
            case 'ux-autocomplete-missing':
            case 'ux-password-toggle-missing':
            case 'ux-inline-help-missing':
            case 'ux-paste-disabled':
            case 'ux-placeholder-as-label':
                return 'Form & Input Usability';

            case 'ux-active-nav-missing':
            case 'ux-scroll-escape-missing':
            case 'ux-false-affordance':
            case 'ux-external-link-cue':
            case 'ux-target-touch-size':
                return 'Navigation & Wayfinding';

            case 'ux-modal-escape-missing':
            case 'ux-destructive-unconfirmed':
            case 'ux-search-echo-missing':
                return 'User Freedom & Safety';

            case 'ux-prechecked-consent':
            case 'ux-confirmshaming':
            case 'ux-asymmetric-cta':
            case 'ux-deceptive-asymmetry':
                return 'Ethical UX & Deceptive Design';

            default:
                return 'General Usability';
        }
    }

    /**
     * Get a human-readable title for the UX issue.
     *
     * @param string $code
     * @param array $metadata
     * @return string
     */
    public function getTitle(string $code, array $metadata = []): string {
        switch ($code) {
            case 'ux-inputmode-missing':
                $mode = $metadata['recommendedInputmode'] ?? '';
                return $mode ? "Missing inputmode=\"$mode\" on mobile input" : "Missing inputmode attribute on mobile input";

            case 'ux-autocomplete-missing':
                $token = $metadata['recommendedAutocomplete'] ?? '';
                return $token ? "Missing standard autocomplete=\"$token\" token" : "Missing standard HTML5 autocomplete token";

            case 'ux-password-toggle-missing':
                return "Password field lacks show/hide visibility toggle";

            case 'ux-active-nav-missing':
                return "Primary navigation lacks active page indicator";

            case 'ux-scroll-escape-missing':
                return "Long scroll page missing sticky nav or back-to-top escape";

            case 'ux-false-affordance':
                return "False affordance: non-interactive element styled like a button/link";

            case 'ux-external-link-cue':
                return "External link opening in new window lacks visual cue";

            case 'ux-modal-escape-missing':
                return "Modal overlay dialog lacks clear dismissal button";

            case 'ux-destructive-unconfirmed':
                $label = $metadata['actionLabel'] ?? '';
                return $label ? "Destructive action (\"$label\") missing confirmation step" : "Destructive action missing confirmation step";

            case 'ux-prechecked-consent':
                return "Marketing / optional consent checkbox is pre-checked";

            case 'ux-confirmshaming':
                return "Decline action uses manipulative or guilt-inducing copy";

            case 'ux-paste-disabled':
                $field = $metadata['fieldName'] ?? '';
                return $field ? "Clipboard paste blocked on input ($field)" : "Clipboard paste blocked on input";

            case 'ux-placeholder-as-label':
                $field = $metadata['fieldName'] ?? '';
                return $field ? "Input ($field) relies solely on placeholder as label" : "Input relies solely on placeholder as label";

            case 'ux-target-touch-size':
                $size = isset($metadata['width'], $metadata['height']) ? " ({$metadata['width']}x{$metadata['height']}px)" : '';
                return "Sub-standard touch target size$size (< 24x24px)";

            case 'ux-deceptive-asymmetry':
            case 'ux-asymmetric-cta':
                return "Asymmetric choice architecture (visual interference)";

            default:
                return "UX Heuristic Finding: $code";
        }
    }

    /**
     * Get why this issue matters / user impact summary.
     *
     * @param string $code
     * @return string
     */
    public function getImpactSummary(string $code): string {
        switch ($code) {
            case 'ux-inputmode-missing':
                return "Mobile users are forced to manually switch keyboards when entering numeric or phone data, increasing typos and form abandonment.";

            case 'ux-autocomplete-missing':
                return "Browsers cannot autofill address or contact details, forcing repetitive manual data entry and increasing checkout friction.";

            case 'ux-password-toggle-missing':
                return "Masked passwords cannot be checked for typos, leading to failed login attempts and frustrating account lockouts.";

            case 'ux-active-nav-missing':
                return "Users lose orientation (\"You Are Here\" wayfinding) and cannot tell which section of the site they are currently browsing.";

            case 'ux-scroll-escape-missing':
                return "Deep vertical pages cause scroll fatigue when users must swipe or scroll thousands of pixels to access navigation or footer links.";

            case 'ux-false-affordance':
                return "Users click or tap on elements expecting an action or link, creating dead clicks and cognitive confusion.";

            case 'ux-external-link-cue':
                return "Users are unexpectedly navigated away from the website or encounter unexpected new browser tabs without warning.";

            case 'ux-modal-escape-missing':
                return "Users feel trapped inside modals, lightboxes, or popups when they cannot locate an immediate, accessible close button.";

            case 'ux-destructive-unconfirmed':
                return "Accidental clicks or fat-finger taps can permanently delete user data or cancel services without a recovery window.";

            case 'ux-prechecked-consent':
                return "Pre-selected checkboxes trick users into subscribing to marketing emails or add-ons (deceptive design / GDPR compliance risk).";

            case 'ux-confirmshaming':
                return "Manipulative opt-out copy creates negative brand sentiment and damages customer trust.";

            case 'ux-paste-disabled':
                return "Blocking clipboard paste breaks password managers, dramatically increases typo rates, and reduces checkout completion.";

            case 'ux-placeholder-as-label':
                return "Placeholders vanish once the user begins typing, straining working memory and increasing form submission errors.";

            case 'ux-target-touch-size':
                return "Small touch controls cause accidental mis-taps and user frustration on mobile devices and touchscreens.";

            case 'ux-deceptive-asymmetry':
            case 'ux-asymmetric-cta':
                return "Visual interference steers users away from neutral choices by diminishing the visual prominence of decline options, violating FTC and EU Fair Choice regulations.";

            default:
                return "Reduces user satisfaction, increases cognitive friction, and elevates drop-off rates across key journeys.";
        }
    }

    /**
     * Get the recommended solution for the UX occurrence.
     *
     * @param string $code
     * @param array $metadata
     * @return string
     */
    public function getRecommendedSolution(string $code, array $metadata = []): string {
        switch ($code) {
            case 'ux-inputmode-missing':
                $mode = $metadata['recommendedInputmode'] ?? 'numeric';
                return "Add inputmode=\"$mode\" to the input element so mobile browsers automatically display the correct soft keyboard layout.";

            case 'ux-autocomplete-missing':
                $token = $metadata['recommendedAutocomplete'] ?? 'email';
                return "Add autocomplete=\"$token\" to enable one-tap browser autofill for faster and error-free form completion.";

            case 'ux-password-toggle-missing':
                return "Add a toggle button (e.g. eye icon with aria-label=\"Show password\") adjacent to the input that switches type between 'password' and 'text'.";

            case 'ux-active-nav-missing':
                return "Add aria-current=\"page\" and an .active CSS class to the navigation link representing the current page URL.";

            case 'ux-scroll-escape-missing':
                return "Implement a sticky header/nav (position: sticky) or add a smooth floating 'Back to top' button that appears after scrolling.";

            case 'ux-false-affordance':
                return "Remove cursor: pointer from static text/cards, or convert the element to an accessible <button> or <a> if it is intended to be clickable.";

            case 'ux-external-link-cue':
                return "Add a small external link icon (e.g. <i class=\"bi bi-box-arrow-up-right\"></i>) and descriptive title/aria-label indicating the link opens in a new window.";

            case 'ux-modal-escape-missing':
                return "Add an explicit close button with aria-label=\"Close modal\" and ensure pressing the Escape key dismisses the dialog.";

            case 'ux-destructive-unconfirmed':
                return "Wrap destructive actions in a confirmation modal or require a two-step confirmation before executing the permanent action.";

            case 'ux-prechecked-consent':
                return "Leave marketing, newsletter, and optional add-on checkboxes unchecked by default, allowing users to explicitly opt in.";

            case 'ux-confirmshaming':
                return "Replace manipulative rejection copy with clear, neutral decline options such as 'No thanks', 'Maybe later', or 'Skip'.";

            case 'ux-paste-disabled':
                return "Remove onpaste blocking handlers or preventDefault listeners to ensure password managers and clipboard paste operate freely.";

            case 'ux-placeholder-as-label':
                return "Provide a persistent visible <label for=\"...\"> or floating label wrapper instead of relying solely on placeholder text.";

            case 'ux-target-touch-size':
                return "Enlarge interactive targets to at least 24×24px (minimum) and preferably 44×44px with adequate spacing to prevent mis-taps.";

            case 'ux-deceptive-asymmetry':
            case 'ux-asymmetric-cta':
                return "Provide equal visual prominence between affirmative and decline choices with balanced button styling and clear contrast.";

            default:
                return "Review the element to align with standard user experience and usability guidelines.";
        }
    }

    /**
     * Get specific suggestions/code snippets.
     *
     * @param string $code
     * @param array $metadata
     * @return array
     */
    public function getSuggestions(string $code, array $metadata = []): array {
        switch ($code) {
            case 'ux-inputmode-missing':
                $mode = $metadata['recommendedInputmode'] ?? 'numeric';
                return [
                    "Add inputmode=\"$mode\" to trigger numeric/phone keyboard.",
                    "Ensure appropriate pattern attribute is set if regex validation is required."
                ];

            case 'ux-autocomplete-missing':
                $token = $metadata['recommendedAutocomplete'] ?? 'email';
                return [
                    "Add autocomplete=\"$token\" attribute to the input tag.",
                    "Ensure form has a descriptive name or id attribute."
                ];

            case 'ux-password-toggle-missing':
                return [
                    "Add an eye icon toggle button to reveal password text on demand.",
                    "Ensure toggle updates input type from 'password' to 'text' dynamically."
                ];

            case 'ux-active-nav-missing':
                return [
                    "Add aria-current=\"page\" to the link matching the current route.",
                    "Apply an active CSS style (e.g. underline, bold, or highlight) to reinforce visual wayfinding."
                ];

            case 'ux-scroll-escape-missing':
                return [
                    "Add a floating 'Back to Top' button that appears when scrolled past 600px.",
                    "Or set position: sticky; top: 0; on the main header/navbar."
                ];

            case 'ux-false-affordance':
                return [
                    "Remove cursor: pointer; from non-interactive elements.",
                    "If the element is clickable, wrap it in a <button> or <a> tag."
                ];

            case 'ux-external-link-cue':
                return [
                    "Add an external link indicator icon alongside the link text.",
                    "Add aria-label=\"... (opens in new tab)\" or title attribute for screen reader context."
                ];

            case 'ux-modal-escape-missing':
                return [
                    "Add <button type=\"button\" class=\"btn-close\" aria-label=\"Close\"></button> inside the modal header.",
                    "Add keydown event listener for the Escape key."
                ];

            case 'ux-destructive-unconfirmed':
                return [
                    "Trigger a confirmation dialog ('Are you sure you want to delete this?') before submitting.",
                    "Provide an undo toast message if the action is destructive."
                ];

            case 'ux-prechecked-consent':
                return [
                    "Remove the checked attribute from the marketing checkbox.",
                    "Ensure consent requires active, affirmative user interaction."
                ];

            case 'ux-confirmshaming':
                return [
                    "Change decline button text to neutral copy: 'No thanks' or 'Dismiss'.",
                    "Avoid emotionally loaded copy ('I don't like saving money')."
                ];

            case 'ux-paste-disabled':
                return [
                    "Remove onpaste=\"return false;\" and any preventDefault() paste interception.",
                    "Ensure password managers and autofill tools can interact freely with form inputs."
                ];

            case 'ux-placeholder-as-label':
                return [
                    "Add a persistent <label for=\"...\"> element linked to the input's ID.",
                    "Use a Bootstrap .form-floating wrapper if compact inline layout is desired."
                ];

            case 'ux-target-touch-size':
                return [
                    "Increase element padding or set min-width and min-height to 44×44px (minimum 24×24px).",
                    "Maintain at least 8px clearance between adjacent interactive touch targets."
                ];

            case 'ux-deceptive-asymmetry':
            case 'ux-asymmetric-cta':
                return [
                    "Style decline options as clear, visible buttons (e.g. .btn-outline-secondary) alongside the affirmative button.",
                    "Avoid demoting decline choices to faint, low-contrast, or unstyled text links."
                ];

            default:
                return [];
        }
    }
}
