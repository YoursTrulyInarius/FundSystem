<?php
// models/Project.php
class Project {
    private $conn;
    private $table = 'projects';

    public $id;
    public $user_id;
    public $title;
    public $description;
    public $abyip_code;
    public $budget_category;
    public $budget;
    public $start_date;
    public $finish_date;
    public $contractor;
    public $status;
    public $created_at;

    public function __construct($db) {
        $this->conn = $db;
    }

    // Get all projects (optionally for a specific user)
    public function read($user_id = null) {
        $query = 'SELECT * FROM ' . $this->table;
        if ($user_id) {
            $query .= ' WHERE user_id = :user_id';
        }
        $query .= ' ORDER BY created_at DESC';

        $stmt = $this->conn->prepare($query);
        if ($user_id) {
            $stmt->bindParam(':user_id', $user_id);
        }
        $stmt->execute();
        return $stmt;
    }

    public function readWithFilters($barangay = null, $status = null) {
        $query = "SELECT p.*, u.barangay_name
                  FROM " . $this->table . " p
                  JOIN users u ON p.user_id = u.id
                  WHERE u.role = 'sk_admin'";
        $params = [];

        if ($barangay !== null && $barangay !== '') {
            $query .= " AND TRIM(REPLACE(u.barangay_name, 'Barangay ', '')) = :barangay";
            $params[':barangay'] = $barangay;
        }
        if ($status !== null && $status !== '') {
            $query .= " AND p.status = :status";
            $params[':status'] = $status;
        }

        $query .= ' ORDER BY p.created_at DESC';
        $stmt = $this->conn->prepare($query);
        $stmt->execute($params);
        return $stmt;
    }

    // Create a new project
    public function create() {
        $this->title = htmlspecialchars(strip_tags($this->title));
        $this->description = htmlspecialchars(strip_tags($this->description));
        $this->budget_category = htmlspecialchars(strip_tags($this->budget_category));
        $this->budget = htmlspecialchars(strip_tags($this->budget));
        $this->contractor = htmlspecialchars(strip_tags($this->contractor ?? ''));

        $this->conn->beginTransaction();
        try {
            $query = 'INSERT INTO ' . $this->table . '
                (user_id, title, description, abyip_code, budget_category, budget, start_date, finish_date, contractor)
                VALUES (:user_id, :title, :description, NULL, :budget_category, :budget, :start_date, :finish_date, :contractor)';
            $stmt = $this->conn->prepare($query);
            $stmt->execute([
                ':user_id' => $this->user_id,
                ':title' => $this->title,
                ':description' => $this->description,
                ':budget_category' => $this->budget_category,
                ':budget' => $this->budget,
                ':start_date' => $this->start_date,
                ':finish_date' => $this->finish_date,
                ':contractor' => $this->contractor
            ]);

            $this->id = (int) $this->conn->lastInsertId();
            if ($this->id <= 0) {
                throw new RuntimeException('Unable to generate a project reference code.');
            }

            $this->abyip_code = sprintf('REF-%s-%06d', date('Y'), $this->id);
            $codeStmt = $this->conn->prepare('UPDATE ' . $this->table . ' SET abyip_code = :abyip_code WHERE id = :id');
            $codeStmt->execute([
                ':abyip_code' => $this->abyip_code,
                ':id' => $this->id
            ]);
            $this->conn->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            throw $e;
        }
    }

    public function updateDetails($project_id, $user_id, $schedule = null) {
        $fields = [
            'title = :title',
            'description = :description',
            'budget_category = :budget_category',
            'budget = :budget'
        ];
        $params = [
            ':title' => htmlspecialchars(strip_tags($this->title)),
            ':description' => htmlspecialchars(strip_tags($this->description)),
            ':budget_category' => htmlspecialchars(strip_tags($this->budget_category)),
            ':budget' => $this->budget,
            ':id' => $project_id,
            ':user_id' => $user_id
        ];
        if ($schedule !== null) {
            $fields[] = 'start_date = :start_date';
            $fields[] = 'finish_date = :finish_date';
            $fields[] = 'contractor = :contractor';
            $params[':start_date'] = $schedule['start_date'];
            $params[':finish_date'] = $schedule['finish_date'];
            $params[':contractor'] = htmlspecialchars(strip_tags($schedule['contractor']));
        }

        $query = 'UPDATE ' . $this->table . ' SET ' . implode(', ', $fields) . '
                  WHERE id = :id AND user_id = :user_id';
        $stmt = $this->conn->prepare($query);
        return $stmt->execute($params);
    }

    public function delete($project_id, $user_id) {
        $stmt = $this->conn->prepare('DELETE FROM ' . $this->table . ' WHERE id = :id AND user_id = :user_id');
        $stmt->execute([
            ':id' => $project_id,
            ':user_id' => $user_id
        ]);
        return $stmt->rowCount() > 0;
    }
}
?>
