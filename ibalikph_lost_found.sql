											-- Create Database
											CREATE DATABASE IF NOT EXISTS ibalikph_lost_found;
											USE ibalikph_lost_found;

											CREATE TABLE users (
												id INT PRIMARY KEY AUTO_INCREMENT,
												username VARCHAR(100) UNIQUE NOT NULL,
												email VARCHAR(100) UNIQUE NOT NULL,
												password VARCHAR(255) NOT NULL,
												role ENUM('user', 'admin') DEFAULT 'user',
												status ENUM('active', 'inactive') DEFAULT 'active',
												created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
												updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
											);

											CREATE TABLE items (
												id INT PRIMARY KEY AUTO_INCREMENT,
												user_id INT NOT NULL,
												item_name VARCHAR(100) NOT NULL,
												description TEXT NOT NULL,
												category VARCHAR(50) NOT NULL,
												item_type ENUM('lost', 'found') NOT NULL,
												date_submitted DATE NOT NULL,
												date_lost_or_found DATE NOT NULL,
												location VARCHAR(255) NOT NULL,
												status ENUM('pending', 'approved', 'claimed', 'rejected') DEFAULT 'pending',
												image_path VARCHAR(255),
												claim_details TEXT,
												claim_location VARCHAR(255),
												claim_schedule VARCHAR(255),
												created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
												updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
SHOW COLUMNS FROM items;
												FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,

												INDEX idx_status (status),
												INDEX idx_item_type (item_type),
												INDEX idx_date_lost_or_found (date_lost_or_found)
											);


											CREATE TABLE claims (
												id INT PRIMARY KEY AUTO_INCREMENT,
												item_id INT NOT NULL,
												claimer_id INT NOT NULL,
												claim_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
												claim_status ENUM('pending', 'approved', 'rejected', 'completed') DEFAULT 'pending',
												claim_proof TEXT,
												created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

												FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE,
												FOREIGN KEY (claimer_id) REFERENCES users(id) ON DELETE CASCADE
											);
											ALTER TABLE claims 
											MODIFY claim_status ENUM('pending','active','resolved','rejected') DEFAULT 'pending';

											ALTER TABLE claims
											ADD claim_message TEXT AFTER claimer_id,
											ADD updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;

											CREATE TABLE announcements (
												id INT PRIMARY KEY AUTO_INCREMENT,
												admin_id INT NOT NULL,
												title VARCHAR(255) NOT NULL,
												content TEXT NOT NULL,
												status ENUM('active', 'inactive') DEFAULT 'active',
												created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
												updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

												FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE CASCADE
											);

											CREATE TABLE notifications (
												id INT PRIMARY KEY AUTO_INCREMENT,
												user_id INT NOT NULL,
												item_id INT NULL,
												type VARCHAR(50) NOT NULL,
												message TEXT NOT NULL,
												is_read BOOLEAN DEFAULT FALSE,
												created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

												FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
												FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE,

												INDEX idx_user_read (user_id, is_read)
											);

											CREATE TABLE activity_logs (
												id INT PRIMARY KEY AUTO_INCREMENT,
												user_id INT NULL,
												action VARCHAR(100) NOT NULL,
												item_id INT NULL,
												details TEXT,
												created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

												FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
												FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE SET NULL,

												INDEX idx_created_at (created_at)
											);

												ALTER TABLE items MODIFY status VARCHAR(20) NOT NULL DEFAULT 'found';
												
												
												-- See all unique status values in items table
											SELECT DISTINCT status FROM items;

											-- See all unique status values in claims table
											SELECT DISTINCT status FROM claims;

											-- See all unique status values in users table
											SELECT DISTINCT status FROM users;

											-- Fix items status
											UPDATE items SET status = LOWER(TRIM(status));
											ALTER TABLE items MODIFY status VARCHAR(20) NOT NULL DEFAULT 'found';

											-- Fix claims status
											UPDATE claims SET status = LOWER(TRIM(status));
											ALTER TABLE claims MODIFY status VARCHAR(20) NOT NULL DEFAULT 'pending';

											-- Fix users status (if needed)
											UPDATE users SET status = LOWER(TRIM(status));
											ALTER TABLE users MODIFY status VARCHAR(20) NOT NULL DEFAULT 'active';


											SELECT DISTINCT CONCAT('"', status, '"') as status_value, COUNT(*) FROM items GROUP BY status;

											SELECT DISTINCT CONCAT('"', status, '"') as status_value, COUNT(*) FROM claims GROUP BY status;

											SELECT DISTINCT CONCAT('"', status, '"') as status_value, COUNT(*) FROM users GROUP BY status;

											SHOW COLUMNS FROM items LIKE 'status';

											SHOW COLUMNS FROM items;

											SELECT status, COUNT(*) FROM items GROUP BY status;

											SHOW COLUMNS FROM items LIKE '%status%';

											SELECT COUNT(*) FROM items WHERE LOWER(TRIM(status)) = 'found';

											SELECT status, COUNT(*) FROM claims GROUP BY status;
											SELECT COUNT(*) FROM claims WHERE LOWER(TRIM(status)) = 'pending';

											SELECT status, COUNT(*) FROM users GROUP BY status;
											SELECT COUNT(*) FROM users WHERE LOWER(TRIM(status)) = 'active';CREATE TABLE complaint (
    ComplainID INT NOT NULL AUTO_INCREMENT,
    IncidentDate DATE NOT NULL,
    CaseType VARCHAR(50) NOT NULL,
    Status VARCHAR(50) NOT NULL,
    Description TEXT NOT NULL,
ALTER TABLE items 
ADD COLUMN appearance_details TEXT NULL AFTER description;
    ResidentID INT NOT NULL,
    UserID INT NOT NULL,

    PRIMARY KEY (ComplainID),

    CONSTRAINT FK_Resident_TO_Complaint
        FOREIGN KEY (ResidentID)
        REFERENCES resident(ResidentID)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    CONSTRAINT FK_Staff_User_TO_Complaint
        FOREIGN KEY (UserID)
        REFERENCES staff_user(UserID)
        ON DELETE RESTRICT
        ON UPDATE CASCADE
);
CREATE TABLE cases (
    id INT AUTO_INCREMENT PRIMARY KEY,
    complainant VARCHAR(100),
    respondent VARCHAR(100),
    description TEXT,
    status VARCHAR(50),
    date_filed DATE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE residents (
    id INT AUTO_INCREMENT PRIMARY KEY,
    fullname VARCHAR(100),
    address TEXT,
    birthdate DATE,
    contact VARCHAR(20),
    image_path VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE residents (
    id INT AUTO_INCREMENT PRIMARY KEY,
    fullname VARCHAR(100),
    address TEXT,
    birthdate DATE,
    contact VARCHAR(20),
    image_path VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 1. See the exact columns in your items table
DESCRIBE items;

-- 2. See a sample of actual data to understand the status/item_type values
SELECT id, item_name, item_type, status FROM items LIMIT 20;

-- 3. See your notifications table structure (if it exists)
DESCRIBE notifications;