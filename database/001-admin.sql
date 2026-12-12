CREATE TABLE IF NOT EXISTS admin_users (
	id INT UNSIGNED NOT NULL AUTO_INCREMENT,
	name VARCHAR(120) NOT NULL,
	email VARCHAR(254) COLLATE utf8mb4_bin NOT NULL,
	password_hash VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
	is_active TINYINT UNSIGNED NOT NULL DEFAULT 1,
	session_version INT UNSIGNED NOT NULL DEFAULT 1,
	PRIMARY KEY (id),
	UNIQUE KEY admin_users_email_unique (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS admin_login_limits (
	limit_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
	attempts SMALLINT UNSIGNED NOT NULL,
	expires_at BIGINT UNSIGNED NOT NULL,
	PRIMARY KEY (limit_key),
	KEY admin_login_limits_expires_at (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
