<?php
/**
 * @file JourneyRepository.php
 * @description Manages user journey definitions and their associated "Zombie" pages.
 * 
 * @package Site Audit\Repositories
 * @author  Site Audit
 */

namespace App;

use PDO;

/**
 * User Journey Repository
 */
class JourneyRepository {
    /** @var \PDO The database connection. */
    private $pdo;

    public function __construct(PDO $pdo) {
        $this->pdo = $pdo;
    }

    public function getJourneySiteId(int $journeyId): ?int {
        $stmt = $this->pdo->prepare("SELECT site_id FROM user_journeys WHERE id = ?");
        $stmt->execute([$journeyId]);
        $val = $stmt->fetchColumn();
        return $val !== false ? (int)$val : null;
    }

    public function getJourneyIdsBySite(int $siteId): array {
        $stmt = $this->pdo->prepare("SELECT id FROM user_journeys WHERE site_id = ?");
        $stmt->execute([$siteId]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function getAllJourneyMappings(): array {
        $stmt = $this->pdo->query("SELECT id, site_id FROM user_journeys");
        return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    public function getAllForSite($siteId) {
        $stmt = $this->pdo->prepare("SELECT * FROM user_journeys WHERE site_id = ? ORDER BY name ASC");
        $stmt->execute([$siteId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getById($id) {
        $stmt = $this->pdo->prepare("SELECT * FROM user_journeys WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function create($siteId, $name, $description, $steps, $cookieStrategy = 'default') {
        // Validation: Ensure steps is valid JSON
        if (!is_array($steps)) {
            $steps = json_decode($steps, true);
        }
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \Exception("Invalid JSON for steps");
        }
        
        $jsonSteps = json_encode($steps);

        $stmt = $this->pdo->prepare("
            INSERT INTO user_journeys (site_id, name, description, steps, cookie_strategy, created_at, updated_at) 
            VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
        ");
        return $stmt->execute([$siteId, $name, $description, $jsonSteps, $cookieStrategy ?? 'default']);
    }

    public function update($id, $name, $description, $steps, $cookieStrategy = 'default') {
        // Validation
        if (!is_array($steps)) {
            $steps = json_decode($steps, true);
        }
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \Exception("Invalid JSON for steps");
        }
        
        $jsonSteps = json_encode($steps);

        $stmt = $this->pdo->prepare("
            UPDATE user_journeys 
            SET name = ?, description = ?, steps = ?, cookie_strategy = ?, updated_at = CURRENT_TIMESTAMP 
            WHERE id = ?
        ");
        return $stmt->execute([$name, $description, $jsonSteps, $cookieStrategy ?? 'default', $id]);
    }

    public function delete($id, $siteId = null) {
        // 1. Get the journey to know its site_id (if not provided)
        $j = $this->getById($id);
        if (!$j) return false;
        
        $sId = $siteId ?? $j['site_id'];

        // 2. Delete the journey
        $stmt = $this->pdo->prepare("DELETE FROM user_journeys WHERE id = ?");
        $success = $stmt->execute([$id]);

        if ($success) {
            // 3. Clean up the "Zombie" page associated with this journey
            $jUrl = "JOURNEY:" . $id;
            // Note: We use site_id to be extra safe
            $stmtPage = $this->pdo->prepare("DELETE FROM pages WHERE url = ? AND site_id = ?");
            $stmtPage->execute([$jUrl, $sId]);
        }

        return $success;
    }

    public function deleteMultiple(array $ids, $siteId = null) {
        if (empty($ids)) return true;
        
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        
        // 1. Delete Journeys
        $sqlJ = "DELETE FROM user_journeys WHERE id IN ($placeholders)";
        if ($siteId) {
            $sqlJ .= " AND site_id = ?";
            $paramsJ = array_merge($ids, [$siteId]);
        } else {
            $paramsJ = $ids;
        }
        $stmtJ = $this->pdo->prepare($sqlJ);
        $stmtJ->execute($paramsJ);

        // 2. Delete Associated Pages
        // Each journey has a page with URL "JOURNEY:ID"
        foreach ($ids as $id) {
            $jUrl = "JOURNEY:" . $id;
            $sqlP = "DELETE FROM pages WHERE url = ?";
            $paramsP = [$jUrl];
            if ($siteId) {
                $sqlP .= " AND site_id = ?";
                $paramsP[] = $siteId;
            }
            $stmtP = $this->pdo->prepare($sqlP);
            $stmtP->execute($paramsP);
        }

        return true;
    }
}
