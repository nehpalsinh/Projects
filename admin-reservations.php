<?php

header('Content-Type: application/json');

session_start();
if (!isset($_SESSION["admin_id"])) {
    http_response_code(401);
    echo json_encode(["success" => false, "message" => "Admin login required"]);
    exit;
}

$databaseOverride = getenv('DB_RESERVATION_NAME') ?: 'test';
include 'db.php';

function respond(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload);
    exit;
}

try {
    $statusColumn = mysqli_query($conn, "SHOW COLUMNS FROM `reservations` LIKE 'status'");
    if (mysqli_num_rows($statusColumn) === 0) {
        mysqli_query($conn, "ALTER TABLE `reservations` ADD COLUMN `status` VARCHAR(20) NOT NULL DEFAULT 'pending'");
    }
    $reservationDateColumn = mysqli_query($conn, "SHOW COLUMNS FROM `reservations` LIKE 'reservation_date'");
    if (mysqli_num_rows($reservationDateColumn) === 0) {
        mysqli_query($conn, "ALTER TABLE `reservations` ADD COLUMN `reservation_date` DATE NULL AFTER `members`");
    }
    $result = mysqli_query($conn, "SELECT `name`, `email`, `phone`, `members`, `reservation_date`, `time`, `type`, `requests`, `status`, `created_at`
        FROM `reservations`
        WHERE `reservation_date` IS NOT NULL
            AND TIMESTAMP(`reservation_date`, `time`) > CURRENT_TIMESTAMP
        ORDER BY `reservation_date`, `time`
        LIMIT 20");

    $rows = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }

    respond(200, [
        'success' => true,
        'reservations' => $rows,
        'message' => 'Reservations loaded successfully'
    ]);
} catch (Throwable $error) {
    error_log('Admin reservation fetch failed: ' . $error->getMessage());
    respond(500, [
        'success' => false,
        'message' => 'Unable to load reservations right now',
        'reservations' => []
    ]);
}
