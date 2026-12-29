<?php

if (PHP_SAPI !== "cli") {
    http_response_code(404);
    exit;
}

if ($argc !== 1) {
    fwrite(STDERR, "This command does not accept credentials as command-line arguments. Set ADMIN_USERNAME and ADMIN_PASSWORD environment variables first.\n");
    exit(1);
}

$username = trim((string)getenv("ADMIN_USERNAME"));
$password = (string)getenv("ADMIN_PASSWORD");
if ($username === "" || strlen($username) > 100 || strlen($password) < 12) {
    fwrite(STDERR, "Set ADMIN_USERNAME (1-100 characters) and ADMIN_PASSWORD (at least 12 characters) before running this command.\n");
    exit(1);
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$connection = mysqli_connect(
    getenv("DB_HOST") ?: "localhost",
    getenv("DB_USER") ?: "root",
    getenv("DB_PASSWORD") ?: "",
    getenv("DB_ADMIN_NAME") ?: (getenv("DB_USER_NAME") ?: "test")
);
mysqli_set_charset($connection, "utf8mb4");
mysqli_query($connection, "CREATE TABLE IF NOT EXISTS `admin_users` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `username` VARCHAR(100) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_admin_users_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$count = mysqli_fetch_assoc(mysqli_query($connection, "SELECT COUNT(*) AS total FROM `admin_users`"));
if ((int)$count["total"] > 0) {
    fwrite(STDERR, "An admin account already exists. Ask the database administrator to manage admin accounts.\n");
    exit(1);
}

$passwordHash = password_hash($password, PASSWORD_DEFAULT);
$stmt = mysqli_prepare($connection, "INSERT INTO `admin_users` (username, password_hash) VALUES (?, ?)");
mysqli_stmt_bind_param($stmt, "ss", $username, $passwordHash);
mysqli_stmt_execute($stmt);
mysqli_close($connection);
fwrite(STDOUT, "Admin account created. Remove the password from your shell history if needed.\n");

?>
