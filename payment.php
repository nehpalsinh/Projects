<?php

header("Content-Type: application/json");

session_start();
include "db.php";
require_once __DIR__ . DIRECTORY_SEPARATOR . "order-records.php";

function respond(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body);
    exit;
}

if (!isset($_SESSION["user_id"])) {
    respond(401, ["success" => false, "message" => "Please log in before placing an order"]);
}

try {
    $authHost = getenv("DB_HOST") ?: "localhost";
    $authUser = getenv("DB_USER") ?: "root";
    $authPassword = getenv("DB_PASSWORD") ?: "";
    $authDatabase = getenv("DB_USER_NAME") ?: "test";
    $authConn = mysqli_connect($authHost, $authUser, $authPassword, $authDatabase);
    mysqli_set_charset($authConn, "utf8mb4");

    $authStmt = mysqli_prepare($authConn, "SELECT id AS user_id, full_name, email, phone, address FROM `user` WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($authStmt, "i", $_SESSION["user_id"]);
    mysqli_stmt_execute($authStmt);
    $activeUser = mysqli_fetch_assoc(mysqli_stmt_get_result($authStmt));
} catch (Throwable $error) {
    error_log("Order authentication failed: " . $error->getMessage());
    respond(500, ["success" => false, "message" => "Unable to verify your login right now"]);
}

if (!$activeUser) {
    respond(401, ["success" => false, "message" => "Please log in before placing an order"]);
}

$data = json_decode(file_get_contents("php://input"), true);
if (!is_array($data)) {
    respond(400, ["success" => false, "message" => "Invalid order request"]);
}

$customer = $data["customer"] ?? null;
$items = $data["items"] ?? null;
$paymentMethod = $data["payment_method"] ?? "";
$total = $data["total"] ?? null;

if (!is_array($customer) || !is_array($items) || count($items) < 1 || count($items) > 100) {
    respond(400, ["success" => false, "message" => "Customer details and order items are required"]);
}

$name = trim((string)$activeUser["full_name"]);
$email = trim((string)($activeUser["email"] ?: ($customer["email"] ?? "")));
$phone = trim((string)$activeUser["phone"]);
$address = trim((string)$activeUser["address"]);

if (
    $name === "" || strlen($name) > 150 ||
    !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254 ||
    !preg_match("/^[0-9]{10}$/", $phone) ||
    $address === "" || strlen($address) > 1000
) {
    respond(400, ["success" => false, "message" => "Please provide valid customer details"]);
}

if (!in_array($paymentMethod, ["upi", "cash"], true) || !is_numeric($total) || !is_finite((float)$total)) {
    respond(400, ["success" => false, "message" => "Invalid payment method or order total"]);
}

$totalCents = (int)round((float)$total * 100);
if ($totalCents <= 0) {
    respond(400, ["success" => false, "message" => "Order total must be greater than zero"]);
}

$validatedItems = [];
$calculatedTotalCents = 0;
foreach ($items as $item) {
    if (!is_array($item)) {
        respond(400, ["success" => false, "message" => "Invalid order item"]);
    }

    $itemId = trim((string)($item["id"] ?? ""));
    $itemName = trim((string)($item["name"] ?? ""));
    $quantity = filter_var($item["quantity"] ?? null, FILTER_VALIDATE_INT);
    $unitPrice = $item["unit_price"] ?? null;

    if (
        $itemId === "" || strlen($itemId) > 100 ||
        $itemName === "" || strlen($itemName) > 200 ||
        $quantity === false || $quantity < 1 || $quantity > 99 ||
        !is_numeric($unitPrice) || !is_finite((float)$unitPrice) || (float)$unitPrice <= 0
    ) {
        respond(400, ["success" => false, "message" => "Invalid order item details"]);
    }

    $unitPriceCents = (int)round((float)$unitPrice * 100);
    $lineTotalCents = $unitPriceCents * $quantity;
    $calculatedTotalCents += $lineTotalCents;
    $validatedItems[] = [
        "id" => $itemId,
        "name" => $itemName,
        "quantity" => $quantity,
        "unit_price" => number_format($unitPriceCents / 100, 2, ".", ""),
        "line_total" => number_format($lineTotalCents / 100, 2, ".", "")
    ];
}

if ($calculatedTotalCents !== $totalCents) {
    respond(400, ["success" => false, "message" => "Order total does not match the cart items"]);
}

$paymentStatus = $paymentMethod === "upi" ? "unverified" : "due_on_delivery";
$orderTotal = number_format($totalCents / 100, 2, ".", "");
$transactionStarted = false;

try {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS `orders` (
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
    $orderColumns = mysqli_query($conn, "SHOW COLUMNS FROM `orders` LIKE 'user_id'");
    if (mysqli_num_rows($orderColumns) === 0) {
        mysqli_query($conn, "ALTER TABLE `orders` ADD COLUMN `user_id` BIGINT UNSIGNED NULL AFTER `id`");
    }
    ensureOrderRecordsTable($authConn);

    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS `order_items` (
        `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        `order_id` BIGINT UNSIGNED NOT NULL,
        `menu_item_id` VARCHAR(100) NOT NULL,
        `item_name` VARCHAR(200) NOT NULL,
        `quantity` INT UNSIGNED NOT NULL,
        `unit_price` DECIMAL(10,2) NOT NULL,
        `line_total` DECIMAL(10,2) NOT NULL,
        PRIMARY KEY (`id`),
        KEY `idx_order_items_order_id` (`order_id`),
        CONSTRAINT `fk_order_items_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    mysqli_begin_transaction($conn);
    $transactionStarted = true;

    $orderStmt = mysqli_prepare($conn, "INSERT INTO `orders`
        (`user_id`, `customer_name`, `email`, `phone`, `address`, `total`, `payment_method`, `payment_status`, `order_status`)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending')");
    $userId = (int)$activeUser["user_id"];
    mysqli_stmt_bind_param($orderStmt, "isssssss", $userId, $name, $email, $phone, $address, $orderTotal, $paymentMethod, $paymentStatus);
    mysqli_stmt_execute($orderStmt);
    $orderId = mysqli_insert_id($conn);

    $itemStmt = mysqli_prepare($conn, "INSERT INTO `order_items`
        (`order_id`, `menu_item_id`, `item_name`, `quantity`, `unit_price`, `line_total`)
        VALUES (?, ?, ?, ?, ?, ?)");
    foreach ($validatedItems as $item) {
        $itemId = $item["id"];
        $itemName = $item["name"];
        $quantity = $item["quantity"];
        $unitPrice = $item["unit_price"];
        $lineTotal = $item["line_total"];
        mysqli_stmt_bind_param(
            $itemStmt,
            "ississ",
            $orderId,
            $itemId,
            $itemName,
            $quantity,
            $unitPrice,
            $lineTotal
        );
        mysqli_stmt_execute($itemStmt);
    }

    syncOrderRecord($conn, $authConn, $orderId, $authConn);
    mysqli_commit($conn);
    respond(201, ["success" => true, "order_id" => $orderId]);
} catch (Throwable $error) {
    if ($transactionStarted) {
        mysqli_rollback($conn);
    }
    error_log("Order save failed: " . $error->getMessage());
    respond(500, ["success" => false, "message" => "Unable to save your order right now"]);
}

?>
