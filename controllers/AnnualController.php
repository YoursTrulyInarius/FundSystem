<?php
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
                if (count($operations) > 200) {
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
                if (count($items) > 100) {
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
                if (count($items) > 200) {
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

    public function createFolder() {
        $this->requireCouncil();
        $token = $_POST['csrf_token'] ?? '';
        if (!$this->verifyCsrf($token)) {
            $this->respond(['success' => false, 'message' => 'Your session expired. Reload the page and try again.'], 403);
        }

        if (!is_dir($this->annualRoot()) && !mkdir($this->annualRoot(), 0755, true) && !is_dir($this->annualRoot())) {
            $this->respond(['success' => false, 'message' => 'Unable to create the Annual workspace. Check the uploads folder permissions.'], 500);
        }

        $folderName = 'New Folder';
        $directory = $this->folderDirectory($folderName);
        $suffix = 2;
        while (is_dir($directory)) {
            $folderName = 'New Folder ' . $suffix++;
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
