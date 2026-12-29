<?php

header("Content-Type: application/json");
session_start();

$databaseOverride = getenv("DB_USER_NAME") ?: "test";
include "db.php";

function respond(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body);
    exit;
}

function removeProfilePhoto(string $filename): void
{
    $path = __DIR__ . DIRECTORY_SEPARATOR . "profile-photos" . DIRECTORY_SEPARATOR . basename($filename);
    if (is_file($path) && !unlink($path)) {
        error_log("Unable to remove unused profile photo: " . basename($filename));
    }
}

$data = $_POST;
if (!$data) {
    $data = json_decode(file_get_contents("php://input"), true);
}
if (!is_array($data)) {
    respond(400, ["success" => false, "message" => "Invalid login request"]);
}

$action = $data["action"] ?? "";

try {
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS `user` (
        `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        `username` VARCHAR(100) NOT NULL,
        `password` VARCHAR(255) NOT NULL,
        `full_name` VARCHAR(150) NOT NULL DEFAULT '',
        `email` VARCHAR(254) NOT NULL DEFAULT '',
        `phone` VARCHAR(30) NOT NULL DEFAULT '',
        `address` VARCHAR(1000) NOT NULL DEFAULT '',
        `profile_photo` VARCHAR(255) NULL,
        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_user_username` (`username`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $columnsResult = mysqli_query($conn, "SHOW COLUMNS FROM `user`");
    $columns = [];
    while ($column = mysqli_fetch_assoc($columnsResult)) {
        $columns[$column["Field"]] = $column;
    }

    $indexesResult = mysqli_query($conn, "SHOW INDEX FROM `user`");
    $hasPrimaryKey = false;
    $hasUniqueUsername = false;
    while ($index = mysqli_fetch_assoc($indexesResult)) {
        if ($index["Key_name"] === "PRIMARY") {
            $hasPrimaryKey = true;
        }
        if ($index["Column_name"] === "username" && (int)$index["Non_unique"] === 0) {
            $hasUniqueUsername = true;
        }
    }

    $alterations = [];
    if (!isset($columns["id"])) {
        if ($hasPrimaryKey) {
            $alterations[] = "DROP PRIMARY KEY";
        }
        $alterations[] = "ADD COLUMN `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST";
    }
    if (($columns["username"]["Type"] ?? "") !== "varchar(100)") {
        $alterations[] = "MODIFY `username` VARCHAR(100) NOT NULL";
    }
    if (($columns["password"]["Type"] ?? "") !== "varchar(255)") {
        $alterations[] = "MODIFY `password` VARCHAR(255) NOT NULL";
    }
    if (!isset($columns["full_name"])) {
        $alterations[] = "ADD COLUMN `full_name` VARCHAR(150) NOT NULL DEFAULT ''";
    }
    if (!isset($columns["phone"])) {
        $alterations[] = "ADD COLUMN `phone` VARCHAR(30) NOT NULL DEFAULT ''";
    }
    if (!isset($columns["email"])) {
        $alterations[] = "ADD COLUMN `email` VARCHAR(254) NOT NULL DEFAULT ''";
    }
    if (!isset($columns["address"])) {
        $alterations[] = "ADD COLUMN `address` VARCHAR(1000) NOT NULL DEFAULT ''";
    }
    if (!isset($columns["profile_photo"])) {
        $alterations[] = "ADD COLUMN `profile_photo` VARCHAR(255) NULL";
    }
    if ($alterations) {
        mysqli_query($conn, "ALTER TABLE `user` " . implode(", ", $alterations));
    }
    if (!$hasUniqueUsername) {
        mysqli_query($conn, "ALTER TABLE `user` ADD UNIQUE KEY `uq_user_username` (`username`)");
    }

} catch (Throwable $error) {
    error_log("User table setup failed: " . $error->getMessage());
    respond(500, ["success" => false, "message" => "Unable to prepare the user login tables"]);
}

if ($action === "status") {
    if (isset($_SESSION["user_id"])) {
        $stmt = mysqli_prepare($conn, "SELECT id, username, full_name, phone, address, profile_photo FROM `user` WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, "i", $_SESSION["user_id"]);
        mysqli_stmt_execute($stmt);
        $user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    } else {
        $user = null;
    }

    if ($user) {
        respond(200, [
            "success" => true,
            "logged_in" => true,
            "username" => $user["username"],
            "user" => [
                "id" => (int)$user["id"],
                "username" => $user["username"],
                "full_name" => $user["full_name"],
                "phone" => $user["phone"],
                "address" => $user["address"],
                "profile_photo" => $user["profile_photo"]
            ],
            "message" => "Login Successful"
        ]);
    }

    unset($_SESSION["user_id"], $_SESSION["username"]);
    respond(200, ["success" => true, "logged_in" => false]);
}

if ($action === "logout") {
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $cookie = session_get_cookie_params();
        setcookie(session_name(), "", time() - 42000, $cookie["path"], $cookie["domain"], $cookie["secure"], $cookie["httponly"]);
    }
    session_destroy();
    respond(200, ["success" => true, "logged_in" => false, "message" => "Logged out successfully"]);
}

if ($action === "signup") {
    $username = trim((string)($data["username"] ?? ""));
    $password = (string)($data["password"] ?? "");
    $fullName = trim((string)($data["full_name"] ?? ""));
    $email = trim((string)($data["email"] ?? ""));
    $phone = trim((string)($data["phone"] ?? ""));
    $address = trim((string)($data["address"] ?? ""));
    if (
        $username === "" || strlen($username) > 100 ||
        $password === "" || strlen($password) > 4096 ||
        $fullName === "" || strlen($fullName) > 150 ||
        !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254 ||
        !preg_match("/^[0-9+() -]{7,30}$/", $phone) ||
        $address === "" || strlen($address) > 1000
    ) {
        respond(400, ["success" => false, "message" => "Enter a valid ID, password, full name, phone number, and address"]);
    }

    try {
        $profilePhoto = null;
        if (isset($_FILES["profile_photo"]) && $_FILES["profile_photo"]["error"] !== UPLOAD_ERR_NO_FILE) {
            if ($_FILES["profile_photo"]["error"] !== UPLOAD_ERR_OK || $_FILES["profile_photo"]["size"] > 3 * 1024 * 1024) {
                respond(400, ["success" => false, "message" => "Profile photo must be a valid image no larger than 3 MB"]);
            }

            $imageInfo = getimagesize($_FILES["profile_photo"]["tmp_name"]);
            $extensionByMime = [
                "image/jpeg" => "jpg",
                "image/png" => "png",
                "image/webp" => "webp"
            ];
            $mimeType = $imageInfo["mime"] ?? "";
            if (!$imageInfo || !isset($extensionByMime[$mimeType])) {
                respond(400, ["success" => false, "message" => "Choose a JPG, PNG, or WEBP profile photo"]);
            }

            $photoDirectory = __DIR__ . DIRECTORY_SEPARATOR . "profile-photos";
            if (!is_dir($photoDirectory) && !mkdir($photoDirectory, 0755, true) && !is_dir($photoDirectory)) {
                throw new RuntimeException("Unable to create profile photo directory");
            }
            $profilePhoto = bin2hex(random_bytes(16)) . "." . $extensionByMime[$mimeType];
            if (!move_uploaded_file($_FILES["profile_photo"]["tmp_name"], $photoDirectory . DIRECTORY_SEPARATOR . $profilePhoto)) {
                throw new RuntimeException("Unable to store profile photo");
            }
        }

        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
        $stmt = mysqli_prepare($conn, "INSERT INTO `user` (username, password, full_name, email, phone, address, profile_photo)
            VALUES (?, ?, ?, ?, ?, ?, ?)");
        mysqli_stmt_bind_param($stmt, "sssssss", $username, $hashedPassword, $fullName, $email, $phone, $address, $profilePhoto);
        mysqli_stmt_execute($stmt);
        respond(201, ["success" => true, "message" => "Account created successfully. Please login."]);
    } catch (mysqli_sql_exception $error) {
        if (isset($profilePhoto) && $profilePhoto !== null) {
            removeProfilePhoto($profilePhoto);
        }
        if ((int)$error->getCode() === 1062) {
            respond(409, ["success" => false, "message" => "This ID is already registered"]);
        }
        error_log("Account creation failed: " . $error->getMessage());
        respond(500, ["success" => false, "message" => "Unable to create the account right now"]);
    } catch (Throwable $error) {
        if (isset($profilePhoto) && $profilePhoto !== null) {
            removeProfilePhoto($profilePhoto);
        }
        error_log("Account creation failed: " . $error->getMessage());
        respond(500, ["success" => false, "message" => "Unable to create the account right now"]);
    }
}

if ($action === "orders") {
    if (!isset($_SESSION["user_id"])) {
        respond(401, ["success" => false, "message" => "Please log in to view your orders"]);
    }

    $userStmt = mysqli_prepare($conn, "SELECT email FROM `user` WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($userStmt, "i", $_SESSION["user_id"]);
    mysqli_stmt_execute($userStmt);
    $account = mysqli_fetch_assoc(mysqli_stmt_get_result($userStmt));
    if (!$account) {
        respond(404, ["success" => false, "message" => "User profile was not found"]);
    }

    try {
        $ordersConnection = mysqli_connect(
            getenv("DB_HOST") ?: "localhost",
            getenv("DB_USER") ?: "root",
            getenv("DB_PASSWORD") ?: "",
            getenv("DB_NAME") ?: "restaurant"
        );
        mysqli_set_charset($ordersConnection, "utf8mb4");
        $tableResult = mysqli_query($ordersConnection, "SHOW TABLES LIKE 'orders'");
        if (mysqli_num_rows($tableResult) === 0) {
            mysqli_close($ordersConnection);
            respond(200, ["success" => true, "orders" => []]);
        }
        $userIdColumn = mysqli_query($ordersConnection, "SHOW COLUMNS FROM `orders` LIKE 'user_id'");
        if (mysqli_num_rows($userIdColumn) === 0) {
            mysqli_query($ordersConnection, "ALTER TABLE `orders` ADD COLUMN `user_id` BIGINT UNSIGNED NULL AFTER `id`");
        }

        $stmt = mysqli_prepare($ordersConnection, "SELECT id, total, payment_method, payment_status, order_status, created_at
            FROM `orders`
            WHERE (user_id = ? OR (user_id IS NULL AND email = ?))
                AND order_status <> 'delivered'
            ORDER BY created_at DESC LIMIT 10");
        mysqli_stmt_bind_param($stmt, "is", $_SESSION["user_id"], $account["email"]);
        mysqli_stmt_execute($stmt);
        $orders = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

        $itemsStmt = mysqli_prepare($ordersConnection, "SELECT item_name, quantity
            FROM `order_items` WHERE order_id = ? ORDER BY id");
        foreach ($orders as &$order) {
            $orderId = (int)$order["id"];
            mysqli_stmt_bind_param($itemsStmt, "i", $orderId);
            mysqli_stmt_execute($itemsStmt);
            $order["items"] = mysqli_fetch_all(mysqli_stmt_get_result($itemsStmt), MYSQLI_ASSOC);
        }
        unset($order);
        mysqli_close($ordersConnection);
        respond(200, ["success" => true, "orders" => $orders]);
    } catch (Throwable $error) {
        if (isset($ordersConnection) && $ordersConnection instanceof mysqli) {
            mysqli_close($ordersConnection);
        }
        error_log("Order tracking lookup failed: " . $error->getMessage());
        respond(500, ["success" => false, "message" => "Unable to load your order tracking right now"]);
    }
}

if ($action === "profile") {
    if (!isset($_SESSION["user_id"])) {
        respond(401, ["success" => false, "message" => "Please log in to view your profile"]);
    }

    $stmt = mysqli_prepare($conn, "SELECT id, username, full_name, email, phone, address FROM `user` WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, "i", $_SESSION["user_id"]);
    mysqli_stmt_execute($stmt);
    $profile = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    if (!$profile) {
        respond(404, ["success" => false, "message" => "User profile was not found"]);
    }
    $profile["id"] = (int)$profile["id"];
    respond(200, ["success" => true, "user" => $profile]);
}

if ($action === "update_profile") {
    if (!isset($_SESSION["user_id"])) {
        respond(401, ["success" => false, "message" => "Please log in to update your profile"]);
    }

    $fullName = trim((string)($data["full_name"] ?? ""));
    $phone = trim((string)($data["phone"] ?? ""));
    $address = trim((string)($data["address"] ?? ""));
    if (
        $fullName === "" || strlen($fullName) > 150 ||
        !preg_match("/^[0-9+() -]{7,30}$/", $phone) ||
        $address === "" || strlen($address) > 1000
    ) {
        respond(400, ["success" => false, "message" => "Enter a valid full name, phone number, and address"]);
    }

    $photoToRemove = null;
    try {
        $newPhoto = null;
        if (isset($_FILES["profile_photo"]) && $_FILES["profile_photo"]["error"] !== UPLOAD_ERR_NO_FILE) {
            if ($_FILES["profile_photo"]["error"] !== UPLOAD_ERR_OK || $_FILES["profile_photo"]["size"] > 3 * 1024 * 1024) {
                respond(400, ["success" => false, "message" => "Profile photo must be a valid image no larger than 3 MB"]);
            }

            $imageInfo = getimagesize($_FILES["profile_photo"]["tmp_name"]);
            $extensionByMime = [
                "image/jpeg" => "jpg",
                "image/png" => "png",
                "image/webp" => "webp"
            ];
            $mimeType = $imageInfo["mime"] ?? "";
            if (!$imageInfo || !isset($extensionByMime[$mimeType])) {
                respond(400, ["success" => false, "message" => "Choose a JPG, PNG, or WEBP profile photo"]);
            }

            $photoDirectory = __DIR__ . DIRECTORY_SEPARATOR . "profile-photos";
            if (!is_dir($photoDirectory) && !mkdir($photoDirectory, 0755, true) && !is_dir($photoDirectory)) {
                throw new RuntimeException("Unable to create profile photo directory");
            }
            $newPhoto = bin2hex(random_bytes(16)) . "." . $extensionByMime[$mimeType];
            if (!move_uploaded_file($_FILES["profile_photo"]["tmp_name"], $photoDirectory . DIRECTORY_SEPARATOR . $newPhoto)) {
                throw new RuntimeException("Unable to store profile photo");
            }
        }

        $stmt = mysqli_prepare($conn, "SELECT profile_photo FROM `user` WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, "i", $_SESSION["user_id"]);
        mysqli_stmt_execute($stmt);
        $currentUser = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        if (!$currentUser) {
            respond(404, ["success" => false, "message" => "User profile was not found"]);
        }
        $photoToRemove = $currentUser["profile_photo"];

        if ($newPhoto !== null) {
            $stmt = mysqli_prepare($conn, "UPDATE `user` SET full_name = ?, phone = ?, address = ?, profile_photo = ? WHERE id = ?");
            mysqli_stmt_bind_param($stmt, "ssssi", $fullName, $phone, $address, $newPhoto, $_SESSION["user_id"]);
        } else {
            $stmt = mysqli_prepare($conn, "UPDATE `user` SET full_name = ?, phone = ?, address = ? WHERE id = ?");
            mysqli_stmt_bind_param($stmt, "sssi", $fullName, $phone, $address, $_SESSION["user_id"]);
        }
        mysqli_stmt_execute($stmt);

        if ($newPhoto !== null && $photoToRemove) {
            $oldPhotoPath = __DIR__ . DIRECTORY_SEPARATOR . "profile-photos" . DIRECTORY_SEPARATOR . basename($photoToRemove);
            if (is_file($oldPhotoPath) && !unlink($oldPhotoPath)) {
                error_log("Unable to remove replaced profile photo: " . basename($photoToRemove));
            }
        }
        respond(200, ["success" => true, "message" => "Profile updated successfully"]);
    } catch (Throwable $error) {
        if (isset($newPhoto) && $newPhoto !== null) {
            removeProfilePhoto($newPhoto);
        }
        error_log("Profile update failed: " . $error->getMessage());
        respond(500, ["success" => false, "message" => "Unable to update your profile right now"]);
    }
}

if ($action !== "login") {
    respond(400, ["success" => false, "message" => "Invalid account action"]);
}

$username = trim((string)($data["username"] ?? ""));
$password = (string)($data["password"] ?? "");
if ($username === "" || strlen($username) > 100 || $password === "" || strlen($password) > 4096) {
    respond(400, ["success" => false, "message" => "Enter your ID and password"]);
}

$stmt = mysqli_prepare($conn, "SELECT id, username, password FROM `user` WHERE username = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, "s", $username);
mysqli_stmt_execute($stmt);
$user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
$passwordMatches = $user && password_verify($password, $user["password"]);

if ($user && !$passwordMatches && hash_equals($user["password"], $password)) {
    $passwordMatches = true;
    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
    $update = mysqli_prepare($conn, "UPDATE `user` SET password = ? WHERE id = ?");
    mysqli_stmt_bind_param($update, "si", $hashedPassword, $user["id"]);
    mysqli_stmt_execute($update);
}

if (!$passwordMatches) {
    respond(401, ["success" => false, "message" => "Invalid ID or password"]);
}

session_regenerate_id(true);
$_SESSION["user_id"] = (int)$user["id"];
$_SESSION["username"] = $user["username"];

respond(200, [
    "success" => true,
    "logged_in" => true,
    "username" => $user["username"],
    "message" => "Login Successful"
]);

?>
