<?php
/**
 * @file RemediationTidyService.php
 * @description Utility service for auditing, cleaning up, and migrating legacy remediation rules.
 * 
 * @package Site Audit\Core
 * @author  Site Audit
 */

namespace App;

use PDO;

class RemediationTidyService {
    private PDO $pdo;

    public function __construct(Database $db) {
        $this->pdo = $db->getPdo();
    }

    /**
     * Known vendor mapping dictionary.
     */
    private const VENDOR_PATTERNS = [
        'judgeme'       => 'JudgeMe Product Reviews',
        'judge.me'      => 'JudgeMe Product Reviews',
        'faire'         => 'Faire Wholesale Widget',
        'shopify'       => 'Shopify Core / Platform',
        'google'        => 'Google Services / Embed',
        'openstreetmap' => 'OpenStreetMap',
        'osm'           => 'OpenStreetMap',
        'trustpilot'    => 'Trustpilot Reviews',
        'klaviyo'       => 'Klaviyo Signup Form'
    ];

    /**
     * Inspect all remediation rules and detect required tidy-up changes.
     *
     * @param int|null $siteId Optional site ID filter.
     * @return array Array of analysis items containing old vs new values.
     */
    public function analyze(?int $siteId = null): array {
        $sql = "SELECT r.*, s.name as site_name 
                FROM remediation_rules r
                LEFT JOIN sites s ON r.site_id = s.id";
        $params = [];
        if ($siteId !== null && $siteId > 0) {
            $sql .= " WHERE r.site_id = ?";
            $params[] = $siteId;
        }
        $sql .= " ORDER BY r.site_id ASC, r.id ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rules = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $changes = [];

        foreach ($rules as $rule) {
            $id = (int)$rule['id'];
            $code = (string)($rule['issue_code'] ?? '');
            $cleanCode = strtolower(trim($code));
            $oldStatus = (string)($rule['new_status'] ?? '');
            $oldJustification = (string)($rule['justification'] ?? '');

            $newStatus = $oldStatus;
            $newJustification = $oldJustification;
            $reasons = [];

            // 1. Reclassify non-accessibility items from wont_fix/disproportionate_burden to internal accepted_risk
            $isNonA11y = (bool)preg_match('/^(brand-|brand-value-|seo-|meta-|og-|nlp-|content-|render-blocking|lighthouse-|insights?-|coga-profane)/i', $cleanCode);
            if ($isNonA11y && in_array($oldStatus, ['wont_fix', 'disproportionate_burden'], true)) {
                $newStatus = 'accepted_risk';
                $reasons[] = 'Reclassify non-accessibility / brand / profanity rule to internal accepted_risk';
            }

            // 2. Normalize legacy wont_fix on true accessibility items to disproportionate_burden (PSBAR Reg 7)
            if (!$isNonA11y && $oldStatus === 'wont_fix') {
                $newStatus = 'disproportionate_burden';
                $reasons[] = 'Upgrade legacy wont_fix status to formal disproportionate_burden';
            }

            // 3. Normalize third_party justifications lacking vendor tag
            if ($oldStatus === 'third_party' || $newStatus === 'third_party') {
                if (!preg_match('/^\[(.*?)\]/s', $oldJustification)) {
                    $detectedVendor = null;
                    foreach (self::VENDOR_PATTERNS as $keyword => $vendorTitle) {
                        if (stripos($oldJustification, $keyword) !== false) {
                            $detectedVendor = $vendorTitle;
                            break;
                        }
                    }

                    if ($detectedVendor !== null) {
                        // If justification was just the vendor keyword (e.g. "Shopify" or "JudgeMe form"), provide clean detail
                        $cleanNote = trim(preg_replace('/\b(' . implode('|', array_keys(self::VENDOR_PATTERNS)) . ')\b/i', '', $oldJustification));
                        $cleanNote = trim(preg_replace('/\s+/', ' ', $cleanNote));
                        if (empty($cleanNote) || in_array(strtolower($cleanNote), ['form', 'widget', 'template', 'navigation', 'link'], true)) {
                            $cleanNote = ucfirst(strtolower($cleanNote ?: 'third-party component'));
                        }
                        $newJustification = "[{$detectedVendor}] " . (empty($cleanNote) ? 'Third-party integration outside direct editorial control.' : $cleanNote);
                        $reasons[] = "Add vendor attribution [{$detectedVendor}]";
                    }
                }
            }

            // 4. Clean up empty justifications for statutory sections
            if (in_array($newStatus, ['disproportionate_burden', 'third_party'], true) && trim($newJustification) === '') {
                $newJustification = ($newStatus === 'third_party')
                    ? '[Third-Party Component] Integration outside direct technical or editorial control.'
                    : 'Documented technical exemption evaluated under PSBAR Regulation 7 disproportionate burden criteria.';
                $reasons[] = 'Populate missing statutory justification placeholder';
            }

            if ($newStatus !== $oldStatus || $newJustification !== $oldJustification) {
                $changes[] = [
                    'id' => $id,
                    'site_id' => (int)$rule['site_id'],
                    'site_name' => $rule['site_name'] ?: "Site #{$rule['site_id']}",
                    'issue_code' => $code,
                    'scope' => $rule['scope'] ?? 'instance',
                    'page_url' => $rule['page_url'] ?? '',
                    'css_selector' => $rule['css_selector'] ?? '',
                    'old_status' => $oldStatus,
                    'new_status' => $newStatus,
                    'old_justification' => $oldJustification,
                    'new_justification' => $newJustification,
                    'reasons' => $reasons
                ];
            }
        }

        return $changes;
    }

    /**
     * Update a single remediation rule with user-approved values.
     *
     * @param int $ruleId
     * @param string $newStatus
     * @param string $newJustification
     * @return bool
     */
    public function updateSingle(int $ruleId, string $newStatus, string $newJustification): bool {
        $stmt = $this->pdo->prepare("UPDATE remediation_rules SET new_status = ?, justification = ? WHERE id = ?");
        return $stmt->execute([$newStatus, $newJustification, $ruleId]);
    }

    /**
     * Delete a single remediation rule and restore matching issues to 'active'.
     *
     * @param int $ruleId
     * @return bool
     */
    public function deleteRule(int $ruleId): bool {
        $stmt = $this->pdo->prepare("SELECT * FROM remediation_rules WHERE id = ?");
        $stmt->execute([$ruleId]);
        $rule = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$rule) {
            return false;
        }

        $this->pdo->beginTransaction();
        try {
            $delStmt = $this->pdo->prepare("DELETE FROM remediation_rules WHERE id = ?");
            $delStmt->execute([$ruleId]);

            // Restore matching issues to 'active' status if tables exist
            $siteId = (int)($rule['site_id'] ?? 0);
            $matchHash = $rule['match_hash'] ?? '';
            $cssSelector = $rule['css_selector'] ?? null;
            $scope = $rule['scope'] ?? 'instance';
            $pageUrl = $rule['page_url'] ?? null;

            try {
                if (!empty($cssSelector)) {
                    $sql = "UPDATE issues SET status = 'active' WHERE selector = ? AND page_id IN (SELECT id FROM pages WHERE site_id = ?)";
                    $params = [$cssSelector, $siteId];
                } elseif (!empty($matchHash)) {
                    $sql = "UPDATE issues SET status = 'active' WHERE match_hash = ? AND page_id IN (SELECT id FROM pages WHERE site_id = ?)";
                    $params = [$matchHash, $siteId];
                } else {
                    $sql = null;
                }

                if ($sql) {
                    if (($scope === 'page' || $scope === 'instance') && !empty($pageUrl)) {
                        $sql .= " AND page_id IN (SELECT id FROM pages WHERE url = ?)";
                        $params[] = $pageUrl;
                    }
                    $this->pdo->prepare($sql)->execute($params);
                }
            } catch (\Throwable $ignored) {
                // Table might not exist in isolated test environments
            }

            $this->pdo->commit();
            return true;
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Delete multiple remediation rules and restore their issues.
     *
     * @param array $ruleIds
     * @return int Count of deleted rules.
     */
    public function deleteBatch(array $ruleIds): int {
        $count = 0;
        foreach ($ruleIds as $id) {
            $id = (int)$id;
            if ($id > 0 && $this->deleteRule($id)) {
                $count++;
            }
        }
        return $count;
    }

    /**
     * Update specific user-approved rules in an atomic transaction.
     *
     * @param array $approvedUpdates Array of ['id' => int, 'status' => string, 'justification' => string]
     * @return int Number of updated rules.
     */
    public function applyApproved(array $approvedUpdates): int {
        if (empty($approvedUpdates)) return 0;
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("UPDATE remediation_rules SET new_status = ?, justification = ? WHERE id = ?");
            $count = 0;
            foreach ($approvedUpdates as $up) {
                $id = (int)($up['id'] ?? 0);
                if ($id <= 0) continue;
                $status = (string)($up['status'] ?? 'remediated');
                $justification = (string)($up['justification'] ?? '');
                $stmt->execute([$status, $justification, $id]);
                $count++;
            }
            $this->pdo->commit();
            return $count;
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Apply all proposed changes in an atomic database transaction.
     *
     * @param int|null $siteId Optional site ID filter.
     * @return array Summary of applied updates.
     */
    public function apply(?int $siteId = null): array {
        $changes = $this->analyze($siteId);
        if (empty($changes)) {
            return [
                'success' => true,
                'count' => 0,
                'message' => 'No legacy remediation rules required updating.'
            ];
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("UPDATE remediation_rules SET new_status = ?, justification = ? WHERE id = ?");

            $updatedCount = 0;
            foreach ($changes as $item) {
                $stmt->execute([
                    $item['new_status'],
                    $item['new_justification'],
                    $item['id']
                ]);
                $updatedCount++;
            }

            $this->pdo->commit();

            return [
                'success' => true,
                'count' => $updatedCount,
                'items' => $changes,
                'message' => "Successfully updated {$updatedCount} remediation rule(s)."
            ];
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            return [
                'success' => false,
                'count' => 0,
                'error' => $e->getMessage()
            ];
        }
    }
}
