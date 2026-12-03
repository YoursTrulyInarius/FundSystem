<?php
// controllers/PublicController.php
require_once 'core/Database.php';
require_once 'models/AnnualDocuments.php';

class PublicController {

    public static function getBarangayNames(PDO $db): array {
        $stmt = $db->query("
            SELECT TRIM(REPLACE(barangay_name, 'Barangay ', '')) AS barangay_name
            FROM users
            WHERE role = 'sk_admin'
              AND barangay_name IS NOT NULL
              AND TRIM(barangay_name) <> ''
            UNION
            SELECT TRIM(REPLACE(barangay_name, 'Barangay ', '')) AS barangay_name
            FROM barangay_profiles
            WHERE barangay_name IS NOT NULL
              AND TRIM(barangay_name) <> ''
            ORDER BY barangay_name
        ");

        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function index() {
        $database = new Database();
        $db = $database->connect();

        // 1. Fetch all ongoing and completed projects with barangay & owner info
        $query = "SELECT p.*, u.barangay_name, u.full_name AS project_owner 
                  FROM projects p 
                  LEFT JOIN users u ON p.user_id = u.id 
                  WHERE p.status IN ('ongoing', 'completed') 
                  ORDER BY p.created_at DESC";
        $stmt = $db->prepare($query);
        $stmt->execute();
        $projects = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Fetch project milestones
        $project_ids = array_column($projects, 'id');
        $milestones_by_project = [];
        if (!empty($project_ids)) {
            $inIds = implode(',', array_map('intval', $project_ids));
            $mStmt = $db->query("SELECT * FROM project_milestones WHERE project_id IN ($inIds) ORDER BY FIELD(stage, 'planning', 'lydo_approved', 'sk_fed_approved', 'final')");
            while ($m = $mStmt->fetch(PDO::FETCH_ASSOC)) {
                $milestones_by_project[$m['project_id']][] = $m;
            }
        }

        // 2. Fetch ALL transactions for public transparency
        $txQuery = "SELECT t.*, p.title as project_title, u.barangay_name 
                    FROM transactions t 
                    LEFT JOIN projects p ON t.project_id = p.id 
                    LEFT JOIN users u ON p.user_id = u.id 
                    ORDER BY t.created_at DESC";
        $txStmt = $db->prepare($txQuery);
        $txStmt->execute();
        $transactions = $txStmt->fetchAll(PDO::FETCH_ASSOC);

        // 3. Fetch live summary statistics for the hero section
        $countQuery = "SELECT
                (SELECT COUNT(*) FROM projects WHERE status IN ('ongoing', 'completed')) AS total_projects,
                (SELECT COUNT(*) FROM transactions WHERE status = 'recorded') AS recorded_transactions";
        $countStmt = $db->prepare($countQuery);
        $countStmt->execute();
        $liveStats = $countStmt->fetch(PDO::FETCH_ASSOC);
        $total_projects = (int) ($liveStats['total_projects'] ?? 0);
        $recorded_transactions = (int) ($liveStats['recorded_transactions'] ?? 0);
        $barangayNames = self::getBarangayNames($db);
        $barangay_count = count($barangayNames);

        // 4. Fetch barangay profiles (uploaded cover images, taglines)
        $bpStmt = $db->query("SELECT * FROM barangay_profiles");
        $profiles_by_bname = [];
        while ($bp = $bpStmt->fetch(PDO::FETCH_ASSOC)) {
            $bClean = trim(str_replace('Barangay ', '', $bp['barangay_name']));
            $profiles_by_bname[$bClean] = $bp;
        }

        // 5. Fetch SK Officials by barangay
        $skStmt = $db->query("SELECT id, full_name, email, barangay_name FROM users WHERE role = 'sk_admin'");
        $officials_by_bname = [];
        while ($sk = $skStmt->fetch(PDO::FETCH_ASSOC)) {
            $bClean = trim(str_replace('Barangay ', '', $sk['barangay_name'] ?? ''));
            if ($bClean !== '') {
                $officials_by_bname[$bClean] = $sk;
            }
        }

        // 6. Fetch comments / feedback grouped by barangay
        $fbStmt = $db->query("SELECT f.*, COALESCE(f.barangay_name, u.barangay_name) as effective_barangay 
                             FROM feedback f 
                             LEFT JOIN projects p ON f.project_id = p.id 
                             LEFT JOIN users u ON p.user_id = u.id 
                             ORDER BY f.created_at DESC");
        $feedback_by_bname = [];
        while ($fb = $fbStmt->fetch(PDO::FETCH_ASSOC)) {
            $eff = trim(str_replace('Barangay ', '', $fb['effective_barangay'] ?? ''));
            if ($eff !== '') {
                $feedback_by_bname[$eff][] = $fb;
            }
        }

        // 7. Group projects and financial stats by barangay
        $projects_by_bname = [];
        $budget_by_bname = [];
        $recorded_by_bname = [];

        foreach ($projects as $p) {
            $bClean = trim(str_replace('Barangay ', '', $p['barangay_name'] ?? ''));
            if ($bClean !== '') {
                $p['milestones'] = $milestones_by_project[$p['id']] ?? [];
                $projects_by_bname[$bClean][] = $p;
                $budget_by_bname[$bClean] = ($budget_by_bname[$bClean] ?? 0) + (float)$p['budget'];
            }
        }

        foreach ($transactions as $t) {
            if ($t['status'] === 'recorded') {
                $bClean = trim(str_replace('Barangay ', '', $t['barangay_name'] ?? ''));
                if ($bClean !== '') {
                    $recorded_by_bname[$bClean] = ($recorded_by_bname[$bClean] ?? 0) + (float)$t['amount'];
                }
            }
        }

        // 8. Build the public dataset from current SK accounts and barangay profiles.
        $barangayCards = [];
        foreach ($barangayNames as $bname) {
            $bOfficial = $officials_by_bname[$bname] ?? null;

            $bProjects = $projects_by_bname[$bname] ?? [];
            $bProfile  = $profiles_by_bname[$bname] ?? null;
            $bFeedback = $feedback_by_bname[$bname] ?? [];

            $totBudget = $budget_by_bname[$bname] ?? 0;
            $recAmount = $recorded_by_bname[$bname] ?? 0;
            $utilRate  = $totBudget > 0 ? round(($recAmount / $totBudget) * 100, 1) : 0;

            $customBenefits = json_decode($bProfile['community_benefits'] ?? '', true);
            $benefits = $this->generateBenefits(is_array($customBenefits) ? $customBenefits : []);

            $barangayCards[] = [
                'name' => $bname,
                'display_name' => 'Barangay ' . $bname,
                'image_path' => !empty($bProfile['image_path']) ? $bProfile['image_path'] : null,
                'tagline' => $bProfile['tagline'] ?? 'Dedicated to youth development & transparent community service.',
                'description' => $bProfile['description'] ?? '',
                'chairperson' => $bOfficial['full_name'] ?? 'SK Chairperson',
                'chairperson_email' => $bOfficial['email'] ?? null,
                'project_count' => count($bProjects),
                'total_budget' => $totBudget,
                'recorded_amount' => $recAmount,
                'utilization_rate' => $utilRate,
                'projects' => $bProjects,
                'comments' => $bFeedback,
                'comments_count' => count($bFeedback),
                'benefits' => $benefits
            ];
        }

        require 'views/public/home.php';
    }

    public function barangay() {
        $raw_name = trim($_GET['name'] ?? '');
        if (empty($raw_name)) {
            header('Location: /FundSystem/');
            exit;
        }

        $clean_name = str_replace('Barangay ', '', $raw_name);

        $database = new Database();
        $db = $database->connect();

        // 1. Fetch Profile
        $pStmt = $db->prepare("SELECT * FROM barangay_profiles WHERE barangay_name = :name LIMIT 1");
        $pStmt->execute([':name' => $clean_name]);
        $profile = $pStmt->fetch(PDO::FETCH_ASSOC);

        $councilProfileStmt = $db->prepare('SELECT image_path FROM sk_council_profiles WHERE barangay_name = :name LIMIT 1');
        $councilProfileStmt->execute([':name' => $clean_name]);
        $council_profile = $councilProfileStmt->fetch(PDO::FETCH_ASSOC);

        // 2. Fetch SK Chairperson
        $uStmt = $db->prepare("SELECT id, full_name, email, barangay_name FROM users WHERE role = 'sk_admin' AND (barangay_name = :name OR barangay_name = :prefixed) LIMIT 1");
        $uStmt->execute([
            ':name' => $clean_name,
            ':prefixed' => 'Barangay ' . $clean_name
        ]);
        $sk_official = $uStmt->fetch(PDO::FETCH_ASSOC);

        // 3. Fetch all projects
        $projStmt = $db->prepare("SELECT p.*, u.full_name as owner_name FROM projects p 
                                  JOIN users u ON p.user_id = u.id 
                                  WHERE u.barangay_name = :name OR u.barangay_name = :prefixed 
                                  ORDER BY p.created_at DESC");
        $projStmt->execute([
            ':name' => $clean_name,
            ':prefixed' => 'Barangay ' . $clean_name
        ]);
        $projects = $projStmt->fetchAll(PDO::FETCH_ASSOC);

        // Only expose project resources after LYDO approval.
        $project_ids = array_column($projects, 'id');
        $lydoApprovedByProject = [];
        $images_by_project = [];
        if (!empty($project_ids)) {
            $inIds = implode(',', array_map('intval', $project_ids));
            $approvalStmt = $db->query("SELECT project_id FROM project_milestones WHERE project_id IN ($inIds) AND stage = 'lydo_approved'");
            while ($approval = $approvalStmt->fetch(PDO::FETCH_ASSOC)) {
                $lydoApprovedByProject[(int) $approval['project_id']] = true;
            }
            $imageStmt = $db->query("SELECT project_id, image_path FROM project_images WHERE project_id IN ($inIds) ORDER BY id");
            while ($image = $imageStmt->fetch(PDO::FETCH_ASSOC)) {
                if (preg_match('~^uploads/project-images/[a-f0-9]{32}\.(?:jpe?g|png|webp)$~i', $image['image_path'])) {
                    $images_by_project[$image['project_id']][] = $image['image_path'];
                }
            }
        }
        foreach ($projects as &$p) {
            $p['lydo_approved'] = isset($lydoApprovedByProject[(int) $p['id']]);
            $p['images'] = $images_by_project[$p['id']] ?? [];
        }
        unset($p);

        // 4. Fetch all transactions
        $transactions = [];
        $resourcesByProject = [];
        $publicBasePath = is_string($GLOBALS['base_path'] ?? null)
            ? rtrim($GLOBALS['base_path'], '/') . '/'
            : '/';
        if (!empty($project_ids)) {
            $inIds = implode(',', array_map('intval', $project_ids));
            $tStmt = $db->query("SELECT t.*, p.title as project_title FROM transactions t JOIN projects p ON t.project_id = p.id WHERE t.project_id IN ($inIds) ORDER BY t.created_at DESC");
            $transactions = $tStmt->fetchAll(PDO::FETCH_ASSOC);

            $certificateStmt = $db->query("SELECT c.id, c.transaction_id, c.type
                FROM certifications c
                JOIN transactions t ON c.transaction_id = t.id
                WHERE t.project_id IN ($inIds)
                  AND (
                    (c.type = 'review' AND c.review_status IN ('complete', 'minor_clarification') AND t.status IN ('reviewed', 'recorded'))
                    OR (c.type = 'recording' AND t.status = 'recorded')
                  )
                ORDER BY c.created_at ASC");
            $certificatesByTransaction = [];
            while ($certificate = $certificateStmt->fetch(PDO::FETCH_ASSOC)) {
                $certificatesByTransaction[$certificate['transaction_id']][$certificate['type']] = $certificate;
            }
            $transactionUploadRoot = realpath(dirname(__DIR__) . '/uploads/transactions');
            $transactionUploadPrefix = $transactionUploadRoot === false
                ? ''
                : rtrim($transactionUploadRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
            $certificateLabels = [
                'review' => 'LYDO Review Certificate',
                'recording' => 'SK Federation Recording Certificate'
            ];
            $transactionLabels = [
                'disbursement' => 'Disbursement',
                'liquidation' => 'Liquidation',
                'roa' => 'ROA',
                'procurement' => 'Procurement',
                'project_details' => 'Project details'
            ];
            foreach ($transactions as &$transaction) {
                $transactionId = (int) $transaction['id'];
                $projectId = (int) $transaction['project_id'];
                $transactionCertificates = $certificatesByTransaction[$transactionId] ?? [];
                $transaction['certificates'] = $transactionCertificates;
                if (!isset($lydoApprovedByProject[$projectId]) ||
                    !in_array($transaction['status'], ['reviewed', 'recorded'], true)) {
                    continue;
                }

                foreach ($certificateLabels as $type => $label) {
                    if (isset($transactionCertificates[$type])) {
                        $resourcesByProject[$projectId][] = [
                            'category' => 'Certificate',
                            'label' => $label,
                            'detail' => '',
                            'kind' => 'certificate',
                            'action' => 'View certificate',
                            'url' => $publicBasePath . 'certification?id=' .
                                (int) $transactionCertificates[$type]['id'] . '&public=1'
                        ];
                    }
                }

                $rawDocumentPath = $transaction['document_path'] ?? '';
                if (!is_string($rawDocumentPath) || $rawDocumentPath === '') {
                    continue;
                }
                $documentPaths = json_decode($rawDocumentPath, true);
                if (json_last_error() !== JSON_ERROR_NONE || !is_array($documentPaths)) {
                    $documentPaths = [$rawDocumentPath];
                }
                $documentCount = count($documentPaths);
                foreach ($documentPaths as $documentIndex => $documentPath) {
                    if (!is_string($documentPath)) {
                        continue;
                    }
                    $normalizedPath = str_replace('\\', '/', $documentPath);
                    if (!preg_match('~^uploads/transactions/[A-Za-z0-9._-]+$~D', $normalizedPath) ||
                        strpos($normalizedPath, '..') !== false || $transactionUploadPrefix === '') {
                        continue;
                    }
                    $absolutePath = realpath(
                        dirname(__DIR__) . DIRECTORY_SEPARATOR .
                        str_replace('/', DIRECTORY_SEPARATOR, $normalizedPath)
                    );
                    if ($absolutePath === false || !is_file($absolutePath) ||
                        strpos($absolutePath, $transactionUploadPrefix) !== 0) {
                        continue;
                    }
                    $documentType = $transactionLabels[$transaction['type']] ?? 'Transaction';
                    $fileName = basename($normalizedPath);
                    $isPhoto = in_array(
                        strtolower(pathinfo($fileName, PATHINFO_EXTENSION)),
                        ['jpg', 'jpeg', 'png', 'webp'],
                        true
                    );
                    $resourcesByProject[$projectId][] = [
                        'category' => 'Project document',
                        'label' => $documentType,
                        'detail' => $documentCount > 1 ? 'Attachment ' . ((int) $documentIndex + 1) : '',
                        'kind' => $isPhoto ? 'photo' : 'file',
                        'action' => $isPhoto ? 'View photo' : 'View document',
                        'url' => $publicBasePath . 'uploads/transactions/' . rawurlencode($fileName)
                    ];
                }
            }
            unset($transaction);
        }

        $annualFilesByOwnerYear = [];
        foreach ($projects as $project) {
            if (empty($project['lydo_approved'])) {
                continue;
            }
            $year = AnnualDocuments::projectYear($project);
            if ($year === null) {
                continue;
            }

            $ownerId = (int) $project['user_id'];
            $cacheKey = $ownerId . ':' . $year;
            if (array_key_exists($cacheKey, $annualFilesByOwnerYear)) {
                continue;
            }

            $annualFilesByOwnerYear[$cacheKey] = [];
            $annualRoot = dirname(__DIR__) . '/uploads/annual/' . $ownerId;
            if (!is_dir($annualRoot)) {
                continue;
            }
            $folders = scandir($annualRoot);
            if ($folders === false) {
                error_log('Unable to read Annual folders for public project owner ' . $ownerId . '.');
                continue;
            }

            $annualDocuments = AnnualDocuments::attachments($year);
            foreach ($folders as $folder) {
                $folderDirectory = $annualRoot . DIRECTORY_SEPARATOR . $folder;
                if ($folder === '.' || $folder === '..' || !is_dir($folderDirectory) ||
                    is_link($folderDirectory) ||
                    AnnualDocuments::folderYear($folder, (int) date('Y')) !== $year) {
                    continue;
                }
                foreach ($annualDocuments as $documentKey => $document) {
                    foreach (AnnualDocuments::findAttachments($folderDirectory, $documentKey, $year) as $path) {
                        $modifiedAt = filemtime($path);
                        if ($modifiedAt === false) {
                            continue;
                        }
                        $annualFilesByOwnerYear[$cacheKey][] = [
                            'documentKey' => $documentKey,
                            'title' => $document['title'],
                            'kind' => $document['kind'],
                            'folder' => $folder,
                            'file' => basename($path),
                            'modifiedAt' => $modifiedAt
                        ];
                    }
                }
            }
            usort($annualFilesByOwnerYear[$cacheKey], static function($left, $right) {
                return $right['modifiedAt'] <=> $left['modifiedAt'];
            });
        }

        foreach ($projects as &$project) {
            $projectId = (int) $project['id'];
            $projectResources = $resourcesByProject[$projectId] ?? [];
            if (!empty($project['lydo_approved'])) {
                $year = AnnualDocuments::projectYear($project);
                if ($year !== null) {
                    $ownerId = (int) $project['user_id'];
                    $cacheKey = $ownerId . ':' . $year;
                    $annualFiles = $annualFilesByOwnerYear[$cacheKey] ?? [];
                    $annualFileCounts = [];
                    foreach ($annualFiles as $annualFile) {
                        $groupKey = $annualFile['folder'] . ':' . $annualFile['documentKey'];
                        $annualFileCounts[$groupKey] = ($annualFileCounts[$groupKey] ?? 0) + 1;
                    }
                    $annualFileIndexes = [];
                    foreach ($annualFiles as $annualFile) {
                        $groupKey = $annualFile['folder'] . ':' . $annualFile['documentKey'];
                        $annualFileIndexes[$groupKey] = ($annualFileIndexes[$groupKey] ?? 0) + 1;
                        $detail = '';
                        if ($annualFileCounts[$groupKey] > 1) {
                            $detail = $annualFile['folder'] . ' · ' .
                                ($annualFile['kind'] === 'photo' ? 'Photo ' : 'Attachment ') .
                                $annualFileIndexes[$groupKey];
                        }
                        $projectResources[] = [
                            'category' => 'Annual document',
                            'label' => $annualFile['title'],
                            'detail' => $detail,
                            'kind' => $annualFile['kind'],
                            'action' => $annualFile['kind'] === 'photo' ? 'View photo' : 'View file',
                            'url' => $publicBasePath . 'api/annual/attachment?public=1&project_id=' .
                                $projectId . '&owner_id=' . $ownerId .
                                '&folder=' . rawurlencode($annualFile['folder']) .
                                '&document=' . rawurlencode($annualFile['documentKey']) .
                                '&file=' . rawurlencode($annualFile['file'])
                        ];
                    }
                }
            }
            $project['resources'] = $projectResources;
        }
        unset($project);

        $isPublicVisitor = !isset($_SESSION['user_id']);

        // 5. Aggregate stats
        $total_budget = array_sum(array_column($projects, 'budget'));
        $recorded_amount = 0;
        foreach ($transactions as $t) {
            if ($t['status'] === 'recorded') {
                $recorded_amount += $t['amount'];
            }
        }
        $utilization_rate = $total_budget > 0 ? round(($recorded_amount / $total_budget) * 100, 1) : 0;
        $customBenefits = json_decode($profile['community_benefits'] ?? '', true);
        $benefits = $this->generateBenefits(is_array($customBenefits) ? $customBenefits : []);

        require 'views/public/barangay_view.php';
    }

    public function submitFeedback() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
            return;
        }

        $project_id    = isset($_POST['project_id']) && (int)$_POST['project_id'] > 0 ? (int)$_POST['project_id'] : null;
        $barangay_name = trim($_POST['barangay_name'] ?? '');
        $user_name     = trim($_POST['user_name'] ?? '');
        $contact_info  = trim($_POST['contact_info'] ?? '');
        $messageInput  = $_POST['message'] ?? '';

        if (!is_string($messageInput)) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Invalid feedback message.']);
            return;
        }

        if (mb_strlen($messageInput, 'UTF-8') > 300) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Feedback must be 300 characters or fewer.']);
            return;
        }

        $message = trim($messageInput);

        if (!$project_id && empty($barangay_name)) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Please select a barangay or project to leave feedback.']);
            return;
        }

        if (empty($message)) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Please enter your message or comment.']);
            return;
        }

        if ($user_name === '') {
            $user_name = 'Anonymous Citizen';
        }

        if (!empty($barangay_name)) {
            $barangay_name = str_replace('Barangay ', '', $barangay_name);
        }

        $database = new Database();
        $db = $database->connect();

        $insert = "INSERT INTO feedback (project_id, barangay_name, user_name, contact_info, message) 
                   VALUES (:project_id, :barangay_name, :user_name, :contact_info, :message)";
        $stmt = $db->prepare($insert);
        $stmt->bindParam(':project_id', $project_id, $project_id ? PDO::PARAM_INT : PDO::PARAM_NULL);
        $stmt->bindParam(':barangay_name', $barangay_name, $barangay_name ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindParam(':user_name', $user_name);
        $stmt->bindParam(':contact_info', $contact_info);
        $stmt->bindParam(':message', $message);
        $success = $stmt->execute();
        $newId = $db->lastInsertId();

        header('Content-Type: application/json');
        if ($success) {
            echo json_encode([
                'success' => true,
                'message' => 'Thank you! Your feedback has been submitted successfully.',
                'feedback' => [
                    'id' => $newId,
                    'user_name' => htmlspecialchars($user_name),
                    'contact_info' => htmlspecialchars($contact_info),
                    'message' => htmlspecialchars($message),
                    'created_at' => date('M d, Y \a\t h:i A')
                ]
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Unable to submit feedback at this time. Please try again.']);
        }
    }

    public function updateProfile() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        header('Content-Type: application/json');

        if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'sk_admin') {
            echo json_encode(['success' => false, 'message' => 'Unauthorized access. Only SK Council members can update photos.']);
            return;
        }

        $database = new Database();
        $db = $database->connect();

        $uStmt = $db->prepare("SELECT barangay_name FROM users WHERE id = :id");
        $uStmt->execute([':id' => $_SESSION['user_id']]);
        $user = $uStmt->fetch(PDO::FETCH_ASSOC);

        if (!$user || empty($user['barangay_name'])) {
            echo json_encode(['success' => false, 'message' => 'No barangay assigned to your account.']);
            return;
        }

        $clean_barangay = str_replace('Barangay ', '', $user['barangay_name']);
        $tagline = trim($_POST['tagline'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $hasCommunityBenefits = array_key_exists('community_benefits', $_POST);
        $communityBenefits = $hasCommunityBenefits ? $_POST['community_benefits'] : [];
        if ($hasCommunityBenefits && !is_array($communityBenefits)) {
            echo json_encode(['success' => false, 'message' => 'Invalid community benefits data.']);
            return;
        }
        $benefitKeys = ['education', 'sports', 'environment', 'livelihood'];
        $communityBenefits = $hasCommunityBenefits
            ? array_intersect_key($communityBenefits, array_flip($benefitKeys))
            : [];
        foreach ($communityBenefits as $key => $benefit) {
            if (!is_string($benefit)) {
                echo json_encode(['success' => false, 'message' => 'Each community benefit must be plain text.']);
                return;
            }
            $communityBenefits[$key] = trim($benefit);
            if (strlen($communityBenefits[$key]) > 500) {
                echo json_encode(['success' => false, 'message' => 'Each community benefit must be 500 characters or fewer.']);
                return;
            }
        }
        $communityBenefitsJson = $hasCommunityBenefits ? json_encode($communityBenefits) : null;

        $image_path = null;
        if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['photo'];
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $allowed = ['jpg', 'jpeg', 'png', 'webp'];

            if (!in_array($ext, $allowed, true)) {
                echo json_encode(['success' => false, 'message' => 'Invalid file format. Please upload JPG, PNG, or WebP.']);
                return;
            }

            if ($file['size'] > 5 * 1024 * 1024) {
                echo json_encode(['success' => false, 'message' => 'File too large. Maximum size is 5MB.']);
                return;
            }

            $uploadDir = 'uploads/barangays/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }

            $fileName = 'brgy_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', strtolower($clean_barangay)) . '_' . time() . '.' . $ext;
            $targetPath = $uploadDir . $fileName;

            if (move_uploaded_file($file['tmp_name'], $targetPath)) {
                $image_path = $targetPath;
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to save uploaded photo.']);
                return;
            }
        }

        // Upsert into barangay_profiles
        $checkStmt = $db->prepare("SELECT id, image_path, tagline, description, community_benefits FROM barangay_profiles WHERE barangay_name = :bname");
        $checkStmt->execute([':bname' => $clean_barangay]);
        $existing = $checkStmt->fetch(PDO::FETCH_ASSOC);

        if ($existing) {
            $finalImage = $image_path ?? $existing['image_path'];
            $finalTagline = !empty($tagline) ? $tagline : ($existing['tagline'] ?? null);
            $finalDesc = !empty($description) ? $description : ($existing['description'] ?? null);
            $finalCommunityBenefits = $hasCommunityBenefits
                ? $communityBenefitsJson
                : ($existing['community_benefits'] ?? null);

            $upStmt = $db->prepare("UPDATE barangay_profiles SET image_path = :img, tagline = :tag, description = :desc, community_benefits = :benefits WHERE id = :id");
            $upStmt->execute([
                ':img' => $finalImage,
                ':tag' => $finalTagline,
                ':desc' => $finalDesc,
                ':benefits' => $finalCommunityBenefits,
                ':id' => $existing['id']
            ]);
        } else {
            $insStmt = $db->prepare("INSERT INTO barangay_profiles (barangay_name, image_path, tagline, description, community_benefits) VALUES (:bname, :img, :tag, :desc, :benefits)");
            $insStmt->execute([
                ':bname' => $clean_barangay,
                ':img' => $image_path,
                ':tag' => $tagline,
                ':desc' => $description,
                ':benefits' => $communityBenefitsJson
            ]);
        }

        echo json_encode([
            'success' => true,
            'message' => 'Barangay cover photo and profile details updated successfully!',
            'image_path' => $image_path ?? ($existing['image_path'] ?? null)
        ]);
    }

    public function updateCouncilProfile() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        header('Content-Type: application/json');

        if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'sk_admin') {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Only SK Council members can update the council photo.']);
            return;
        }

        $file = $_FILES['photo'] ?? null;
        if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
            echo json_encode(['success' => false, 'message' => 'Please select a JPEG photo to upload.']);
            return;
        }

        if ($file['size'] > 5 * 1024 * 1024) {
            echo json_encode(['success' => false, 'message' => 'File too large. Maximum size is 5MB.']);
            return;
        }

        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $imageInfo = getimagesize($file['tmp_name']);
        if (!in_array($extension, ['jpg', 'jpeg'], true) || $imageInfo === false || $imageInfo[2] !== IMAGETYPE_JPEG) {
            echo json_encode(['success' => false, 'message' => 'Invalid file format. Please upload a JPEG image (.jpg or .jpeg).']);
            return;
        }

        $database = new Database();
        $db = $database->connect();
        $userStmt = $db->prepare('SELECT barangay_name FROM users WHERE id = :id AND role = :role');
        $userStmt->execute([
            ':id' => $_SESSION['user_id'],
            ':role' => 'sk_admin'
        ]);
        $user = $userStmt->fetch(PDO::FETCH_ASSOC);
        if (!$user || empty($user['barangay_name'])) {
            echo json_encode(['success' => false, 'message' => 'No barangay is assigned to your SK Council account.']);
            return;
        }

        $barangayName = trim(str_replace('Barangay ', '', $user['barangay_name']));
        $uploadDir = 'uploads/sk-councils/';
        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0777, true) && !is_dir($uploadDir)) {
            echo json_encode(['success' => false, 'message' => 'Unable to create the council photo upload directory.']);
            return;
        }

        $fileName = 'sk_council_' . (int) $_SESSION['user_id'] . '_' . time() . '.jpg';
        $targetPath = $uploadDir . $fileName;
        if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
            echo json_encode(['success' => false, 'message' => 'Failed to save the uploaded council photo.']);
            return;
        }

        $profileStmt = $db->prepare(
            'INSERT INTO sk_council_profiles (barangay_name, image_path) VALUES (:barangay_name, :image_path)
             ON DUPLICATE KEY UPDATE image_path = VALUES(image_path)'
        );
        $profileStmt->execute([
            ':barangay_name' => $barangayName,
            ':image_path' => $targetPath
        ]);

        echo json_encode([
            'success' => true,
            'message' => 'SK Council photo updated successfully.',
            'image_path' => $targetPath
        ]);
    }

    public function project() {
        $project_id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
        if ($project_id <= 0) {
            header('Location: /FundSystem/');
            exit;
        }

        $database = new Database();
        $db = $database->connect();

        $query = "SELECT p.*, u.barangay_name, u.full_name AS project_owner
                  FROM projects p
                  LEFT JOIN users u ON p.user_id = u.id
                  WHERE p.id = :id AND p.status IN ('ongoing', 'completed')";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':id', $project_id, PDO::PARAM_INT);
        $stmt->execute();
        $project = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$project) {
            header('Location: /FundSystem/');
            exit;
        }

        $txQuery = "SELECT t.*, p.title AS project_title
                    FROM transactions t
                    LEFT JOIN projects p ON t.project_id = p.id
                    WHERE t.project_id = :id
                    ORDER BY t.created_at DESC";
        $txStmt = $db->prepare($txQuery);
        $txStmt->bindParam(':id', $project_id, PDO::PARAM_INT);
        $txStmt->execute();
        $transactions = $txStmt->fetchAll(PDO::FETCH_ASSOC);

        $milestoneQuery = $db->prepare("SELECT * FROM project_milestones WHERE project_id = :id ORDER BY FIELD(stage, 'planning', 'lydo_approved', 'sk_fed_approved', 'final')");
        $milestoneQuery->bindParam(':id', $project_id, PDO::PARAM_INT);
        $milestoneQuery->execute();
        $milestones = $milestoneQuery->fetchAll(PDO::FETCH_ASSOC);

        require 'views/public/project_view.php';
    }

    private function generateBenefits($customBenefits = []) {
        $benefitDefinitions = [
            [
                'key' => 'education',
                'icon' => 'scholar',
                'title' => 'Education & Youth Capability',
            ],
            [
                'key' => 'sports',
                'icon' => 'sports',
                'title' => 'Sports & Physical Wellness',
            ],
            [
                'key' => 'environment',
                'icon' => 'eco',
                'title' => 'Environmental Protection',
            ],
            [
                'key' => 'livelihood',
                'icon' => 'livelihood',
                'title' => 'Livelihood & Empowerment',
            ]
        ];

        $benefits = [];
        foreach ($benefitDefinitions as $definition) {
            $value = $customBenefits[$definition['key']] ?? '';
            $description = is_string($value) ? trim($value) : '';
            if ($description !== '') {
                $benefits[] = [
                    'icon' => $definition['icon'],
                    'title' => $definition['title'],
                    'description' => $description,
                    'active' => true
                ];
            }
        }

        return $benefits;
    }
}
