<?php
/**
 * @file tags.php
 * @description API endpoint for creating custom tags, assigning tags to issue occurrences,
 * and previewing/removing tag rules.
 */
require_once __DIR__ . '/../includes/init.php';

use App\Database;
use App\TagRepository;
use App\ViolationRepository;

$auth = getAuth();
$auth->requireLogin();

header('Content-Type: application/json');

$db = getDatabase();
$tagRepo = new TagRepository($db);
$violationRepo = new ViolationRepository($db);

$action = $_REQUEST['action'] ?? 'list';
$siteId = isset($_REQUEST['site_id']) ? (int)$_REQUEST['site_id'] : null;

try {
    if ($action === 'list') {
        $tags = $tagRepo->getTagsForSite($siteId);
        echo json_encode([
            'success' => true,
            'tags' => $tags
        ]);
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Method Not Allowed']);
        exit;
    }

    if ($action === 'create_tag') {
        $name = trim($_POST['name'] ?? '');
        $slug = trim($_POST['slug'] ?? '');
        $color = trim($_POST['color'] ?? '#0d6efd');
        $tagScope = $_POST['tag_scope'] ?? 'site'; // 'site' or 'system'
        $description = trim($_POST['description'] ?? '');

        if (empty($name)) {
            echo json_encode(['success' => false, 'error' => 'Tag name is required']);
            exit;
        }

        if (empty($slug)) {
            $slug = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $name));
        }

        $tagSiteId = ($tagScope === 'system') ? null : $siteId;
        $tagId = $tagRepo->createTag($name, $slug, $color, $tagSiteId, $description);

        if ($tagId) {
            echo json_encode([
                'success' => true,
                'tag' => [
                    'id' => $tagId,
                    'site_id' => $tagSiteId,
                    'name' => $name,
                    'slug' => $slug,
                    'color' => $color,
                    'description' => $description
                ]
            ]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Failed to create tag or tag already exists']);
        }
        exit;
    }

    if ($action === 'preview' || $action === 'add_rule') {
        $tagSlug = trim($_POST['tag_slug'] ?? '');
        $hash = trim($_POST['hash'] ?? '');
        $scope = $_POST['scope'] ?? 'instance'; // instance, page, site
        $pageId = (int)($_POST['page_id'] ?? 0);
        $pageUrl = $_POST['page_url'] ?? null;
        $issueCode = $_POST['issue_code'] ?? null;
        $cssSelector = !empty($_POST['css_selector']) ? trim($_POST['css_selector']) : null;
        $userId = $_SESSION['user_id'] ?? null;

        if (!$siteId || !$tagSlug || !$hash) {
            echo json_encode(['success' => false, 'error' => 'Missing required fields (site_id, tag_slug, hash)']);
            exit;
        }

        if ($action === 'preview') {
            // Count matching issues
            $issuesSql = "SELECT COUNT(*) as affected FROM issues i JOIN pages p ON i.page_id = p.id WHERE p.site_id = ?";
            $params = [$siteId];

            if ($scope === 'instance' && empty($cssSelector)) {
                $issuesSql .= " AND i.match_hash = ?";
                $params[] = $hash;
                if ($pageId > 0) {
                    $issuesSql .= " AND i.page_id = ?";
                    $params[] = $pageId;
                }
            } elseif ($scope === 'page' && empty($cssSelector)) {
                if ($pageId > 0) {
                    $issuesSql .= " AND i.page_id = ?";
                    $params[] = $pageId;
                } elseif ($pageUrl) {
                    $issuesSql .= " AND p.url = ?";
                    $params[] = $pageUrl;
                }
                if ($issueCode) {
                    $issuesSql .= " AND i.code = ?";
                    $params[] = $issueCode;
                }
            } elseif ($scope === 'site' && empty($cssSelector)) {
                if ($issueCode) {
                    $issuesSql .= " AND i.code = ?";
                    $params[] = $issueCode;
                }
            }

            if (!empty($cssSelector)) {
                // Selector matching requires checking distinct selectors
                $chk = $db->getPdo()->prepare("SELECT i.selector, i.page_id, p.url FROM issues i JOIN pages p ON i.page_id = p.id WHERE p.site_id = ?");
                $chk->execute([$siteId]);
                $rows = $chk->fetchAll(PDO::FETCH_ASSOC);
                $matchedCount = 0;
                foreach ($rows as $r) {
                    if ($scope === 'page' && $pageId > 0 && (int)$r['page_id'] !== $pageId) continue;
                    if ($scope === 'page' && $pageUrl && $r['url'] !== $pageUrl) continue;
                    if (ViolationRepository::matchSelector($r['selector'] ?? '', $cssSelector)) {
                        $matchedCount++;
                    }
                }
                echo json_encode(['success' => true, 'affected_issues' => $matchedCount]);
                exit;
            }

            $stmt = $db->getPdo()->prepare($issuesSql);
            $stmt->execute($params);
            $count = (int)$stmt->fetchColumn();

            echo json_encode(['success' => true, 'affected_issues' => $count]);
            exit;
        }

        if ($action === 'add_rule') {
            $success = $tagRepo->addTagRule([
                'site_id' => $siteId,
                'tag_slug' => $tagSlug,
                'scope' => $scope,
                'match_hash' => $hash,
                'page_id' => $pageId,
                'page_url' => $pageUrl,
                'issue_code' => $issueCode,
                'css_selector' => $cssSelector,
                'user_id' => $userId
            ]);

            echo json_encode(['success' => $success]);
            exit;
        }
    }

    if ($action === 'remove_rule') {
        $tagSlug = trim($_POST['tag_slug'] ?? '');
        $hash = trim($_POST['hash'] ?? '');
        $scope = $_POST['scope'] ?? null;

        if (!$siteId || !$tagSlug || !$hash) {
            echo json_encode(['success' => false, 'error' => 'Missing required fields']);
            exit;
        }

        $success = $tagRepo->removeTagRule($siteId, $hash, $tagSlug, $scope);
        echo json_encode(['success' => $success]);
        exit;
    }

    echo json_encode(['success' => false, 'error' => 'Invalid action']);
} catch (\Throwable $e) {
    error_log("Tags API Exception: " . $e->getMessage());
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
