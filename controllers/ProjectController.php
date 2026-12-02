<?php
// controllers/ProjectController.php
require_once 'core/Database.php';
require_once 'models/Project.php';
require_once 'models/Transaction.php';

class ProjectController {
    private function isValidProjectCsrfToken() {
        $submittedToken = $_POST['project_csrf_token'] ?? '';
        $sessionToken = $_SESSION['project_csrf_token'] ?? '';
        return is_string($submittedToken) && is_string($sessionToken) &&
            $submittedToken !== '' && hash_equals($sessionToken, $submittedToken);
    }

    private function getProjectId() {
        $projectId = filter_var($_POST['project_id'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1]
        ]);
        return $projectId === false ? null : $projectId;
    }

    private function getProjectDetailsFromPost(&$error) {
        $title = $_POST['title'] ?? null;
        $description = $_POST['description'] ?? '';
        $budget = $_POST['budget'] ?? null;
        $budgetCategory = $_POST['budget_category'] ?? null;

        if (!is_string($title) || !is_string($description) || !is_string($budget) || !is_string($budgetCategory)) {
            $error = 'Invalid project details.';
            return null;
        }

        $title = trim($title);
        $description = trim($description);
        $budget = trim($budget);
        $budgetCategory = trim($budgetCategory);

        if ($budgetCategory === 'Other') {
            $customBudgetCategory = $_POST['custom_budget_category'] ?? null;
            if (!is_string($customBudgetCategory)) {
                $error = 'Please enter a valid budget category.';
                return null;
            }
            $budgetCategory = trim($customBudgetCategory);
        }

        if ($title === '' || strlen($title) > 255 || strlen($description) > 65535 ||
            $budgetCategory === '' || strlen($budgetCategory) > 100 ||
            !preg_match('/^\d{1,13}(?:\.\d{1,2})?$/', $budget) || (float) $budget <= 0) {
            $error = 'Enter a project title, budget, and budget category using valid values.';
            return null;
        }

        return [
            'title' => $title,
            'description' => $description,
            'budget' => $budget,
            'budget_category' => $budgetCategory
        ];
    }

    private function getProjectScheduleFromPost(&$error) {
        $startDate = $_POST['start_date'] ?? '';
        $finishDate = $_POST['finish_date'] ?? '';
        $contractor = $_POST['contractor'] ?? '';
        if (!is_string($startDate) || !is_string($finishDate) || !is_string($contractor)) {
            $error = 'Invalid project dates or contractor.';
            return null;
        }

        $startDate = trim($startDate);
        $finishDate = trim($finishDate);
        $contractor = trim($contractor);
        $isValidDate = static function($value) {
            if ($value === '') {
                return true;
            }
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                return false;
            }
            [$year, $month, $day] = array_map('intval', explode('-', $value));
            return checkdate($month, $day, $year);
        };
        if (!$isValidDate($startDate) || !$isValidDate($finishDate) ||
            ($startDate !== '' && $finishDate !== '' && $finishDate < $startDate)) {
            $error = 'Enter valid project dates and make sure the finish date is not before the start date.';
            return null;
        }
        if (strlen($contractor) > 255) {
            $error = 'Contractor name must be 255 characters or fewer.';
            return null;
        }

        return [
            'start_date' => $startDate !== '' ? $startDate : null,
            'finish_date' => $finishDate !== '' ? $finishDate : null,
            'contractor' => $contractor
        ];
    }

    private function getProjectImageUploads(&$error) {
        if (!isset($_FILES['project_images'])) {
            return [];
        }

        $files = $_FILES['project_images'];
        if (!is_array($files) || !is_array($files['name'] ?? null) ||
            !is_array($files['tmp_name'] ?? null) || !is_array($files['error'] ?? null)) {
            $error = 'Invalid project image upload.';
            return null;
        }

        $allowedTypes = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp'
        ];
        $uploads = [];
        foreach ($files['error'] as $index => $uploadError) {
            if ($uploadError === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if ($uploadError !== UPLOAD_ERR_OK) {
                $error = 'One of the project photos could not be uploaded. Please try again.';
                return null;
            }

            $temporaryPath = $files['tmp_name'][$index] ?? '';
            if (!is_string($temporaryPath) || !is_uploaded_file($temporaryPath)) {
                $error = 'One of the selected project photos is invalid.';
                return null;
            }

            $fileSize = filesize($temporaryPath);
            if ($fileSize === false || $fileSize === 0 || $fileSize > 5 * 1024 * 1024) {
                $error = 'Each project photo must be smaller than or equal to 5 MB.';
                return null;
            }

            $fileInfo = new finfo(FILEINFO_MIME_TYPE);
            $mimeType = $fileInfo->file($temporaryPath);
            $imageInfo = @getimagesize($temporaryPath);
            if (!isset($allowedTypes[$mimeType]) || $imageInfo === false ||
                empty($imageInfo[0]) || empty($imageInfo[1]) || $imageInfo[0] * $imageInfo[1] > 30000000) {
                $error = 'Project photos must be valid JPEG, PNG, or WebP images.';
                return null;
            }

            $uploads[] = [
                'temporary_path' => $temporaryPath,
                'extension' => $allowedTypes[$mimeType]
            ];
        }

        if (count($uploads) > 5) {
            $error = 'You can upload a maximum of 5 project photos.';
            return null;
        }

        return $uploads;
    }

    private function getProjectSupportDocumentUpload(&$error) {
        if (!isset($_FILES['supporting_document'])) {
            return null;
        }

        $file = $_FILES['supporting_document'];
        if (!is_array($file) || !array_key_exists('error', $file)) {
            $error = 'Invalid supporting document upload.';
            return false;
        }
        if ($file['error'] === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if ($file['error'] !== UPLOAD_ERR_OK ||
            !is_string($file['name'] ?? null) ||
            !is_string($file['tmp_name'] ?? null) ||
            !is_uploaded_file($file['tmp_name'])) {
            $error = 'The supporting document could not be uploaded. Please try again.';
            return false;
        }

        $extension = strtolower(pathinfo(basename($file['name']), PATHINFO_EXTENSION));
        if (!in_array($extension, ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png'], true)) {
            $error = 'The supporting document must be a PDF, Word document, JPG, or PNG file.';
            return false;
        }

        $fileSize = filesize($file['tmp_name']);
        if ($fileSize === false || $fileSize === 0 || $fileSize > 10 * 1024 * 1024) {
            $error = 'The supporting document must be smaller than or equal to 10 MB.';
            return false;
        }

        $isValidContent = false;
        if (in_array($extension, ['jpg', 'jpeg', 'png'], true)) {
            $imageInfo = @getimagesize($file['tmp_name']);
            $expectedMime = $extension === 'png' ? 'image/png' : 'image/jpeg';
            $isValidContent = $imageInfo !== false && ($imageInfo['mime'] ?? '') === $expectedMime;
        } else {
            $handle = @fopen($file['tmp_name'], 'rb');
            if ($handle !== false) {
                $header = fread($handle, 8);
                fclose($handle);
                if ($extension === 'pdf') {
                    $isValidContent = strncmp((string) $header, '%PDF-', 5) === 0;
                } elseif ($extension === 'doc') {
                    $isValidContent = strtoupper(bin2hex((string) $header)) === 'D0CF11E0A1B11AE1';
                } else {
                    $isValidContent = strncmp((string) $header, 'PK', 2) === 0;
                }
            }
        }

        if (!$isValidContent) {
            $error = 'The supporting document file contents do not match its file type.';
            return false;
        }

        return [
            'temporary_path' => $file['tmp_name'],
            'extension' => $extension
        ];
    }

    private function removeProjectImageFiles(array $imagePaths) {
        foreach ($imagePaths as $imagePath) {
            if (!is_string($imagePath) ||
                !preg_match('~^uploads/project-images/[a-f0-9]{32}\.(?:jpe?g|png|webp)$~i', $imagePath)) {
                continue;
            }

            $fileName = substr($imagePath, strlen('uploads/project-images/'));
            $absolutePath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' .
                DIRECTORY_SEPARATOR . 'project-images' . DIRECTORY_SEPARATOR . $fileName;
            if (is_file($absolutePath) && !unlink($absolutePath)) {
                error_log('Unable to remove project image: ' . $absolutePath);
            }
        }
    }

    public function create() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        
        header('Content-Type: application/json');
        
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'sk_admin') {
                echo json_encode(['success' => false, 'message' => 'Unauthorized access.']);
                return;
            }

            $database = new Database();
            $db = $database->connect();
            $project = new Project($db);

            $project->user_id = $_SESSION['user_id'];
            $project->title = $_POST['title'] ?? '';
            $project->description = $_POST['description'] ?? '';
            $project->budget_category = trim($_POST['budget_category'] ?? '');
            $scheduleError = '';
            $schedule = $this->getProjectScheduleFromPost($scheduleError);
            if ($schedule === null) {
                echo json_encode(['success' => false, 'message' => $scheduleError]);
                return;
            }
            $project->start_date = $schedule['start_date'];
            $project->finish_date = $schedule['finish_date'];
            $project->contractor = $schedule['contractor'];
            if ($project->budget_category === 'Other') {
                $project->budget_category = trim($_POST['custom_budget_category'] ?? '');
                if ($project->budget_category === '' || strlen($project->budget_category) > 100) {
                    echo json_encode(['success' => false, 'message' => 'Please enter a budget category of 100 characters or fewer.']);
                    return;
                }
            }
            $project->budget = $_POST['budget'] ?? 0;

            if (empty($project->title) || empty($project->budget)) {
                echo json_encode(['success' => false, 'message' => 'Title and budget are required.']);
                return;
            }

            if ($project->create()) {
                // Auto-mark Planning milestone
                require_once 'core/MilestoneHelper.php';
                $new_project_id = $project->id;
                MilestoneHelper::mark($db, $new_project_id, 'planning', 'Project registered in system.');

                echo json_encode(['success' => true, 'message' => 'Project registered successfully.']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to register project.']);
            }
        } else {
            echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
        }
    }

    public function update() {
        $this->saveProjectDetails(false);
    }

    public function submit_details() {
        $this->saveProjectDetails(true);
    }

    private function saveProjectDetails($submitForReview) {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        header('Content-Type: application/json');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
            return;
        }
        if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'sk_admin') {
            echo json_encode(['success' => false, 'message' => 'Unauthorized access.']);
            return;
        }
        if (!$this->isValidProjectCsrfToken()) {
            echo json_encode(['success' => false, 'message' => 'Your session expired. Refresh the page and try again.']);
            return;
        }

        $projectId = $this->getProjectId();
        $error = '';
        $details = $this->getProjectDetailsFromPost($error);
        if ($projectId === null || $details === null) {
            echo json_encode(['success' => false, 'message' => $error !== '' ? $error : 'Invalid project.']);
            return;
        }
        $imageUploads = $this->getProjectImageUploads($error);
        if ($imageUploads === null) {
            echo json_encode(['success' => false, 'message' => $error]);
            return;
        }
        $supportDocumentUpload = $this->getProjectSupportDocumentUpload($error);
        if ($supportDocumentUpload === false) {
            echo json_encode(['success' => false, 'message' => $error]);
            return;
        }
        $submittedRemoveImageIds = $_POST['remove_project_image_ids'] ?? [];
        if (!is_array($submittedRemoveImageIds)) {
            echo json_encode(['success' => false, 'message' => 'Invalid project photo selection.']);
            return;
        }
        $removeImageIds = [];
        foreach ($submittedRemoveImageIds as $submittedImageId) {
            $imageId = filter_var($submittedImageId, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1]
            ]);
            if ($imageId === false) {
                echo json_encode(['success' => false, 'message' => 'Invalid project photo selection.']);
                return;
            }
            $removeImageIds[] = $imageId;
        }
        $removeImageIds = array_values(array_unique($removeImageIds));

        $schedule = null;
        if (array_key_exists('start_date', $_POST) || array_key_exists('finish_date', $_POST) || array_key_exists('contractor', $_POST)) {
            $scheduleError = '';
            $schedule = $this->getProjectScheduleFromPost($scheduleError);
            if ($schedule === null) {
                echo json_encode(['success' => false, 'message' => $scheduleError]);
                return;
            }
        }

        $db = null;
        $uploadedImagePaths = [];
        $uploadedSupportDocumentPath = null;
        $removedImagePaths = [];
        try {
            $database = new Database();
            $db = $database->connect();
            $db->beginTransaction();

            $projectStmt = $db->prepare(
                'SELECT id, abyip_code FROM projects WHERE id = :id AND user_id = :user_id FOR UPDATE'
            );
            $projectStmt->execute([':id' => $projectId, ':user_id' => $_SESSION['user_id']]);
            $ownedProject = $projectStmt->fetch(PDO::FETCH_ASSOC);
            if (!$ownedProject) {
                $db->rollBack();
                echo json_encode(['success' => false, 'message' => 'Project not found.']);
                return;
            }
            $imageCountStmt = $db->prepare('SELECT COUNT(*) FROM project_images WHERE project_id = :project_id');
            $imageCountStmt->execute([':project_id' => $projectId]);
            $existingImageCount = (int) $imageCountStmt->fetchColumn();

            if (!empty($removeImageIds)) {
                $imagePlaceholders = [];
                $imageParams = [':project_id' => $projectId];
                foreach ($removeImageIds as $index => $imageId) {
                    $placeholder = ':image_id_' . $index;
                    $imagePlaceholders[] = $placeholder;
                    $imageParams[$placeholder] = $imageId;
                }
                $removeImagesStmt = $db->prepare(
                    'SELECT id, image_path FROM project_images WHERE project_id = :project_id AND id IN (' .
                    implode(', ', $imagePlaceholders) . ') FOR UPDATE'
                );
                $removeImagesStmt->execute($imageParams);
                $imagesToRemove = $removeImagesStmt->fetchAll(PDO::FETCH_ASSOC);
                if (count($imagesToRemove) !== count($removeImageIds)) {
                    $db->rollBack();
                    echo json_encode(['success' => false, 'message' => 'One or more selected project photos could not be found.']);
                    return;
                }
                $removedImagePaths = array_column($imagesToRemove, 'image_path');
            }

            $remainingImageCount = $existingImageCount - count($removeImageIds);
            if ($remainingImageCount + count($imageUploads) > 5) {
                $db->rollBack();
                echo json_encode(['success' => false, 'message' => 'A project can have a maximum of 5 photos, including photos already saved.']);
                return;
            }
            if ($submitForReview && (!is_string($ownedProject['abyip_code']) || trim($ownedProject['abyip_code']) === '')) {
                throw new RuntimeException('The project reference code is unavailable, so the review submission could not be created.');
            }

            $project = new Project($db);
            $project->title = $details['title'];
            $project->description = $details['description'];
            $project->budget = $details['budget'];
            $project->budget_category = $details['budget_category'];
            if (!$project->updateDetails($projectId, $_SESSION['user_id'], $schedule)) {
                throw new RuntimeException('The project details could not be updated.');
            }

            if ($submitForReview) {
                $supportDocumentPath = null;
                if ($supportDocumentUpload !== null) {
                    $uploadDirectory = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'transactions';
                    if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
                        throw new RuntimeException('The supporting document directory could not be created.');
                    }

                    $fileName = 'project_details_' . bin2hex(random_bytes(16)) . '.' . $supportDocumentUpload['extension'];
                    $uploadedSupportDocumentPath = $uploadDirectory . DIRECTORY_SEPARATOR . $fileName;
                    if (!move_uploaded_file($supportDocumentUpload['temporary_path'], $uploadedSupportDocumentPath)) {
                        throw new RuntimeException('The supporting document could not be saved.');
                    }
                    $supportDocumentPath = 'uploads/transactions/' . $fileName;
                }

                $transaction = new Transaction($db);
                if (!$transaction->submitProjectDetails($projectId, $ownedProject['abyip_code'], $details['budget'], $supportDocumentPath)) {
                    throw new RuntimeException('The project details review submission could not be saved.');
                }
            }

            if (!empty($removeImageIds)) {
                $deleteImagesStmt = $db->prepare(
                    'DELETE FROM project_images WHERE project_id = :project_id AND id IN (' .
                    implode(', ', $imagePlaceholders) . ')'
                );
                $deleteImagesStmt->execute($imageParams);
            }

            if (!empty($imageUploads)) {
                $uploadDirectory = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'project-images';
                if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
                    throw new RuntimeException('The project image directory could not be created.');
                }

                $imageInsert = $db->prepare('INSERT INTO project_images (project_id, image_path) VALUES (:project_id, :image_path)');
                foreach ($imageUploads as $imageUpload) {
                    $fileName = bin2hex(random_bytes(16)) . '.' . $imageUpload['extension'];
                    $absolutePath = $uploadDirectory . DIRECTORY_SEPARATOR . $fileName;
                    if (!move_uploaded_file($imageUpload['temporary_path'], $absolutePath)) {
                        throw new RuntimeException('A project photo could not be saved.');
                    }
                    $uploadedImagePaths[] = $absolutePath;
                    $imageInsert->execute([
                        ':project_id' => $projectId,
                        ':image_path' => 'uploads/project-images/' . $fileName
                    ]);
                }
            }

            $db->commit();
            $this->removeProjectImageFiles($removedImagePaths);
            echo json_encode([
                'success' => true,
                'message' => $submitForReview
                    ? 'Project details updated and submitted for review.'
                    : 'Project updated successfully.'
            ]);
        } catch (Throwable $e) {
            if ($db instanceof PDO && $db->inTransaction()) {
                $db->rollBack();
            }
            foreach ($uploadedImagePaths as $uploadedImagePath) {
                if (is_file($uploadedImagePath) && !unlink($uploadedImagePath)) {
                    error_log('Unable to remove project image after a failed save: ' . $uploadedImagePath);
                }
            }
            if ($uploadedSupportDocumentPath !== null && is_file($uploadedSupportDocumentPath) && !unlink($uploadedSupportDocumentPath)) {
                error_log('Unable to remove supporting document after a failed save: ' . $uploadedSupportDocumentPath);
            }
            error_log('Project details submission failed: ' . $e->getMessage());
            echo json_encode([
                'success' => false,
                'message' => 'Project details, photos, supporting document, and review submission were not saved. Please try again.'
            ]);
        }
    }

    public function delete() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        header('Content-Type: application/json');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
            return;
        }
        if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'sk_admin') {
            echo json_encode(['success' => false, 'message' => 'Unauthorized access.']);
            return;
        }
        if (!$this->isValidProjectCsrfToken()) {
            echo json_encode(['success' => false, 'message' => 'Your session expired. Refresh the page and try again.']);
            return;
        }

        $projectId = $this->getProjectId();
        if ($projectId === null) {
            echo json_encode(['success' => false, 'message' => 'Invalid project.']);
            return;
        }

        $database = new Database();
        $db = $database->connect();
        $imageStmt = $db->prepare('SELECT image_path FROM project_images WHERE project_id = :project_id');
        $imageStmt->execute([':project_id' => $projectId]);
        $imagePaths = $imageStmt->fetchAll(PDO::FETCH_COLUMN);
        $project = new Project($db);
        if ($project->delete($projectId, $_SESSION['user_id'])) {
            $this->removeProjectImageFiles($imagePaths);
            echo json_encode(['success' => true, 'message' => 'Project and its associated records were deleted.']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Project not found or could not be deleted.']);
        }
    }

    public function update_status() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        
        header('Content-Type: application/json');
        
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'sk_admin') {
                echo json_encode(['success' => false, 'message' => 'Unauthorized access.']);
                return;
            }

            $project_id = $_POST['project_id'] ?? 0;
            $status = $_POST['status'] ?? '';
            $valid_statuses = ['planned', 'ongoing', 'completed'];

            if (!$project_id || !in_array($status, $valid_statuses)) {
                echo json_encode(['success' => false, 'message' => 'Invalid parameters.']);
                return;
            }

            $database = new Database();
            $db = $database->connect();

            $projectStmt = $db->prepare("SELECT id FROM projects WHERE id = :id AND user_id = :user_id");
            $projectStmt->execute([
                ':id' => $project_id,
                ':user_id' => $_SESSION['user_id']
            ]);
            if (!$projectStmt->fetch(PDO::FETCH_ASSOC)) {
                echo json_encode(['success' => false, 'message' => 'Project not found.']);
                return;
            }

            $stmt = $db->prepare("UPDATE projects SET status = :status WHERE id = :id AND user_id = :user_id");
            if ($stmt->execute([
                ':status' => $status,
                ':id' => $project_id,
                ':user_id' => $_SESSION['user_id']
            ])) {
                echo json_encode(['success' => true, 'message' => 'Status updated.']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to update status.']);
            }
        } else {
            echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
        }
    }
}
?>
