<?php
namespace App;

use PDO;

class JourneyRepository {
    private $pdo;

    public function __construct(PDO $pdo) {
        $this->pdo = $pdo;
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

    public function delete($id) {
        $stmt = $this->pdo->prepare("DELETE FROM user_journeys WHERE id = ?");
        return $stmt->execute([$id]);
    }
}
