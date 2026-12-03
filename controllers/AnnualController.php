<?php
require_once 'models/AnnualDocuments.php';
require_once 'core/Database.php';

class AnnualController {
    private $formKeys = ['abyip', 'annual_budget', 'cbydp'];

    private function respond($payload, $statusCode = 200) {
        if (ob_get_length() > 0) {
            ob_clean();
        }
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload);
        exit;
    }

    private function requireCouncil() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'sk_admin') {
            $this->respond(['success' => false, 'message' => 'Unauthorized access.'], 403);
        }
    }

    private function requireAnnualPageAccess() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (!isset($_SESSION['user_id'])) {
            header('Location: ' . ($GLOBALS['base_path'] ?? '/') . 'login');
            exit;
        }
        if (($_SESSION['role'] ?? '') !== 'sk_admin') {
            header('Location: ' . ($GLOBALS['base_path'] ?? '/') . 'dashboard');
            exit;
        }
    }

    private function verifyCsrf($token) {
        $sessionToken = $_SESSION['annual_csrf_token'] ?? '';
        return is_string($token) && $token !== '' && is_string($sessionToken) &&
            $sessionToken !== '' && hash_equals($sessionToken, $token);
    }

    private function isValidLayout($layout) {
        if (!is_array($layout) || count($layout) > 10) {
            return false;
        }
        foreach ($layout as $sheetName => $sheetLayout) {
            if (!is_string($sheetName) || $sheetName === '' || strlen($sheetName) > 100 ||
                !is_array($sheetLayout)) {
                return false;
            }
            foreach (['rows', 'columns', 'rowOperations', 'columnOperations', 'rowHeights', 'columnWidths'] as $key) {
                if (isset($sheetLayout[$key]) && !is_array($sheetLayout[$key])) {
                    return false;
                }
            }
            foreach (['rowOperations' => 1048575, 'columnOperations' => 16383] as $key => $maxIndex) {
                $operations = $sheetLayout[$key] ?? [];
                $maxOperations = $key === 'rowOperations' ? 1000 : 200;
                if (count($operations) > $maxOperations) {
                    return false;
                }
                foreach ($operations as $operation) {
                    $allowedTypes = $key === 'rowOperations'
                        ? ['insert', 'delete', 'insertTable']
                        : ['insert', 'delete'];
                    if (!is_array($operation) || !isset($operation['type'], $operation['index']) ||
                        !in_array($operation['type'], $allowedTypes, true) ||
                        !is_int($operation['index']) || $operation['index'] < 0 ||
                        $operation['index'] > $maxIndex) {
                        return false;
                    }
                    if ($key === 'rowOperations' && $operation['type'] === 'insertTable') {
                        foreach (['tableStartRow', 'tableEndRow', 'startColumn', 'endColumn', 'templateIndex'] as $field) {
                            if (!isset($operation[$field]) || !is_int($operation[$field])) {
                                return false;
                            }
                        }
                        if ($operation['tableStartRow'] < 0 ||
                            $operation['tableStartRow'] > $operation['tableEndRow'] ||
                            $operation['tableEndRow'] >= 1048575 ||
                            $operation['tableEndRow'] > $maxIndex ||
                            $operation['startColumn'] < 0 ||
                            $operation['startColumn'] > $operation['endColumn'] ||
                            $operation['endColumn'] > 16383 ||
                            $operation['index'] < $operation['tableStartRow'] ||
                            $operation['index'] > $operation['tableEndRow'] + 1 ||
                            $operation['templateIndex'] < $operation['tableStartRow'] ||
                            $operation['templateIndex'] > $operation['tableEndRow']) {
                            return false;
                        }
                    }
                    if ($key === 'rowOperations' && array_key_exists('templateIndex', $operation) &&
                        (!is_int($operation['templateIndex']) || $operation['templateIndex'] < 0 ||
                            $operation['templateIndex'] > 1048575)) {
                        return false;
                    }
                }
            }
            foreach (['rows' => 1048575, 'columns' => 16383] as $key => $maxIndex) {
                $items = $sheetLayout[$key] ?? [];
                $maxItems = $key === 'rows' ? 1000 : 100;
                if (count($items) > $maxItems) {
                    return false;
                }
                foreach ($items as $index) {
                    if (!is_int($index) || $index < 0 || $index > $maxIndex) {
                        return false;
                    }
                }
            }
            foreach (['rowHeights' => [12, 600], 'columnWidths' => [16, 1200]] as $key => $limits) {
                $items = $sheetLayout[$key] ?? [];
                $maxItems = $key === 'rowHeights' ? 1000 : 200;
                if (count($items) > $maxItems) {
                    return false;
                }
                foreach ($items as $index => $size) {
                    if ((!is_int($index) && (!is_string($index) || !preg_match('/^\d+$/', $index))) ||
                        (int) $index > 1048575 || !is_numeric($size) ||
                        $size < $limits[0] || $size > $limits[1]) {
                        return false;
                    }
                }
            }
        }
        return true;
    }

    private function annualRoot($userId = null) {
        if ($userId === null) {
            $userId = $_SESSION['user_id'];
        }
        return dirname(__DIR__) . '/uploads/annual/' . (int) $userId;
    }

    private function isValidFolderName($name) {
        if (!is_string($name)) {
            return false;
        }
        $name = trim($name);
        if ($name === '' || mb_strlen($name, 'UTF-8') > 80 || preg_match('/[<>:"\/\\\\|?*\x00-\x1F]/u', $name) ||
            preg_match('/[. ]$/', $name) || $name === '.' || $name === '..' ||
            preg_match('/^(CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\.|$)/i', $name)) {
            return false;
        }
        return true;
    }

    private function folderDirectory($name, $userId = null) {
        if (!$this->isValidFolderName($name)) {
            return false;
        }
        return $this->annualRoot($userId) . '/' . trim($name);
    }

    public function index() {
        $this->requireAnnualPageAccess();
        $isReadOnly = ($_SESSION['role'] ?? '') === 'sk_fed';
        if (empty($_SESSION['annual_csrf_token'])) {
            $_SESSION['annual_csrf_token'] = bin2hex(random_bytes(32));
        }

        $workspaceUserId = (int) $_SESSION['user_id'];
        $workspaceBarangay = $_SESSION['barangay_name'] ?? '';
        $workspaceAccountName = $_SESSION['full_name'] ?? '';
        $federationWorkspaces = [];
        $federationLoadError = '';

        if ($isReadOnly) {
            require_once 'core/Database.php';
            $database = new Database();
            ob_start();
            $connection = $database->connect();
            $connectionOutput = ob_get_clean();
            if (!$connection instanceof PDO) {
                error_log('Unable to connect to the database while loading Federation annual workspaces: ' . trim($connectionOutput));
                $federationLoadError = 'Annual Council records could not be loaded. Please try again later.';
            } else {
                try {
                    $councilStatement = $connection->query(
                        "SELECT id, full_name, barangay_name FROM users WHERE role = 'sk_admin' ORDER BY barangay_name, full_name"
                    );
                    foreach ($councilStatement->fetchAll(PDO::FETCH_ASSOC) as $council) {
                        $councilId = (int) $council['id'];
                        $councilRoot = $this->annualRoot($councilId);
                        $councilFolders = [];
                        $councilDraftCount = 0;
                        if (is_dir($councilRoot)) {
                            $entries = scandir($councilRoot);
                            if ($entries === false) {
                                throw new RuntimeException('Unable to read Annual workspace folders for user ' . $councilId . '.');
                            }
                            foreach ($entries as $entry) {
                                if ($entry === '.' || $entry === '..' || !$this->isValidFolderName($entry) ||
                                    !is_dir($councilRoot . '/' . $entry)) {
                                    continue;
                                }
                                $draftCount = 0;
                                foreach ($this->formKeys as $formKey) {
                                    if (is_file($this->folderDirectory($entry, $councilId) . '/' . $formKey . '.json')) {
                                        $draftCount++;
                                    }
                                }
                                $councilFolders[] = ['name' => $entry, 'draftCount' => $draftCount];
                                $councilDraftCount += $draftCount;
                            }
                        }
                        usort($councilFolders, function ($left, $right) {
                            return strnatcasecmp($left['name'], $right['name']);
                        });
                        $federationWorkspaces[] = [
                            'userId' => $councilId,
                            'name' => $council['full_name'],
                            'barangay' => $council['barangay_name'] ?? '',
                            'folders' => $councilFolders,
                            'draftCount' => $councilDraftCount
                        ];
                    }
                } catch (Throwable $error) {
                    error_log('Unable to load Federation annual workspaces: ' . $error->getMessage());
                    $federationLoadError = 'Annual Council records could not be loaded. Please try again later.';
                    $federationWorkspaces = [];
                }
            }
        }

        if ($isReadOnly && isset($_GET['owner_id'])) {
            $requestedOwnerId = filter_var($_GET['owner_id'], FILTER_VALIDATE_INT);
            $selectedAccount = false;
            if ($requestedOwnerId !== false && $requestedOwnerId > 0) {
                foreach ($federationWorkspaces as $workspace) {
                    if ($workspace['userId'] === $requestedOwnerId) {
                        $selectedAccount = $workspace;
                        break;
                    }
                }
            }
            if ($selectedAccount === false) {
                header('Location: ' . ($GLOBALS['base_path'] ?? '/') . 'annual');
                exit;
            }
            $workspaceUserId = $selectedAccount['userId'];
            $workspaceBarangay = $selectedAccount['barangay'];
            $workspaceAccountName = $selectedAccount['name'];
        } elseif ($isReadOnly) {
            $workspaceUserId = null;
        }

        $root = $workspaceUserId === null ? null : $this->annualRoot($workspaceUserId);
        $folders = [];
        if ($root !== null && is_dir($root)) {
            $entries = scandir($root);
            if ($entries === false) {
                throw new RuntimeException('Unable to read the Annual workspace folders.');
            }
            foreach ($entries as $entry) {
                if ($entry !== '.' && $entry !== '..' && $this->isValidFolderName($entry) &&
                    is_dir($root . DIRECTORY_SEPARATOR . $entry)) {
                    $folders[] = $entry;
                }
            }
        }
        usort($folders, 'strnatcasecmp');

        $folderDrafts = [];
        $totalSavedDrafts = 0;
        foreach ($folders as $folder) {
            $folderDrafts[$folder] = [];
            foreach ($this->formKeys as $formKey) {
                $hasDraft = is_file($this->folderDirectory($folder, $workspaceUserId) . '/' . $formKey . '.json');
                $folderDrafts[$folder][$formKey] = $hasDraft;
                if ($hasDraft) {
                    $totalSavedDrafts++;
                }
            }
        }

        $selectedFolder = $_GET['folder'] ?? '';
        if (!is_string($selectedFolder)) {
            $selectedFolder = '';
        }
        if ($selectedFolder !== '' && (!in_array($selectedFolder, $folders, true) ||
            !$this->folderDirectory($selectedFolder, $workspaceUserId))) {
            $redirectUrl = ($GLOBALS['base_path'] ?? '/') . 'annual';
            if ($isReadOnly && $workspaceUserId !== null) {
                $redirectUrl .= '?owner_id=' . $workspaceUserId;
            }
            header('Location: ' . $redirectUrl);
            exit;
        }

        $savedForms = [];
        if ($selectedFolder !== '') {
            foreach ($this->formKeys as $formKey) {
                $path = $this->folderDirectory($selectedFolder, $workspaceUserId) . '/' . $formKey . '.json';
                if (!is_file($path)) {
                    continue;
                }
                $contents = file_get_contents($path);
                if ($contents === false) {
                    throw new RuntimeException('Saved annual form data could not be read: ' . $formKey);
                }
                $decoded = json_decode($contents, true);
                if (!is_array($decoded) || !isset($decoded['cells']) || !is_array($decoded['cells']) ||
                    !$this->isValidLayout($decoded['layout'] ?? [])) {
                    throw new RuntimeException('Saved annual form data could not be read: ' . $formKey);
                }
                $savedForms[$formKey] = [
                    'cells' => $decoded['cells'],
                    'layout' => $decoded['layout'] ?? []
                ];
            }
        }
        $workbookYear = (int) date('Y');
        if (preg_match('/(?:^|\D)(\d{4})(?:\D|$)/', $selectedFolder, $matches) &&
            (int) $matches[1] >= 2000 && (int) $matches[1] <= 2150) {
            $workbookYear = (int) $matches[1];
        }
        $page_title = $isReadOnly ? 'Annual Documents (View Only)' : 'Annual Planning';
        ob_start();
        require 'views/annual/index.php';
        $content = ob_get_clean();
        require 'views/layout.php';
    }

    public function uploads() {
        $this->requireCouncil();
        if (empty($_SESSION['annual_csrf_token'])) {
            $_SESSION['annual_csrf_token'] = bin2hex(random_bytes(32));
        }

        $currentYear = (int) date('Y');
        $rawYear = $_GET['year'] ?? $currentYear;
        $year = is_string($rawYear) || is_int($rawYear) ? filter_var($rawYear, FILTER_VALIDATE_INT) : false;
        if ($year === false || $year < 2000 || $year > 2100) {
            $year = $currentYear;
        }

        $root = $this->annualRoot();
        $folders = [];
        if (is_dir($root)) {
            $entries = scandir($root);
            if ($entries === false) {
                throw new RuntimeException('Unable to read the Annual workspace folders.');
            }
            foreach ($entries as $entry) {
                $directory = $this->folderDirectory($entry);
                if ($directory !== false && is_dir($directory) && !is_link($directory) &&
                    AnnualDocuments::folderYear($entry, $currentYear) === (int) $year) {
                    $folders[] = $entry;
                }
            }
        }
        usort($folders, 'strnatcasecmp');

        $selectedFolder = $_GET['folder'] ?? '';
        if (!is_string($selectedFolder)) {
            $selectedFolder = '';
        }
        if ($selectedFolder !== '' && !in_array($selectedFolder, $folders, true)) {
            header('Location: ' . ($GLOBALS['base_path'] ?? '/') . 'annual-uploads?year=' . (int) $year);
            exit;
        }
        if ($selectedFolder === '' && !empty($folders)) {
            $selectedFolder = $folders[0];
        }

        $annualDocuments = AnnualDocuments::attachments($year);
        $folderAttachments = [];
        if ($selectedFolder !== '') {
            $directory = $this->folderDirectory($selectedFolder);
            foreach ($annualDocuments as $documentKey => $document) {
                $folderAttachments[$documentKey] = AnnualDocuments::findAttachments(
                    $directory,
                    $documentKey,
                    $year
                );
            }
        }

        $remarks = '';
        $lydoAnnualRecord = [];
        $reviewDataAvailable = false;
        $remarksLoadError = '';
        require_once 'core/Database.php';
        $database = new Database();
        ob_start();
        $db = $database->connect();
        $connectionOutput = ob_get_clean();
        if ($db instanceof PDO) {
            try {
                $annualRecordStatement = $db->prepare(
                    'SELECT * FROM lydo_annual_records WHERE year = :year AND barangay_name = :barangay_name LIMIT 1'
                );
                $annualRecordStatement->execute([
                    ':year' => (int) $year,
                    ':barangay_name' => $_SESSION['barangay_name'] ?? ''
                ]);
                $lydoAnnualRecord = $annualRecordStatement->fetch(PDO::FETCH_ASSOC) ?: [];
                $reviewDataAvailable = true;
                if (is_string($lydoAnnualRecord['remarks'] ?? null)) {
                    $remarks = $lydoAnnualRecord['remarks'];
                }
            } catch (PDOException $exception) {
                error_log('Unable to load LYDO annual review for Annual uploads: ' . $exception->getMessage());
                $remarksLoadError = 'LYDO review statuses and remarks are unavailable. Please try again later.';
            }
        } else {
            if ($connectionOutput !== '') {
                error_log('Unable to connect to the LYDO annual review database: ' . strip_tags($connectionOutput));
            }
            $remarksLoadError = 'LYDO review statuses and remarks are unavailable right now.';
        }

        $yearOptions = range(max(2000, $currentYear - 5), min(2100, $currentYear + 10));
        if (!in_array((int) $year, $yearOptions, true)) {
            $yearOptions[] = (int) $year;
            sort($yearOptions);
        }
        $page_title = 'Annual Uploads';
        $uploadConfig = [
            'folder' => $selectedFolder,
            'ownerId' => (int) $_SESSION['user_id'],
            'basePath' => $GLOBALS['base_path'] ?? '/',
            'csrfToken' => $_SESSION['annual_csrf_token']
        ];
        ob_start();
        require 'views/annual/uploads.php';
        $content = ob_get_clean();
        require 'views/layout.php';
    }

    public function createFolder() {
        $this->requireCouncil();
        $token = $_POST['csrf_token'] ?? '';
        if (!$this->verifyCsrf($token)) {
            $this->respond(['success' => false, 'message' => 'Your session expired. Reload the page and try again.'], 403);
        }

        if (!is_dir($this->annualRoot()) && !mkdir($this->annualRoot(), 0755, true) && !is_dir($this->annualRoot())) {
            $this->respond(['success' => false, 'message' => 'Unable to create the Annual workspace. Check the uploads folder permissions.'], 500);
        }

        $folderName = (string) date('Y');
        $directory = $this->folderDirectory($folderName);
        $suffix = 2;
        while (is_dir($directory)) {
            $folderName = date('Y') . ' ' . $suffix++;
            $directory = $this->folderDirectory($folderName);
        }
        if (!mkdir($directory, 0755, true)) {
            $this->respond(['success' => false, 'message' => 'Unable to create a folder. Check the uploads folder permissions.'], 500);
        }

        $this->respond(['success' => true, 'folder' => $folderName]);
    }

    public function renameFolder() {
        $this->requireCouncil();
        $token = $_POST['csrf_token'] ?? '';
        if (!$this->verifyCsrf($token)) {
            $this->respond(['success' => false, 'message' => 'Your session expired. Reload the page and try again.'], 403);
        }

        $oldName = $_POST['old_name'] ?? '';
        $newName = $_POST['new_name'] ?? '';
        if (is_string($newName)) {
            $newName = trim($newName);
        }
        $oldDirectory = $this->folderDirectory($oldName);
        $newDirectory = $this->folderDirectory($newName);
        if ($oldDirectory === false || $newDirectory === false || !is_dir($oldDirectory)) {
            $this->respond(['success' => false, 'message' => 'Enter a valid folder name. Avoid file-system reserved characters and names.'], 422);
        }
        if ($oldName === $newName) {
            $this->respond(['success' => true, 'folder' => $newName]);
        }
        if (is_dir($newDirectory) || file_exists($newDirectory)) {
            $this->respond(['success' => false, 'message' => 'A folder with that name already exists.'], 409);
        }
        if (!rename($oldDirectory, $newDirectory)) {
            $this->respond(['success' => false, 'message' => 'Unable to rename the folder. Check the uploads folder permissions and try again.'], 500);
        }

        $this->respond(['success' => true, 'folder' => $newName]);
    }

    public function uploadAttachment() {
        $this->requireCouncil();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->respond(['success' => false, 'message' => 'Invalid request method.'], 405);
        }
        if (!$this->verifyCsrf($_POST['csrf_token'] ?? '')) {
            $this->respond(['success' => false, 'message' => 'Your session expired. Reload the page and try again.'], 403);
        }
        if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 39845888) {
            $this->respond(['success' => false, 'message' => 'The attachment is too large to upload.'], 413);
        }

        $folder = $_POST['folder'] ?? null;
        $documentKey = $_POST['document'] ?? null;
        $documents = AnnualDocuments::attachments((int) date('Y'));
        if (!is_string($folder) || !is_string($documentKey) || !isset($documents[$documentKey])) {
            $this->respond(['success' => false, 'message' => 'Select a valid annual folder and document.'], 422);
        }
        $directory = $this->folderDirectory($folder);
        if ($directory === false || !is_dir($directory)) {
            $this->respond(['success' => false, 'message' => 'The selected annual folder is unavailable.'], 404);
        }
        if (!isset($_FILES['attachment']) || !is_array($_FILES['attachment'])) {
            $this->respond(['success' => false, 'message' => 'Choose a file to upload.'], 422);
        }

        $file = $_FILES['attachment'];
        $document = $documents[$documentKey];
        $uploadFiles = [];
        if ($document['kind'] === 'photo') {
            if (!isset($file['name'], $file['tmp_name'], $file['size'], $file['error']) ||
                !is_array($file['name']) || !is_array($file['tmp_name']) ||
                !is_array($file['size']) || !is_array($file['error'])) {
                $this->respond(['success' => false, 'message' => 'Select up to five photos to upload.'], 422);
            }
            $fileCount = count($file['name']);
            if ($fileCount < 1) {
                $this->respond(['success' => false, 'message' => 'Choose at least one photo to upload.'], 422);
            }
            if ($fileCount > $document['maxFiles']) {
                $this->respond(['success' => false, 'message' => 'Upload no more than five photos at once.'], 422);
            }
            foreach (array_keys($file['name']) as $index) {
                if (!array_key_exists($index, $file['tmp_name']) ||
                    !array_key_exists($index, $file['size']) ||
                    !array_key_exists($index, $file['error'])) {
                    $this->respond(['success' => false, 'message' => 'The selected photos could not be uploaded.'], 422);
                }
                $uploadFiles[] = [
                    'name' => $file['name'][$index],
                    'tmp_name' => $file['tmp_name'][$index],
                    'size' => $file['size'][$index],
                    'error' => $file['error'][$index]
                ];
            }
        } else {
            if (!isset($file['name'], $file['tmp_name'], $file['size'], $file['error']) ||
                is_array($file['name']) || is_array($file['tmp_name']) ||
                is_array($file['size']) || is_array($file['error'])) {
                $this->respond(['success' => false, 'message' => 'Choose one supported file to upload.'], 422);
            }
            $uploadFiles[] = $file;
        }

        $fileInfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($fileInfo === false) {
            $this->respond(['success' => false, 'message' => 'The uploaded file type could not be verified.'], 500);
        }
        $validatedFiles = [];
        foreach ($uploadFiles as $uploadFile) {
            $error = $uploadFile['error'];
            if ($error !== UPLOAD_ERR_OK ||
                !is_string($uploadFile['tmp_name']) || !is_string($uploadFile['name']) ||
                !is_numeric($uploadFile['size']) || !is_uploaded_file($uploadFile['tmp_name'])) {
                $status = in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 413 : 422;
                $message = $error === UPLOAD_ERR_NO_FILE ? 'Choose a file to upload.' : 'The selected file could not be uploaded.';
                $this->respond(['success' => false, 'message' => $message], $status);
            }

            $extension = strtolower(pathinfo($uploadFile['name'], PATHINFO_EXTENSION));
            $maxBytes = $document['kind'] === 'photo' ? 7340032 : 20971520;
            if ((int) $uploadFile['size'] < 1 || (int) $uploadFile['size'] > $maxBytes ||
                !in_array($extension, $document['extensions'], true)) {
                $this->respond(['success' => false, 'message' => 'Choose a supported file within the size limit.'], 422);
            }

            $mimeType = finfo_file($fileInfo, $uploadFile['tmp_name']);
            if (!is_string($mimeType) ||
                !in_array($mimeType, $document['mimeTypes'][$extension], true)) {
                $this->respond(['success' => false, 'message' => 'The file contents do not match an allowed file type.'], 422);
            }
            $validatedFiles[] = [
                'tmp_name' => $uploadFile['tmp_name'],
                'extension' => $extension
            ];
        }

        $attachmentDirectory = $directory . DIRECTORY_SEPARATOR . 'attachments';
        if (!is_dir($attachmentDirectory) &&
            !mkdir($attachmentDirectory, 0755, true) && !is_dir($attachmentDirectory)) {
            $this->respond(['success' => false, 'message' => 'Unable to create the attachments folder. Check uploads permissions.'], 500);
        }
        $destinations = [];
        foreach ($validatedFiles as $validatedFile) {
            $filename = $documentKey . '-' . bin2hex(random_bytes(16)) . '.' . $validatedFile['extension'];
            $destination = $attachmentDirectory . DIRECTORY_SEPARATOR . $filename;
            if (!move_uploaded_file($validatedFile['tmp_name'], $destination)) {
                foreach ($destinations as $savedPath) {
                    if (is_file($savedPath) && !unlink($savedPath)) {
                        error_log('Unable to remove a partially saved annual attachment: ' . $savedPath);
                    }
                }
                $this->respond(['success' => false, 'message' => 'Unable to save the attachment. Check uploads permissions and try again.'], 500);
            }
            $destinations[] = $destination;
        }

        foreach ($documents[$documentKey]['extensions'] as $oldExtension) {
            $existingAttachments = glob($attachmentDirectory . DIRECTORY_SEPARATOR . $documentKey . '-*.' . $oldExtension);
            if ($existingAttachments === false) {
                continue;
            }
            foreach ($existingAttachments as $existingAttachment) {
                if (!in_array($existingAttachment, $destinations, true) &&
                    is_file($existingAttachment) && !is_link($existingAttachment) &&
                    !unlink($existingAttachment)) {
                    error_log('Unable to remove a replaced annual attachment: ' . $existingAttachment);
                }
            }
        }

        $this->respond([
            'success' => true,
            'message' => 'Attachment uploaded.',
            'files' => array_map('basename', $destinations)
        ]);
    }

    public function downloadAttachment() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $isPublicProjectRequest = ($_GET['public'] ?? '') === '1';
        $role = $_SESSION['role'] ?? '';
        if (!$isPublicProjectRequest &&
            (!isset($_SESSION['user_id']) || !in_array($role, ['sk_admin', 'lydo', 'sk_fed'], true))) {
            http_response_code(403);
            exit('Unauthorized access.');
        }

        $ownerId = filter_var($_GET['owner_id'] ?? ($_SESSION['user_id'] ?? null), FILTER_VALIDATE_INT);
        $folder = $_GET['folder'] ?? '';
        $documentKey = $_GET['document'] ?? '';
        if ($ownerId === false || $ownerId < 1 || !is_string($folder) || !is_string($documentKey)) {
            http_response_code(404);
            exit('Attachment not found.');
        }
        if ($isPublicProjectRequest) {
            $projectId = filter_var($_GET['project_id'] ?? null, FILTER_VALIDATE_INT);
            if ($projectId === false || $projectId < 1) {
                http_response_code(404);
                exit('Attachment not found.');
            }
            $database = new Database();
            $db = $database->connect();
            if (!$db instanceof PDO) {
                http_response_code(503);
                exit('Annual attachment access is temporarily unavailable.');
            }
            $approvalStatement = $db->prepare(
                "SELECT p.user_id, p.start_date, p.created_at, p.abyip_code
                 FROM projects p
                 JOIN project_milestones m ON m.project_id = p.id AND m.stage = 'lydo_approved'
                 WHERE p.id = :project_id
                 LIMIT 1"
            );
            $approvalStatement->execute([':project_id' => $projectId]);
            $approvedProject = $approvalStatement->fetch(PDO::FETCH_ASSOC);
            $projectYear = $approvedProject ? AnnualDocuments::projectYear($approvedProject) : null;
            if (!$approvedProject || (int) $approvedProject['user_id'] !== $ownerId ||
                $projectYear === null ||
                AnnualDocuments::folderYear($folder, (int) date('Y')) !== $projectYear) {
                http_response_code(404);
                exit('Attachment not found.');
            }
        }
        if ($role === 'sk_admin' && $ownerId !== (int) $_SESSION['user_id']) {
            http_response_code(403);
            exit('Unauthorized access.');
        }

        $year = AnnualDocuments::folderYear($folder, (int) date('Y'));
        $documents = AnnualDocuments::attachments($year);
        if (!isset($documents[$documentKey])) {
            http_response_code(404);
            exit('Attachment not found.');
        }
        $directory = $this->folderDirectory($folder, $ownerId);
        if ($directory === false) {
            http_response_code(404);
            exit('Attachment not found.');
        }
        $requestedFile = $_GET['file'] ?? null;
        if ($requestedFile === null) {
            $path = AnnualDocuments::findAttachment($directory, $documentKey, $year);
        } elseif (is_string($requestedFile)) {
            $isValidFile = false;
            foreach ($documents[$documentKey]['extensions'] as $extension) {
                if (preg_match(
                    '/^' . preg_quote($documentKey, '/') . '-[a-f0-9]{32}\.' . preg_quote($extension, '/') . '$/D',
                    $requestedFile
                )) {
                    $isValidFile = true;
                    break;
                }
            }
            $candidate = $directory . DIRECTORY_SEPARATOR . 'attachments' . DIRECTORY_SEPARATOR . $requestedFile;
            $path = $isValidFile && is_file($candidate) && !is_link($candidate) ? $candidate : false;
        } else {
            $path = false;
        }
        if ($path === false) {
            http_response_code(404);
            exit('Attachment not found.');
        }
        $fileInfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($fileInfo === false) {
            http_response_code(500);
            exit('The attachment type could not be verified.');
        }
        $mimeType = finfo_file($fileInfo, $path);
        if (!is_string($mimeType)) {
            http_response_code(500);
            exit('The attachment type could not be verified.');
        }

        header('Content-Type: ' . $mimeType);
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        header('Content-Disposition: ' . ($documents[$documentKey]['kind'] === 'photo' ? 'inline' : 'attachment') .
            '; filename="' . $documentKey . '.' . pathinfo($path, PATHINFO_EXTENSION) . '"');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit;
    }

    public function saveForm() {
        $this->requireCouncil();
        $token = $_SERVER['HTTP_X_ANNUAL_CSRF'] ?? '';
        if (!$this->verifyCsrf($token)) {
            $this->respond(['success' => false, 'message' => 'Your session expired. Reload the page and try again.'], 403);
        }
        if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 1048576) {
            $this->respond(['success' => false, 'message' => 'The annual form is too large to save.'], 413);
        }

        $payload = json_decode(file_get_contents('php://input'), true);
        if (!is_array($payload)) {
            $this->respond(['success' => false, 'message' => 'Invalid annual form data.'], 400);
        }
        $folderName = $payload['folder'] ?? null;
        $formKey = $payload['form'] ?? null;
        $cells = $payload['cells'] ?? null;
        $layout = $payload['layout'] ?? [];
        $directory = $this->folderDirectory($folderName);
        if ($directory === false || !in_array($formKey, $this->formKeys, true) || !is_dir($directory)) {
            $this->respond(['success' => false, 'message' => 'The selected folder or annual document is unavailable.'], 404);
        }
        if (!is_array($cells) || count($cells) > 5000) {
            $this->respond(['success' => false, 'message' => 'Invalid annual form cell data.'], 422);
        }
        if (!$this->isValidLayout($layout)) {
            $this->respond(['success' => false, 'message' => 'Invalid annual worksheet layout data.'], 422);
        }

        foreach ($cells as $key => $value) {
            if (!is_string($key) || !preg_match('/^[^:\x00-\x1F]{1,100}:[A-Z]{1,3}[1-9][0-9]{0,5}$/', $key) ||
                !is_string($value) || strlen($value) > 10000) {
                $this->respond(['success' => false, 'message' => 'The annual form contains invalid cell data.'], 422);
            }
        }

        $json = json_encode(
            ['cells' => $cells, 'layout' => $layout],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        if ($json === false) {
            $this->respond(['success' => false, 'message' => 'Unable to encode the annual form data.'], 500);
        }
        $path = $directory . '/' . $formKey . '.json';
        $written = file_put_contents($path, $json, LOCK_EX);
        if ($written === false || $written !== strlen($json)) {
            $this->respond(['success' => false, 'message' => 'Unable to save the annual form. Check the folder permissions and try again.'], 500);
        }

        $this->respond(['success' => true, 'message' => 'Annual form saved.']);
    }
}
