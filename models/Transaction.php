<?php
// models/Transaction.php
class Transaction {
    private $conn;
    private $table = 'transactions';

    public $id;
    public $project_id;
    public $type;
    public $amount;
    public $reference_no;
    public $status;
    public $document_path;
    public $remarks;
    public $created_at;

    public function __construct($db) {
        $this->conn = $db;
    }

    public function readByProject($project_id) {
        $query = 'SELECT * FROM ' . $this->table . ' WHERE project_id = :project_id ORDER BY created_at DESC';
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':project_id', $project_id);
        $stmt->execute();
        return $stmt;
    }

    public function create() {
        $query = 'INSERT INTO ' . $this->table . ' 
            (project_id, type, amount, reference_no, document_path, remarks) 
            VALUES (:project_id, :type, :amount, :reference_no, :document_path, :remarks)';
        
        $stmt = $this->conn->prepare($query);

        $stmt->bindParam(':project_id', $this->project_id);
        $stmt->bindParam(':type', $this->type);
        $stmt->bindParam(':amount', $this->amount);
        $stmt->bindParam(':reference_no', $this->reference_no);
        $stmt->bindParam(':document_path', $this->document_path);
        $stmt->bindParam(':remarks', $this->remarks);

        if ($stmt->execute()) {
            return true;
        }
        return false;
    }

    public function submitProjectDetails($project_id, $reference_no, $amount, $document_path = null) {
        $query = "SELECT id, status
                  FROM " . $this->table . "
                  WHERE project_id = :project_id
                    AND type = 'project_details'
                    AND status IN ('pending', 'returned')
                  ORDER BY CASE status WHEN 'pending' THEN 0 ELSE 1 END, id DESC
                  LIMIT 1
                  FOR UPDATE";
        $stmt = $this->conn->prepare($query);
        $stmt->execute([':project_id' => $project_id]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($existing && $existing['status'] === 'returned') {
            $certificate = $this->conn->prepare(
                'SELECT id FROM certifications WHERE transaction_id = :transaction_id LIMIT 1'
            );
            $certificate->execute([':transaction_id' => $existing['id']]);
            if ($certificate->fetch(PDO::FETCH_ASSOC)) {
                $existing = false;
            }
        }

        if ($existing) {
            $update = $this->conn->prepare(
                "UPDATE " . $this->table . "
                 SET amount = :amount,
                     reference_no = :reference_no,
                     document_path = COALESCE(:document_path, document_path),
                     status = 'pending',
                     reviewed_by = NULL,
                     recorded_by = NULL,
                     remarks = NULL,
                     deficiency_reason = NULL,
                     created_at = CURRENT_TIMESTAMP
                 WHERE id = :id"
            );
            return $update->execute([
                ':amount' => $amount,
                ':reference_no' => $reference_no,
                ':document_path' => $document_path,
                ':id' => $existing['id']
            ]);
        }

        $insert = $this->conn->prepare(
            "INSERT INTO " . $this->table . "
             (project_id, type, amount, reference_no, document_path)
             VALUES (:project_id, 'project_details', :amount, :reference_no, :document_path)"
        );
        return $insert->execute([
            ':project_id' => $project_id,
            ':amount' => $amount,
            ':reference_no' => $reference_no,
            ':document_path' => $document_path
        ]);
    }
}
?>
