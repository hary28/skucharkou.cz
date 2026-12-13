CREATE TABLE IF NOT EXISTS recipe_revisions (
	id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
	recipe_id INT UNSIGNED NOT NULL,
	status ENUM('review','approved','rejected') NOT NULL DEFAULT 'review',
	base_hash CHAR(64) CHARACTER SET ascii NOT NULL,
	original MEDIUMTEXT NOT NULL,
	proposal MEDIUMTEXT NOT NULL,
	image_path VARCHAR(255) DEFAULT NULL,
	created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
	decided_at DATETIME DEFAULT NULL,
	decided_by INT UNSIGNED DEFAULT NULL,
	KEY review_queue (status, id),
	KEY recipe_review (recipe_id, status),
	CONSTRAINT revision_recipe FOREIGN KEY (recipe_id) REFERENCES recipes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
