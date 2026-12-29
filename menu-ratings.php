<?php

header("Content-Type: application/json; charset=utf-8");
session_start();

include "db.php";

function respond(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body);
    exit;
}

function getAuthenticatedUserId(): ?int
{
    if (!isset($_SESSION["user_id"], $_SESSION["username"])) {
        return null;
    }

    $host = getenv("DB_HOST") ?: "localhost";
    $user = getenv("DB_USER") ?: "root";
    $password = getenv("DB_PASSWORD") ?: "";
    $database = getenv("DB_USER_NAME") ?: "test";
    $authConnection = mysqli_connect($host, $user, $password, $database);
    mysqli_set_charset($authConnection, "utf8mb4");

    $stmt = mysqli_prepare($authConnection, "SELECT id FROM `user` WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, "i", $_SESSION["user_id"]);
    mysqli_stmt_execute($stmt);
    $user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_close($authConnection);

    if (!$user) {
        return null;
    }

    return (int)$_SESSION["user_id"];
}

try {
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS `menu_ratings` (
        `item_id` VARCHAR(100) NOT NULL,
        `item_name` VARCHAR(150) NOT NULL,
        `user_id` BIGINT UNSIGNED NOT NULL,
        `rating` TINYINT UNSIGNED NOT NULL,
        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`item_id`, `user_id`),
        KEY `idx_menu_ratings_item` (`item_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $userId = getAuthenticatedUserId();
    if ($_SERVER["REQUEST_METHOD"] === "GET") {
        $ratingsResult = mysqli_query($conn, "SELECT item_id, item_name, ROUND(AVG(rating), 2) AS average, COUNT(*) AS rating_count
            FROM `menu_ratings` GROUP BY item_id, item_name");
        $ratings = [];
        while ($row = mysqli_fetch_assoc($ratingsResult)) {
            $ratings[$row["item_id"]] = [
                "name" => $row["item_name"],
                "average" => (float)$row["average"],
                "count" => (int)$row["rating_count"]
            ];
        }

        $userRatings = [];
        if ($userId !== null) {
            $stmt = mysqli_prepare($conn, "SELECT item_id, rating FROM `menu_ratings` WHERE user_id = ?");
            mysqli_stmt_bind_param($stmt, "i", $userId);
            mysqli_stmt_execute($stmt);
            $userRatingsResult = mysqli_stmt_get_result($stmt);
            while ($row = mysqli_fetch_assoc($userRatingsResult)) {
                $userRatings[$row["item_id"]] = (int)$row["rating"];
            }
        }

        respond(200, ["success" => true, "ratings" => $ratings, "user_ratings" => $userRatings]);
    }

    if ($_SERVER["REQUEST_METHOD"] !== "POST") {
        header("Allow: GET, POST");
        respond(405, ["success" => false, "message" => "Use GET to read ratings or POST to submit a rating"]);
    }

    if ($userId === null) {
        respond(401, ["success" => false, "message" => "Please log in before rating a menu item"]);
    }

    $data = json_decode(file_get_contents("php://input"), true);
    if (!is_array($data)) {
        respond(400, ["success" => false, "message" => "Invalid rating request"]);
    }

    $itemId = trim((string)($data["item_id"] ?? ""));
    $itemName = trim((string)($data["item_name"] ?? ""));
    $rating = filter_var($data["rating"] ?? null, FILTER_VALIDATE_INT);
    if (
        $itemId === "" || strlen($itemId) > 100 || preg_match("/[\x00-\x1F]/", $itemId) ||
        $itemName === "" || strlen($itemName) > 150 ||
        $rating === false || $rating < 1 || $rating > 5
    ) {
        respond(400, ["success" => false, "message" => "Choose a menu item and a rating from 1 to 5 stars"]);
    }

    $stmt = mysqli_prepare($conn, "INSERT INTO `menu_ratings` (item_id, item_name, user_id, rating)
        VALUES (?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE item_name = VALUES(item_name), rating = VALUES(rating), updated_at = CURRENT_TIMESTAMP");
    mysqli_stmt_bind_param($stmt, "ssii", $itemId, $itemName, $userId, $rating);
    mysqli_stmt_execute($stmt);

    respond(200, ["success" => true, "message" => "Your rating has been saved"]);
} catch (Throwable $error) {
    error_log("Menu ratings request failed: " . $error->getMessage());
    respond(500, ["success" => false, "message" => "Unable to load or save menu ratings right now"]);
}

?>
