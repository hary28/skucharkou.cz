CREATE TABLE IF NOT EXISTS mcp_clients (
	id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
	auth_method VARCHAR(24) NOT NULL,
	secret_hash CHAR(64) CHARACTER SET ascii NULL,
	created_at INT UNSIGNED NOT NULL,
	source_hash CHAR(64) CHARACTER SET ascii NOT NULL,
	KEY registration_limit (source_hash, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS mcp_grants (
	id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
	client_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
	user_id INT UNSIGNED NOT NULL,
	session_version INT UNSIGNED NOT NULL,
	scope VARCHAR(64) NOT NULL,
	challenge CHAR(43) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
	code_hash CHAR(64) CHARACTER SET ascii UNIQUE,
	access_hash CHAR(64) CHARACTER SET ascii UNIQUE,
	refresh_hash CHAR(64) CHARACTER SET ascii UNIQUE,
	access_until INT UNSIGNED NOT NULL DEFAULT 0,
	expires INT UNSIGNED NOT NULL,
	KEY (expires),
	FOREIGN KEY (client_id) REFERENCES mcp_clients(id) ON DELETE CASCADE,
	FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS mcp_used_refresh (
	token_hash CHAR(64) CHARACTER SET ascii PRIMARY KEY,
	grant_id INT UNSIGNED NOT NULL,
	FOREIGN KEY (grant_id) REFERENCES mcp_grants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
