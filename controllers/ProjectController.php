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
            $project->start_date = null;
            $project->finish_date = null;
            $project->contractor = null;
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

        $schedule = null;
        if (array_key_exists('start_date', $_POST) || array_key_exists('finish_date', $_POST) || array_key_exists('contractor', $_POST)) {
            $startDate = $_POST['start_date'] ?? '';
            $finishDate = $_POST['finish_date'] ?? '';
            $contractor = $_POST['contractor'] ?? '';
            if (!is_string($startDate) || !is_string($finishDate) || !is_string($contractor)) {
                echo json_encode(['success' => false, 'message' => 'Invalid project dates or contractor.']);
                return;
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
                echo json_encode(['success' => false, 'message' => 'Enter valid project dates and make sure the finish date is not before the start date.']);
                return;
            }
            if (strlen($contractor) > 255) {
                echo json_encode(['success' => false, 'message' => 'Contractor name must be 255 characters or fewer.']);
                return;
            }
            $schedule = [
                'start_date' => $startDate !== '' ? $startDate : null,
                'finish_date' => $finishDate !== '' ? $finishDate : null,
                'contractor' => $contractor
            ];
        }

        $db = null;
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
                $transaction = new Transaction($db);
                if (!$transaction->submitProjectDetails($projectId, $ownedProject['abyip_code'], $details['budget'])) {
                    throw new RuntimeException('The project details review submission could not be saved.');
                }
            }

            $db->commit();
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
            error_log('Project details submission failed: ' . $e->getMessage());
            echo json_encode([
                'success' => false,
                'message' => 'Project details and review submission were not saved. Please try again.'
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
        $project = new Project($db);
        if ($project->delete($projectId, $_SESSION['user_id'])) {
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
