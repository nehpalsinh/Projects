<?php

header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store, private");
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
require_once __DIR__ . DIRECTORY_SEPARATOR . "order-records.php";

$secureCookie = !empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off";
session_name("GOLDEN_SPOON_ADMIN");
session_set_cookie_params([
    "httponly" => true,
    "secure" => $secureCookie,
    "samesite" => "Strict"
]);
session_start();

function respond(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload);
    exit;
}

function connectDatabase(string $database): mysqli
{
    $connection = mysqli_connect(
        getenv("DB_HOST") ?: "localhost",
        getenv("DB_USER") ?: "root",
        getenv("DB_PASSWORD") ?: "",
        $database
    );
    mysqli_set_charset($connection, "utf8mb4");
    return $connection;
}

function requireAdmin(): void
{
    if (!isset($_SESSION["admin_id"])) {
        respond(401, ["success" => false, "message" => "Admin login required"]);
    }
}

function requireCsrf(): void
{
    $token = $_SERVER["HTTP_X_CSRF_TOKEN"] ?? "";
    if (!isset($_SESSION["admin_csrf"]) || !hash_equals($_SESSION["admin_csrf"], $token)) {
        respond(403, ["success" => false, "message" => "Invalid request token. Refresh the admin page and try again."]);
    }
}

function readRequest(): array
{
    $request = json_decode(file_get_contents("php://input"), true);
    return is_array($request) ? $request : [];
}

$action = $_GET["action"] ?? "";
$adminDatabase = getenv("DB_ADMIN_NAME") ?: (getenv("DB_USER_NAME") ?: "test");
$adminConnection = null;
$dataConnection = null;
$recordsConnection = null;

try {
    $adminConnection = connectDatabase($adminDatabase);
    mysqli_query($adminConnection, "CREATE TABLE IF NOT EXISTS `admin_users` (
        `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        `username` VARCHAR(100) NOT NULL,
        `password_hash` VARCHAR(255) NOT NULL,
        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_admin_users_username` (`username`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    if ($action === "login" && $_SERVER["REQUEST_METHOD"] === "POST") {
        $request = readRequest();
        $username = trim((string)($request["username"] ?? ""));
        $password = (string)($request["password"] ?? "");
        if ($username === "" || $password === "" || strlen($username) > 100) {
            respond(400, ["success" => false, "message" => "Enter a valid admin username and password"]);
        }

        $stmt = mysqli_prepare($adminConnection, "SELECT id, username, password_hash FROM `admin_users` WHERE username = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, "s", $username);
        mysqli_stmt_execute($stmt);
        $admin = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        if (!$admin) {
            $adminCount = mysqli_fetch_assoc(mysqli_query($adminConnection, "SELECT COUNT(*) AS total FROM `admin_users`"));
            if ((int)$adminCount["total"] === 0) {
                respond(503, ["success" => false, "message" => "No admin account is configured. Ask the site administrator to create one using the XAMPP PHP CLI."]);
            }
        }
        if (!$admin || !password_verify($password, $admin["password_hash"])) {
            respond(401, ["success" => false, "message" => "Invalid admin username or password"]);
        }

        session_regenerate_id(true);
        $_SESSION["admin_id"] = (int)$admin["id"];
        $_SESSION["admin_username"] = $admin["username"];
        $_SESSION["admin_csrf"] = bin2hex(random_bytes(32));
        respond(200, ["success" => true, "username" => $admin["username"], "csrf_token" => $_SESSION["admin_csrf"]]);
    }

    if ($action === "logout" && $_SERVER["REQUEST_METHOD"] === "POST") {
        requireAdmin();
        requireCsrf();
        $_SESSION = [];
        if (ini_get("session.use_cookies")) {
            $cookie = session_get_cookie_params();
            setcookie(session_name(), "", time() - 42000, $cookie["path"], $cookie["domain"], $cookie["secure"], $cookie["httponly"]);
        }
        session_destroy();
        respond(200, ["success" => true]);
    }

    if ($action === "status" && $_SERVER["REQUEST_METHOD"] === "GET") {
        if (!isset($_SESSION["admin_id"])) {
            respond(401, ["success" => false, "message" => "Admin login required"]);
        }
        respond(200, [
            "success" => true,
            "username" => $_SESSION["admin_username"],
            "csrf_token" => $_SESSION["admin_csrf"]
        ]);
    }

    requireAdmin();
    $dataConnection = connectDatabase(getenv("DB_NAME") ?: "restaurant");
    mysqli_query($dataConnection, "CREATE TABLE IF NOT EXISTS `menu_categories` (
        `id` VARCHAR(100) NOT NULL,
        `name` VARCHAR(100) NOT NULL,
        `is_custom` TINYINT(1) NOT NULL DEFAULT 1,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_menu_categories_name` (`name`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    mysqli_query($dataConnection, "CREATE TABLE IF NOT EXISTS `menu_items` (
        `id` VARCHAR(100) NOT NULL,
        `name` VARCHAR(150) NOT NULL,
        `price` DECIMAL(10,2) NOT NULL,
        `category_id` VARCHAR(100) NOT NULL,
        `image` LONGTEXT NULL,
        `is_available` TINYINT(1) NOT NULL DEFAULT 1,
        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_menu_items_category` (`category_id`),
        KEY `idx_menu_items_available` (`is_available`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    mysqli_query($dataConnection, "CREATE TABLE IF NOT EXISTS `orders` (
        `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        `user_id` BIGINT UNSIGNED NULL,
        `customer_name` VARCHAR(150) NOT NULL,
        `email` VARCHAR(254) NOT NULL,
        `phone` VARCHAR(10) NOT NULL,
        `address` VARCHAR(1000) NOT NULL,
        `total` DECIMAL(10,2) NOT NULL,
        `payment_method` VARCHAR(10) NOT NULL,
        `payment_status` VARCHAR(20) NOT NULL,
        `order_status` VARCHAR(20) NOT NULL DEFAULT 'pending',
        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $orderColumns = mysqli_query($dataConnection, "SHOW COLUMNS FROM `orders` LIKE 'user_id'");
    if (mysqli_num_rows($orderColumns) === 0) {
        mysqli_query($dataConnection, "ALTER TABLE `orders` ADD COLUMN `user_id` BIGINT UNSIGNED NULL AFTER `id`");
    }
    mysqli_query($dataConnection, "CREATE TABLE IF NOT EXISTS `order_items` (
        `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        `order_id` BIGINT UNSIGNED NOT NULL,
        `menu_item_id` VARCHAR(100) NOT NULL,
        `item_name` VARCHAR(200) NOT NULL,
        `quantity` INT UNSIGNED NOT NULL,
        `unit_price` DECIMAL(10,2) NOT NULL,
        `line_total` DECIMAL(10,2) NOT NULL,
        PRIMARY KEY (`id`),
        KEY `idx_order_items_order_id` (`order_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $categoriesSeed = [
        ["pizza", "Pizza"],
        ["pasta", "Pasta"],
        ["burger", "Burger & Sandwich"],
        ["thali", "Thali"]
    ];
    $categoryInsert = mysqli_prepare($dataConnection, "INSERT IGNORE INTO `menu_categories` (id, name, is_custom) VALUES (?, ?, 0)");
    foreach ($categoriesSeed as [$categoryId, $categoryName]) {
        mysqli_stmt_bind_param($categoryInsert, "ss", $categoryId, $categoryName);
        mysqli_stmt_execute($categoryInsert);
    }

    $menuSeed = [
        ["veg-pizza", "Veg-Pizza", 8.99, "pizza", "veg-pizza.jpg"],
        ["margharita", "Margharita", 9.99, "pizza", "margharita-pizza.jpg"],
        ["italian-pizza", "Italian Pizza", 10.99, "pizza", "italian-pizza.jpg"],
        ["meat-pizza", "Meat Pizza", 11.99, "pizza", "meat-pizza.jpg"],
        ["Penne", "Penne – Tube-shaped pasta", 7.50, "pasta", "P1.jpg"],
        ["Macaroni", "Macaroni – Small curved tubes", 6.50, "pasta", "P2.jpg"],
        ["Fusilli", "Fusilli – Spiral-shaped pasta", 7.00, "pasta", "P3.jpg"],
        ["Rigatoni", "Rigatoni (Large tube pasta)", 8.00, "pasta", "P4.jpg"],
        ["Aloo Tikki Burger", "Aloo Tikki Burger", 4.50, "burger", "B1.jpg"],
        ["Veg Burger", "Veg Burger", 4.00, "burger", "B2.jpg"],
        ["Cheese Sandwich", "Cheese Sandwich", 3.50, "burger", "S1.jpg"],
        ["Paneer Sandwich", "Paneer Sandwich", 4.50, "burger", "S2.jpg"],
        ["Gujarati Thali", "Gujarati Thali", 12.00, "thali", "T1.jpg"],
        ["Rajasthani Thali", "Rajasthani Thali", 13.00, "thali", "T2.jpg"],
        ["South Indian Thali", "South Indian Thali", 11.00, "thali", "T3.jpg"],
        ["Punjabi Thali", "Punjabi Thali", 12.50, "thali", "T4.jpg"]
    ];
    $menuInsert = mysqli_prepare($dataConnection, "INSERT IGNORE INTO `menu_items` (id, name, price, category_id, image) VALUES (?, ?, ?, ?, ?)");
    foreach ($menuSeed as [$itemId, $itemName, $itemPrice, $categoryId, $image]) {
        mysqli_stmt_bind_param($menuInsert, "ssdss", $itemId, $itemName, $itemPrice, $categoryId, $image);
        mysqli_stmt_execute($menuInsert);
    }

    if ($action === "dashboard" && $_SERVER["REQUEST_METHOD"] === "GET") {
        $reservationsConnection = connectDatabase(getenv("DB_RESERVATION_NAME") ?: "test");
        $adminUsersConnection = $adminDatabase === (getenv("DB_USER_NAME") ?: "test")
            ? $adminConnection
            : connectDatabase(getenv("DB_USER_NAME") ?: "test");
        $recordsConnection = connectDatabase(getenv("DB_USER_NAME") ?: "test");
        ensureOrderRecordsTable($recordsConnection);
        mysqli_query($adminUsersConnection, "CREATE TABLE IF NOT EXISTS `user` (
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
        syncMissingOrderRecords($dataConnection, $recordsConnection, $adminUsersConnection);

        mysqli_query($reservationsConnection, "CREATE TABLE IF NOT EXISTS `reservations` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `user_id` BIGINT UNSIGNED NULL, `name` VARCHAR(150) NOT NULL, `email` VARCHAR(254) NOT NULL, `phone` VARCHAR(10) NOT NULL,
            `members` INT UNSIGNED NOT NULL, `reservation_date` DATE NULL, `time` TIME NOT NULL, `type` VARCHAR(30) NOT NULL,
            `requests` VARCHAR(1000) NULL, `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `status` VARCHAR(20) NOT NULL DEFAULT 'pending', PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $reservationUserColumn = mysqli_query($reservationsConnection, "SHOW COLUMNS FROM `reservations` LIKE 'user_id'");
        if (mysqli_num_rows($reservationUserColumn) === 0) {
            mysqli_query($reservationsConnection, "ALTER TABLE `reservations` ADD COLUMN `user_id` BIGINT UNSIGNED NULL AFTER `id`");
        }
        $reservationDateColumn = mysqli_query($reservationsConnection, "SHOW COLUMNS FROM `reservations` LIKE 'reservation_date'");
        if (mysqli_num_rows($reservationDateColumn) === 0) {
            mysqli_query($reservationsConnection, "ALTER TABLE `reservations` ADD COLUMN `reservation_date` DATE NULL AFTER `members`");
        }
        $reservationColumns = mysqli_query($reservationsConnection, "SHOW COLUMNS FROM `reservations` LIKE 'status'");
        if (mysqli_num_rows($reservationColumns) === 0) {
            mysqli_query($reservationsConnection, "ALTER TABLE `reservations` ADD COLUMN `status` VARCHAR(20) NOT NULL DEFAULT 'pending'");
        }

        $summary = [];
        $result = mysqli_query($dataConnection, "SELECT COUNT(*) AS orders_today,
            COALESCE(SUM(CASE WHEN payment_status = 'paid' THEN total ELSE 0 END), 0) AS revenue_today
            FROM `orders` WHERE DATE(created_at) = CURRENT_DATE()");
        $summary = mysqli_fetch_assoc($result);
        $result = mysqli_query($reservationsConnection, "SELECT COUNT(*) AS reservations_today FROM `reservations` WHERE reservation_date = CURRENT_DATE()");
        $summary["reservations_today"] = (int)mysqli_fetch_assoc($result)["reservations_today"];
        $result = mysqli_query($adminUsersConnection, "SELECT COUNT(*) AS registered_users FROM `user`");
        $summary["registered_users"] = (int)mysqli_fetch_assoc($result)["registered_users"];
        $result = mysqli_query($dataConnection, "SELECT COUNT(*) AS menu_items FROM `menu_items` WHERE is_available = 1");
        $summary["menu_items"] = (int)mysqli_fetch_assoc($result)["menu_items"];

        $result = mysqli_query($dataConnection, "SELECT id, customer_name, total, payment_method, payment_status, order_status, created_at
            FROM `orders` WHERE order_status <> 'delivered' ORDER BY created_at DESC LIMIT 8");
        $orders = mysqli_fetch_all($result, MYSQLI_ASSOC);
        $orderItemsStmt = mysqli_prepare($dataConnection, "SELECT item_name, quantity
            FROM `order_items` WHERE order_id = ? ORDER BY id");
        foreach ($orders as &$order) {
            $orderId = (int)$order["id"];
            mysqli_stmt_bind_param($orderItemsStmt, "i", $orderId);
            mysqli_stmt_execute($orderItemsStmt);
            $order["items"] = mysqli_fetch_all(mysqli_stmt_get_result($orderItemsStmt), MYSQLI_ASSOC);
        }
        unset($order);
        $result = mysqli_query($reservationsConnection, "SELECT id, name, email, phone, members, reservation_date, time, type, requests, status, created_at
            FROM `reservations`
            WHERE reservation_date IS NOT NULL
                AND TIMESTAMP(reservation_date, time) > CURRENT_TIMESTAMP
            ORDER BY reservation_date, time
            LIMIT 20");
        $reservations = mysqli_fetch_all($result, MYSQLI_ASSOC);
        $result = mysqli_query($dataConnection, "SELECT item_name AS name, SUM(quantity) AS orders_count
            FROM `order_items` GROUP BY menu_item_id, item_name ORDER BY orders_count DESC LIMIT 5");
        $popularItems = mysqli_fetch_all($result, MYSQLI_ASSOC);

        if ($adminUsersConnection !== $adminConnection) mysqli_close($adminUsersConnection);
        mysqli_close($reservationsConnection);
        respond(200, [
            "success" => true,
            "stats" => [
                "revenue_today" => (float)$summary["revenue_today"],
                "orders_today" => (int)$summary["orders_today"],
                "reservations_today" => $summary["reservations_today"],
                "registered_users" => $summary["registered_users"],
                "menu_items" => $summary["menu_items"]
            ],
            "orders" => $orders,
            "reservations" => $reservations,
            "popular_items" => $popularItems
        ]);
    }

    if ($action === "confirm-payment" && $_SERVER["REQUEST_METHOD"] === "POST") {
        requireCsrf();
        $request = readRequest();
        $orderId = filter_var($request["id"] ?? null, FILTER_VALIDATE_INT);
        if ($orderId === false || $orderId < 1) {
            respond(400, ["success" => false, "message" => "Choose a valid order"]);
        }

        $stmt = mysqli_prepare($dataConnection, "UPDATE `orders` SET payment_status = 'paid'
            WHERE id = ? AND (
                (payment_method = 'upi' AND payment_status = 'unverified')
                OR (payment_method = 'cash' AND payment_status = 'due_on_delivery')
            )");
        mysqli_stmt_bind_param($stmt, "i", $orderId);
        mysqli_stmt_execute($stmt);
        if (mysqli_stmt_affected_rows($stmt) !== 1) {
            respond(409, ["success" => false, "message" => "This order is not awaiting payment confirmation"]);
        }
        $recordsConnection = connectDatabase(getenv("DB_USER_NAME") ?: "test");
        syncOrderRecord($dataConnection, $recordsConnection, (int)$orderId);
        respond(200, ["success" => true, "message" => "Payment confirmed"]);
    }

    if ($action === "order-status" && $_SERVER["REQUEST_METHOD"] === "POST") {
        requireCsrf();
        $request = readRequest();
        $orderId = filter_var($request["id"] ?? null, FILTER_VALIDATE_INT);
        $status = (string)($request["status"] ?? "");
        $validStatuses = ["pending", "preparing", "ready", "out_for_delivery", "delivered", "cancelled"];
        if ($orderId === false || $orderId < 1 || !in_array($status, $validStatuses, true)) {
            respond(400, ["success" => false, "message" => "Choose a valid order and status"]);
        }

        $stmt = mysqli_prepare($dataConnection, "UPDATE `orders` SET order_status = ? WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "si", $status, $orderId);
        mysqli_stmt_execute($stmt);
        if (mysqli_stmt_affected_rows($stmt) !== 1) {
            respond(404, ["success" => false, "message" => "Order not found or status was not changed"]);
        }
        $recordsConnection = connectDatabase(getenv("DB_USER_NAME") ?: "test");
        syncOrderRecord($dataConnection, $recordsConnection, (int)$orderId);
        respond(200, ["success" => true, "message" => "Order status updated"]);
    }

    if ($action === "reservation-status" && $_SERVER["REQUEST_METHOD"] === "POST") {
        requireCsrf();
        $request = readRequest();
        $reservationId = filter_var($request["id"] ?? null, FILTER_VALIDATE_INT);
        $status = (string)($request["status"] ?? "");
        if ($reservationId === false || $reservationId < 1 || !in_array($status, ["pending", "confirmed", "cancelled"], true)) {
            respond(400, ["success" => false, "message" => "Choose a valid reservation and status"]);
        }
        $connection = connectDatabase(getenv("DB_RESERVATION_NAME") ?: "test");
        $stmt = mysqli_prepare($connection, "UPDATE `reservations` SET status = ? WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "si", $status, $reservationId);
        mysqli_stmt_execute($stmt);
        mysqli_close($connection);
        respond(200, ["success" => true, "message" => "Reservation status updated"]);
    }

    if ($action === "menu" && $_SERVER["REQUEST_METHOD"] === "GET") {
        $categoryResult = mysqli_query($dataConnection, "SELECT id, name, is_custom FROM `menu_categories` ORDER BY is_custom, name");
        $itemResult = mysqli_query($dataConnection, "SELECT id, name, price, category_id, image, is_available
            FROM `menu_items` ORDER BY created_at, name");
        respond(200, [
            "success" => true,
            "categories" => mysqli_fetch_all($categoryResult, MYSQLI_ASSOC),
            "items" => mysqli_fetch_all($itemResult, MYSQLI_ASSOC)
        ]);
    }

    if ($action === "menu-category" && $_SERVER["REQUEST_METHOD"] === "POST") {
        requireCsrf();
        $request = readRequest();
        $name = trim((string)($request["name"] ?? ""));
        if ($name === "" || strlen($name) > 100) respond(400, ["success" => false, "message" => "Enter a category name up to 100 characters"]);
        $id = "custom-category-" . bin2hex(random_bytes(8));
        $stmt = mysqli_prepare($dataConnection, "INSERT INTO `menu_categories` (id, name, is_custom) VALUES (?, ?, 1)");
        mysqli_stmt_bind_param($stmt, "ss", $id, $name);
        mysqli_stmt_execute($stmt);
        respond(201, ["success" => true, "message" => "Category added"]);
    }

    if ($action === "menu-item" && $_SERVER["REQUEST_METHOD"] === "POST") {
        requireCsrf();
        $request = readRequest();
        $name = trim((string)($request["name"] ?? ""));
        $price = filter_var($request["price"] ?? null, FILTER_VALIDATE_FLOAT);
        $categoryId = trim((string)($request["category_id"] ?? ""));
        $image = (string)($request["image"] ?? "");
        if (
            $name === "" || strlen($name) > 150 || $price === false || $price <= 0 || $price > 1000000 ||
            $categoryId === "" || strlen($categoryId) > 100 || strlen($image) > 5000000 ||
            ($image !== "" && !preg_match("#^(data:image/(?:png|jpeg|gif|webp);base64,|https?://)#i", $image))
        ) {
            respond(400, ["success" => false, "message" => "Enter a valid name, price, category, and optional image"]);
        }
        $categoryStmt = mysqli_prepare($dataConnection, "SELECT id FROM `menu_categories` WHERE id = ?");
        mysqli_stmt_bind_param($categoryStmt, "s", $categoryId);
        mysqli_stmt_execute($categoryStmt);
        if (!mysqli_fetch_assoc(mysqli_stmt_get_result($categoryStmt))) respond(400, ["success" => false, "message" => "Choose a valid menu category"]);
        $id = "custom-" . bin2hex(random_bytes(10));
        $stmt = mysqli_prepare($dataConnection, "INSERT INTO `menu_items` (id, name, price, category_id, image) VALUES (?, ?, ?, ?, ?)");
        mysqli_stmt_bind_param($stmt, "ssdss", $id, $name, $price, $categoryId, $image);
        mysqli_stmt_execute($stmt);
        respond(201, ["success" => true, "message" => "Menu item added"]);
    }

    if ($action === "menu-item" && $_SERVER["REQUEST_METHOD"] === "PATCH") {
        requireCsrf();
        $request = readRequest();
        $id = trim((string)($request["id"] ?? ""));
        $name = trim((string)($request["name"] ?? ""));
        $price = filter_var($request["price"] ?? null, FILTER_VALIDATE_FLOAT);
        if ($id === "" || strlen($id) > 100 || $name === "" || strlen($name) > 150 || $price === false || $price <= 0 || $price > 1000000) {
            respond(400, ["success" => false, "message" => "Enter a valid menu item name and price"]);
        }
        $stmt = mysqli_prepare($dataConnection, "UPDATE `menu_items` SET name = ?, price = ? WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "sds", $name, $price, $id);
        mysqli_stmt_execute($stmt);
        respond(200, ["success" => true, "message" => "Menu item updated"]);
    }

    if ($action === "menu-item" && $_SERVER["REQUEST_METHOD"] === "DELETE") {
        requireCsrf();
        $request = readRequest();
        $id = trim((string)($request["id"] ?? ""));
        if ($id === "" || strlen($id) > 100) respond(400, ["success" => false, "message" => "Choose a valid menu item"]);
        $stmt = mysqli_prepare($dataConnection, "UPDATE `menu_items` SET is_available = 0 WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "s", $id);
        mysqli_stmt_execute($stmt);
        respond(200, ["success" => true, "message" => "Menu item removed"]);
    }

    if ($action === "menu-category" && $_SERVER["REQUEST_METHOD"] === "DELETE") {
        requireCsrf();
        $request = readRequest();
        $id = trim((string)($request["id"] ?? ""));
        if ($id === "") respond(400, ["success" => false, "message" => "Choose a valid category"]);
        $stmt = mysqli_prepare($dataConnection, "SELECT COUNT(*) AS item_count FROM `menu_items` WHERE category_id = ? AND is_available = 1");
        mysqli_stmt_bind_param($stmt, "s", $id);
        mysqli_stmt_execute($stmt);
        if ((int)mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))["item_count"] > 0) {
            respond(409, ["success" => false, "message" => "Remove or move the available items in this category first"]);
        }
        $stmt = mysqli_prepare($dataConnection, "DELETE FROM `menu_categories` WHERE id = ? AND is_custom = 1");
        mysqli_stmt_bind_param($stmt, "s", $id);
        mysqli_stmt_execute($stmt);
        respond(200, ["success" => true, "message" => "Category removed"]);
    }

    respond(404, ["success" => false, "message" => "Unknown admin request"]);
} catch (Throwable $error) {
    error_log("Admin API failed: " . $error->getMessage());
    respond(500, ["success" => false, "message" => "The admin request failed. Check the server and database configuration."]);
} finally {
    if ($adminConnection instanceof mysqli) mysqli_close($adminConnection);
    if ($dataConnection instanceof mysqli) mysqli_close($dataConnection);
    if ($recordsConnection instanceof mysqli) mysqli_close($recordsConnection);
}

?>
