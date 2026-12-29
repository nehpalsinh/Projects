<?php

header("Content-Type: application/json");

session_start();
$databaseOverride = getenv("DB_RESERVATION_NAME") ?: "test";
include "db.php";

function respond(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body);
    exit;
}

function ensureReservationSchema(mysqli $connection): void
{
    mysqli_query($connection, "CREATE TABLE IF NOT EXISTS `reservations` (
        `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        `user_id` BIGINT UNSIGNED NULL,
        `name` VARCHAR(150) NOT NULL,
        `email` VARCHAR(254) NOT NULL,
        `phone` VARCHAR(10) NOT NULL,
        `members` INT UNSIGNED NOT NULL,
        `reservation_date` DATE NULL,
        `time` TIME NOT NULL,
        `type` VARCHAR(30) NOT NULL,
        `requests` VARCHAR(1000) NULL,
        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `status` VARCHAR(20) NOT NULL DEFAULT 'pending',
        PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    foreach ([
        "user_id" => "BIGINT UNSIGNED NULL AFTER `id`",
        "reservation_date" => "DATE NULL AFTER `members`",
        "status" => "VARCHAR(20) NOT NULL DEFAULT 'pending'"
    ] as $column => $definition) {
        $columnResult = mysqli_query($connection, "SHOW COLUMNS FROM `reservations` LIKE '{$column}'");
        if (mysqli_num_rows($columnResult) === 0) {
            mysqli_query($connection, "ALTER TABLE `reservations` ADD COLUMN `{$column}` {$definition}");
        }
    }
}

try {
    ensureReservationSchema($conn);
} catch (Throwable $error) {
    error_log("Reservation table setup failed: " . $error->getMessage());
    respond(500, ["success" => false, "message" => "Unable to prepare reservation records"]);
}

if ($_SERVER["REQUEST_METHOD"] === "GET") {
    if (!isset($_SESSION["user_id"])) {
        respond(401, ["success" => false, "message" => "Sign in to view your reservations"]);
    }

    $userConnection = null;
    try {
        $userDatabase = getenv("DB_USER_NAME") ?: "test";
        $userConnection = mysqli_connect(
            getenv("DB_HOST") ?: "localhost",
            getenv("DB_USER") ?: "root",
            getenv("DB_PASSWORD") ?: "",
            $userDatabase
        );
        mysqli_set_charset($userConnection, "utf8mb4");
        $userStmt = mysqli_prepare($userConnection, "SELECT email FROM `user` WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($userStmt, "i", $_SESSION["user_id"]);
        mysqli_stmt_execute($userStmt);
        $user = mysqli_fetch_assoc(mysqli_stmt_get_result($userStmt));
        if (!$user) {
            respond(404, ["success" => false, "message" => "Signed-in account was not found"]);
        }
        mysqli_close($userConnection);
        $userConnection = null;

        $stmt = mysqli_prepare($conn, "SELECT id, name, members, reservation_date, time, type, requests, status
            FROM `reservations`
            WHERE (user_id = ? OR (user_id IS NULL AND email = ?))
                AND status <> 'cancelled'
                AND reservation_date IS NOT NULL
                AND TIMESTAMP(reservation_date, time) > CURRENT_TIMESTAMP
            ORDER BY reservation_date, time");
        mysqli_stmt_bind_param($stmt, "is", $_SESSION["user_id"], $user["email"]);
        mysqli_stmt_execute($stmt);
        respond(200, [
            "success" => true,
            "reservations" => mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC)
        ]);
    } catch (Throwable $error) {
        if ($userConnection instanceof mysqli) {
            mysqli_close($userConnection);
        }
        error_log("Reservation lookup failed: " . $error->getMessage());
        respond(500, ["success" => false, "message" => "Unable to load your active reservations"]);
    }
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    respond(405, ["success" => false, "message" => "Unsupported reservation request"]);
}

$data = json_decode(file_get_contents("php://input"), true);
if (!is_array($data)) {
    respond(400, ["success" => false, "message" => "Invalid reservation request"]);
}

$name = trim((string)($data["name"] ?? ""));
$email = trim((string)($data["email"] ?? ""));
$phone = trim((string)($data["phone"] ?? ""));
$members = filter_var($data["members"] ?? null, FILTER_VALIDATE_INT);
$reservationDate = (string)($data["reservation_date"] ?? "");
$time = (string)($data["time"] ?? "");
$type = (string)($data["type"] ?? "");
$requests = trim((string)($data["requests"] ?? ""));
$parsedReservationDate = DateTimeImmutable::createFromFormat("!Y-m-d", $reservationDate);
$dateErrors = DateTimeImmutable::getLastErrors();
$validReservationDate = $parsedReservationDate !== false
    && $parsedReservationDate->format("Y-m-d") === $reservationDate
    && ($dateErrors === false || ($dateErrors["warning_count"] === 0 && $dateErrors["error_count"] === 0))
    && $reservationDate >= date("Y-m-d");

if (
    $name === "" || strlen($name) > 150 ||
    !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254 ||
    !preg_match("/^[0-9]{10}$/", $phone) ||
    $members === false || $members < 1 || $members > 100 ||
    !$validReservationDate ||
    !preg_match("/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/", $time) ||
    !in_array($type, ["dinner", "birthday", "anniversary", "private", "wedding", "holiday", "other"], true) ||
    strlen($requests) > 1000
) {
    respond(400, ["success" => false, "message" => "Please provide valid reservation details"]);
}

try {
    $userId = isset($_SESSION["user_id"]) ? (int)$_SESSION["user_id"] : null;
    $stmt = mysqli_prepare($conn, "INSERT INTO `reservations`
        (`user_id`, `name`, `email`, `phone`, `members`, `reservation_date`, `time`, `type`, `requests`)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
    mysqli_stmt_bind_param($stmt, "isssissss", $userId, $name, $email, $phone, $members, $reservationDate, $time, $type, $requests);
    mysqli_stmt_execute($stmt);

    respond(201, [
        "success" => true,
        "message" => "Reservation Successful!"
    ]);
} catch (Throwable $error) {
    error_log("Reservation save failed: " . $error->getMessage());
    respond(500, ["success" => false, "message" => "Unable to save your reservation right now"]);
}

?>