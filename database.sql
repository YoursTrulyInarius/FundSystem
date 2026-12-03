CREATE DATABASE IF NOT EXISTS watch_sk_fund;
USE watch_sk_fund;

CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('sk_admin', 'lydo', 'sk_fed', 'public') NOT NULL,
    barangay_name VARCHAR(100) NULL,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NULL UNIQUE,
    reset_token VARCHAR(255) NULL,
    reset_token_expires DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_username (username),
    INDEX idx_role (role)
);

CREATE TABLE projects (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    title VARCHAR(255) NOT NULL,
    description TEXT,
    abyip_code VARCHAR(100) NULL,
    budget_category VARCHAR(100) NULL,
    budget DECIMAL(15, 2) NOT NULL,
    start_date DATE NULL,
    finish_date DATE NULL,
    contractor VARCHAR(255) NULL,
    status ENUM('planned', 'ongoing', 'completed') DEFAULT 'planned',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_id (user_id),
    INDEX idx_status (status),
    INDEX idx_created_at (created_at)
);

CREATE TABLE project_images (
    id INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT NOT NULL,
    image_path VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
    INDEX idx_project_id (project_id)
);

CREATE TABLE project_milestones (
    id INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT NOT NULL,
    stage ENUM('planning', 'lydo_approved', 'sk_fed_approved', 'final') NOT NULL,
    description TEXT,
    date_achieved DATE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
    UNIQUE KEY uq_project_stage (project_id, stage),
    INDEX idx_project_id (project_id),
    INDEX idx_stage (stage)
);

CREATE TABLE transactions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT NOT NULL,
    type ENUM('disbursement', 'liquidation', 'roa', 'procurement', 'project_details') NOT NULL,
    amount DECIMAL(15, 2) NOT NULL,
    reference_no VARCHAR(100) NOT NULL,
    status ENUM('pending', 'reviewed', 'recorded', 'returned') DEFAULT 'pending',
    document_path VARCHAR(255) NULL,
    reviewed_by INT NULL,
    recorded_by INT NULL,
    remarks TEXT,
    deficiency_reason TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
    FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_project_id (project_id),
    INDEX idx_status (status),
    INDEX idx_type (type),
    INDEX idx_created_at (created_at),
    INDEX idx_reviewed_by (reviewed_by),
    INDEX idx_recorded_by (recorded_by)
);

CREATE TABLE reports (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    month TINYINT NOT NULL,
    year YEAR NOT NULL,
    status ENUM('pending', 'reviewed', 'returned', 'recorded') DEFAULT 'pending',
    form_data LONGTEXT NULL,
    session_minutes_path VARCHAR(255) NULL,
    attendance_records_path VARCHAR(255) NULL,
    post_activity_reports_path VARCHAR(255) NULL,
    financial_reports_path VARCHAR(255) NULL,
    remarks TEXT NULL,
    submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_id (user_id),
    INDEX idx_year_month (year, month),
    INDEX idx_status (status),
    INDEX idx_submitted_at (submitted_at)
);

CREATE TABLE certifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    transaction_id INT NOT NULL,
    type ENUM('skcc', 'review', 'recording') NOT NULL,
    account_number VARCHAR(100) NULL,
    check_number VARCHAR(100) NULL,
    cert_date DATE NULL,
    payee VARCHAR(255) NULL,
    amount DECIMAL(15, 2) NULL,
    purpose TEXT NULL,
    review_barangay_name VARCHAR(100) NULL,
    reference_document_no VARCHAR(100) NULL,
    project_activity VARCHAR(255) NULL,
    issue_place VARCHAR(150) NULL,
    date_of_transaction DATE NULL,
    date_reviewed DATE NULL,
    review_status VARCHAR(32) NULL,
    recording_barangay_name VARCHAR(100) NULL,
    registry_control_no VARCHAR(100) NULL,
    entry_no VARCHAR(100) NULL,
    date_recorded DATE NULL,
    compliance_status VARCHAR(100) NULL,
    issued_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (transaction_id) REFERENCES transactions(id) ON DELETE CASCADE,
    FOREIGN KEY (issued_by) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_transaction_id (transaction_id),
    INDEX idx_issued_by (issued_by),
    INDEX idx_type (type)
);

CREATE TABLE feedback (
    id INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT NULL,
    barangay_name VARCHAR(100) NULL,
    user_name VARCHAR(100) NOT NULL,
    contact_info VARCHAR(100) NULL,
    message TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    read_at TIMESTAMP NULL,
    FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
    INDEX idx_project_id (project_id),
    INDEX idx_barangay_name (barangay_name),
    INDEX idx_read_at (read_at),
    INDEX idx_created_at (created_at)
);

CREATE TABLE barangay_profiles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    barangay_name VARCHAR(100) NOT NULL UNIQUE,
    image_path VARCHAR(255) NULL,
    tagline VARCHAR(255) NULL,
    description TEXT NULL,
    community_benefits TEXT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_barangay_name (barangay_name)
);

CREATE TABLE sk_council_profiles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    barangay_name VARCHAR(100) NOT NULL UNIQUE,
    image_path VARCHAR(255) NOT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

CREATE TABLE lydo_annual_records (
    id INT AUTO_INCREMENT PRIMARY KEY,
    year SMALLINT NOT NULL,
    barangay_name VARCHAR(100) NOT NULL,
    resolution_abyip_status VARCHAR(24) NOT NULL DEFAULT '',
    resolution_cbydp_status VARCHAR(24) NOT NULL DEFAULT '',
    cbydp_status VARCHAR(24) NOT NULL DEFAULT '',
    abyip_status VARCHAR(24) NOT NULL DEFAULT '',
    annual_budget_status VARCHAR(24) NOT NULL DEFAULT '',
    annex_b_status VARCHAR(24) NOT NULL DEFAULT '',
    transmittal_status VARCHAR(24) NOT NULL DEFAULT '',
    annex_e_status VARCHAR(24) NOT NULL DEFAULT '',
    remarks TEXT NOT NULL,
    overall_status VARCHAR(24) NOT NULL DEFAULT '',
    updated_by INT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_lydo_annual_year_barangay (year, barangay_name),
    FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE lydo_annual_upload_reviews (
    year SMALLINT NOT NULL,
    barangay_name VARCHAR(100) NOT NULL,
    document_key VARCHAR(32) NOT NULL,
    acknowledged_at INT UNSIGNED NOT NULL,
    PRIMARY KEY (year, barangay_name, document_key)
);

-- Insert default LYDO and SK Federation users
INSERT INTO users (username, password, role, full_name, barangay_name, email) VALUES
('lydo_admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'lydo', 'LYDO OFFICE', NULL, 'lydo_admin@example.com'),
('sk_fed', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'sk_fed', 'SK FEDERATION', NULL, 'sk_fed@example.com');
-- Note: Default password is 'password' for both accounts.
