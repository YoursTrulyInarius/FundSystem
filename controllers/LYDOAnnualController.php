<?php
require_once 'core/Database.php';
require_once 'controllers/PublicController.php';
require_once 'models/AnnualDocuments.php';

class LYDOAnnualController {
    private $statusFields = [
        'resolution_abyip_status',
        'resolution_cbydp_status',
        'cbydp_status',
        'abyip_status',
        'annual_budget_status',
        'annex_b_status',
        'transmittal_status',
        'annex_e_status',
        'overall_status'
    ];

    private $allowedStatuses = ['', 'Complete', 'With Correction', 'Lacking'];

    private function startSession() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }

    private function requireLydoPage() {
        $this->startSession();
        if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'lydo') {
            header('Location: ' . ($GLOBALS['base_path'] ?? '/') . 'dashboard');
            exit;
        }
    }

    private function requireFederationPage() {
        $this->startSession();
        if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'sk_fed') {
            header('Location: ' . ($GLOBALS['base_path'] ?? '/') . 'dashboard');
            exit;
        }
    }

    private function respond($payload, $statusCode = 200) {
        if (ob_get_level() === 0) {
            ob_start();
        }
        if (ob_get_length() > 0) {
            ob_clean();
        }
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    private function verifyCsrf($token) {
        $sessionToken = $_SESSION['lydo_annual_csrf_token'] ?? '';
        return is_string($token) && $token !== '' && is_string($sessionToken) &&
            $sessionToken !== '' && hash_equals($sessionToken, $token);
    }

    public function index() {
        $this->requireLydoPage();
        $this->renderIndex(false);
    }

    public function federationIndex() {
        $this->requireFederationPage();
        $this->renderIndex(true);
    }

    private function renderIndex($isReadOnly) {
        if (!$isReadOnly && empty($_SESSION['lydo_annual_csrf_token'])) {
            $_SESSION['lydo_annual_csrf_token'] = bin2hex(random_bytes(32));
        }

        $currentYear = (int) date('Y');
        $rawYear = $_GET['year'] ?? $currentYear;
        $year = is_string($rawYear) ? filter_var($rawYear, FILTER_VALIDATE_INT) : false;
        if ($year === false || $year < 2000 || $year > 2100) {
            $year = $currentYear;
        }

        $barangays = [];
        $records = [];
        $annualDocuments = AnnualDocuments::attachments($year);
        $annualAttachments = [];
        $annualUploadReviews = [];
        $trackerAvailable = false;
        $loadError = '';
        $database = new Database();
        ob_start();
        $db = $database->connect();
        $connectionOutput = ob_get_clean();

        if ($db instanceof PDO) {
            try {
                $barangays = PublicController::getBarangayNames($db);
                $stmt = $db->prepare('SELECT * FROM lydo_annual_records WHERE year = :year');
                $stmt->execute([':year' => $year]);
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $record) {
                    $records[$record['barangay_name']] = $record;
                }
                $reviewStatement = $db->prepare(
                    'SELECT barangay_name, document_key, acknowledged_at
                     FROM lydo_annual_upload_reviews WHERE year = :year'
                );
                $reviewStatement->execute([':year' => $year]);
                foreach ($reviewStatement->fetchAll(PDO::FETCH_ASSOC) as $review) {
                    $annualUploadReviews[$review['barangay_name']][$review['document_key']] =
                        (int) $review['acknowledged_at'];
                }
                $councilStatement = $db->query(
                    "SELECT id, barangay_name FROM users WHERE role = 'sk_admin' AND barangay_name IS NOT NULL"
                );
                foreach ($councilStatement->fetchAll(PDO::FETCH_ASSOC) as $council) {
                    $ownerId = (int) $council['id'];
                    $councilRoot = dirname(__DIR__) . '/uploads/annual/' . $ownerId;
                    if (!is_dir($councilRoot)) {
                        continue;
                    }
                    $folders = scandir($councilRoot);
                    if ($folders === false) {
                        error_log('Unable to read Annual folders for SK Council user ' . $ownerId . '.');
                        continue;
                    }
                    foreach ($folders as $folder) {
                        $folderDirectory = $councilRoot . DIRECTORY_SEPARATOR . $folder;
                        if ($folder === '.' || $folder === '..' || !is_dir($folderDirectory) ||
                            is_link($folderDirectory) ||
                            AnnualDocuments::folderYear($folder, (int) date('Y')) !== (int) $year) {
                            continue;
                        }
                        foreach ($annualDocuments as $documentKey => $document) {
                            $barangay = $council['barangay_name'];
                            foreach (AnnualDocuments::findAttachments($folderDirectory, $documentKey, $year) as $path) {
                                $modifiedAt = filemtime($path);
                                if ($modifiedAt === false) {
                                    continue;
                                }
                                $annualAttachments[$barangay][$documentKey][] = [
                                    'ownerId' => $ownerId,
                                    'folder' => $folder,
                                    'file' => basename($path),
                                    'modifiedAt' => $modifiedAt
                                ];
                            }
                        }
                    }
                }
                foreach ($annualAttachments as $barangay => $documents) {
                    foreach ($documents as $documentKey => $attachments) {
                        usort($attachments, static function($left, $right) {
                            return $right['modifiedAt'] <=> $left['modifiedAt'];
                        });
                        $annualAttachments[$barangay][$documentKey] = $attachments;
                    }
                }
                $trackerAvailable = true;
            } catch (PDOException $exception) {
                error_log('Unable to load LYDO annual records: ' . $exception->getMessage());
                $loadError = 'The annual tracker could not be loaded. Run setup_indexes.php to install the tracker table, then reload this page.';
            }
        } else {
            if ($connectionOutput !== '') {
                error_log('Unable to connect to the LYDO annual tracker database: ' . strip_tags($connectionOutput));
            }
            $loadError = 'The annual tracker could not connect to the database. Check that MySQL is running and reload this page.';
        }

        $page_title = $isReadOnly ? 'Annual' : 'LYDO Annual Tracker';
        $yearOptions = range(max(2000, $currentYear - 5), min(2100, $currentYear + 10));
        if (!in_array($year, $yearOptions, true)) {
            $yearOptions[] = $year;
            sort($yearOptions);
        }
        $saveUrl = ($GLOBALS['base_path'] ?? '/') . 'api/lydo/annual/save';
        ob_start();
        require 'views/dashboards/lydo-annual.php';
        $content = ob_get_clean();
        require 'views/layout.php';
    }

    public function save() {
        if (ob_get_level() === 0) {
            ob_start();
        }
        $this->startSession();
        if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'lydo') {
            $this->respond(['success' => false, 'message' => 'Unauthorized access.'], 403);
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->respond(['success' => false, 'message' => 'Invalid request method.'], 405);
        }
        if (!$this->verifyCsrf($_SERVER['HTTP_X_LYDO_ANNUAL_CSRF'] ?? '')) {
            $this->respond(['success' => false, 'message' => 'Your session expired. Reload the page and try again.'], 403);
        }
        if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 32768) {
            $this->respond(['success' => false, 'message' => 'The annual record is too large to save.'], 413);
        }

        $payload = json_decode(file_get_contents('php://input'), true);
        if (!is_array($payload)) {
            $this->respond(['success' => false, 'message' => 'Invalid annual record data.'], 400);
        }
        $year = filter_var($payload['year'] ?? null, FILTER_VALIDATE_INT);
        $barangay = $payload['barangay'] ?? null;
        $record = $payload['record'] ?? null;
        $changedFields = $payload['changedFields'] ?? null;
        if ($year === false || $year < 2000 || $year > 2100 ||
            !is_string($barangay) || trim($barangay) === '' || strlen(trim($barangay)) > 100 ||
            !is_array($record) || !is_array($changedFields) || count($changedFields) > count($this->statusFields) + 1) {
            $this->respond(['success' => false, 'message' => 'Invalid annual record details.'], 422);
        }
        $barangay = trim($barangay);

        $allowedFields = array_merge($this->statusFields, ['remarks']);
        if (array_diff(array_keys($record), $allowedFields) || array_diff($allowedFields, array_keys($record))) {
            $this->respond(['success' => false, 'message' => 'Invalid annual record fields.'], 422);
        }
        foreach ($this->statusFields as $field) {
            if (!is_string($record[$field]) || !in_array($record[$field], $this->allowedStatuses, true)) {
                $this->respond(['success' => false, 'message' => 'Select a valid document status.'], 422);
            }
        }
        if (!is_string($record['remarks']) || preg_match('/\A.{0,2000}\z/us', $record['remarks']) !== 1) {
            $this->respond(['success' => false, 'message' => 'Remarks must be 2,000 characters or fewer.'], 422);
        }
        foreach ($changedFields as $changedField) {
            if (!is_string($changedField) ||
                !in_array($changedField, $this->statusFields, true) && $changedField !== 'remarks') {
                $this->respond(['success' => false, 'message' => 'Invalid annual record field change.'], 422);
            }
        }
        $changedFields = array_values(array_unique($changedFields));

        $database = new Database();
        $db = $database->connect();
        if (!$db instanceof PDO) {
            $this->respond(['success' => false, 'message' => 'The annual record could not connect to the database.'], 500);
        }

        try {
            $barangays = PublicController::getBarangayNames($db);
            if (!in_array($barangay, $barangays, true)) {
                $this->respond(['success' => false, 'message' => 'Select a barangay from the tracker.'], 422);
            }

            $columns = array_merge(['year', 'barangay_name'], $this->statusFields, ['remarks', 'updated_by']);
            $parameters = array_merge(
                [':year' => $year, ':barangay_name' => $barangay],
                array_combine(
                    array_map(static function($field) { return ':' . $field; }, $this->statusFields),
                    array_map(static function($field) use ($record) { return $record[$field]; }, $this->statusFields)
                ),
                [':remarks' => trim($record['remarks']), ':updated_by' => (int) $_SESSION['user_id']]
            );
            $insertColumns = implode(', ', $columns);
            $placeholders = implode(', ', array_map(static function($column) { return ':' . $column; }, $columns));
            $updates = [];
            foreach (array_merge($this->statusFields, ['remarks', 'updated_by']) as $field) {
                $updates[] = $field . ' = VALUES(' . $field . ')';
            }
            $db->beginTransaction();
            $stmt = $db->prepare(
                'INSERT INTO lydo_annual_records (' . $insertColumns . ')
                 VALUES (' . $placeholders . ')
                 ON DUPLICATE KEY UPDATE ' . implode(', ', $updates)
            );
            $stmt->execute($parameters);
            $documents = AnnualDocuments::attachments($year);
            $reviewedDocuments = [];
            $reviewStatement = $db->prepare(
                'INSERT INTO lydo_annual_upload_reviews
                    (year, barangay_name, document_key, acknowledged_at)
                 VALUES (:year, :barangay_name, :document_key, :acknowledged_at)
                 ON DUPLICATE KEY UPDATE acknowledged_at = VALUES(acknowledged_at)'
            );
            foreach ($changedFields as $changedField) {
                if (!in_array($changedField, $this->statusFields, true) || $record[$changedField] === '') {
                    continue;
                }
                foreach ($documents as $documentKey => $document) {
                    if ($document['statusField'] !== $changedField) {
                        continue;
                    }
                    $reviewStatement->execute([
                        ':year' => $year,
                        ':barangay_name' => $barangay,
                        ':document_key' => $documentKey,
                        ':acknowledged_at' => time()
                    ]);
                    $reviewedDocuments[] = $documentKey;
                    break;
                }
            }
            $db->commit();
        } catch (PDOException $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('Unable to save LYDO annual record: ' . $exception->getMessage());
            $this->respond(['success' => false, 'message' => 'The annual record could not be saved. Check the database setup and try again.'], 500);
        }

        $this->respond([
            'success' => true,
            'message' => 'Annual record saved.',
            'reviewedDocuments' => $reviewedDocuments
        ]);
    }
}
