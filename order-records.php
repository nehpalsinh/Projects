<?php

function ensureOrderRecordsTable(mysqli $connection): void
{
    mysqli_query($connection, "CREATE TABLE IF NOT EXISTS `order_records` (
        `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        `order_id` BIGINT UNSIGNED NOT NULL,
        `user_id` BIGINT UNSIGNED NULL,
        `customer_name` VARCHAR(150) NOT NULL,
        `email` VARCHAR(254) NOT NULL,
        `phone` VARCHAR(10) NOT NULL,
        `address` VARCHAR(1000) NOT NULL,
        `total` DECIMAL(10,2) NOT NULL,
        `payment_method` VARCHAR(10) NOT NULL,
        `payment_status` VARCHAR(20) NOT NULL,
        `order_status` VARCHAR(20) NOT NULL,
        `items_json` LONGTEXT NOT NULL,
        `order_created_at` TIMESTAMP NOT NULL,
        `recorded_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_order_records_order_id` (`order_id`),
        KEY `idx_order_records_user_id` (`user_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function syncOrderRecord(
    mysqli $ordersConnection,
    mysqli $recordsConnection,
    int $orderId,
    ?mysqli $usersConnection = null
): void
{
    ensureOrderRecordsTable($recordsConnection);
    $orderStmt = mysqli_prepare($ordersConnection, "SELECT id, user_id, customer_name, email, phone, address,
        total, payment_method, payment_status, order_status, created_at
        FROM `orders` WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($orderStmt, "i", $orderId);
    mysqli_stmt_execute($orderStmt);
    $order = mysqli_fetch_assoc(mysqli_stmt_get_result($orderStmt));
    if (!$order) {
        throw new RuntimeException("Cannot record missing order {$orderId}");
    }

    $userId = $order["user_id"] === null ? null : (int)$order["user_id"];
    if ($userId === null && $usersConnection !== null && $order["email"] !== "") {
        $userStmt = mysqli_prepare($usersConnection, "SELECT id FROM `user` WHERE email = ? LIMIT 1");
        mysqli_stmt_bind_param($userStmt, "s", $order["email"]);
        mysqli_stmt_execute($userStmt);
        $user = mysqli_fetch_assoc(mysqli_stmt_get_result($userStmt));
        if ($user) {
            $userId = (int)$user["id"];
        }
    }

    $itemsStmt = mysqli_prepare($ordersConnection, "SELECT menu_item_id, item_name, quantity, unit_price, line_total
        FROM `order_items` WHERE order_id = ? ORDER BY id");
    mysqli_stmt_bind_param($itemsStmt, "i", $orderId);
    mysqli_stmt_execute($itemsStmt);
    $itemsJson = json_encode(
        mysqli_fetch_all(mysqli_stmt_get_result($itemsStmt), MYSQLI_ASSOC),
        JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
    );

    $stmt = mysqli_prepare($recordsConnection, "INSERT INTO `order_records`
        (order_id, user_id, customer_name, email, phone, address, total, payment_method,
         payment_status, order_status, items_json, order_created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            user_id = COALESCE(VALUES(user_id), user_id),
            customer_name = VALUES(customer_name),
            email = VALUES(email),
            phone = VALUES(phone),
            address = VALUES(address),
            total = VALUES(total),
            payment_method = VALUES(payment_method),
            payment_status = VALUES(payment_status),
            order_status = VALUES(order_status),
            items_json = VALUES(items_json),
            order_created_at = VALUES(order_created_at)");
    $customerName = $order["customer_name"];
    $email = $order["email"];
    $phone = $order["phone"];
    $address = $order["address"];
    $total = (float)$order["total"];
    $paymentMethod = $order["payment_method"];
    $paymentStatus = $order["payment_status"];
    $orderStatus = $order["order_status"];
    $createdAt = $order["created_at"];
    mysqli_stmt_bind_param(
        $stmt,
        "iissssdsssss",
        $orderId,
        $userId,
        $customerName,
        $email,
        $phone,
        $address,
        $total,
        $paymentMethod,
        $paymentStatus,
        $orderStatus,
        $itemsJson,
        $createdAt
    );
    mysqli_stmt_execute($stmt);
}

function syncMissingOrderRecords(
    mysqli $ordersConnection,
    mysqli $recordsConnection,
    ?mysqli $usersConnection = null
): int
{
    ensureOrderRecordsTable($recordsConnection);
    $result = mysqli_query($recordsConnection, "SELECT order_id FROM `order_records`");
    $recordedOrderIds = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $recordedOrderIds[(string)$row["order_id"]] = true;
    }

    $result = mysqli_query($ordersConnection, "SELECT id FROM `orders` ORDER BY id");
    $count = 0;
    while ($row = mysqli_fetch_assoc($result)) {
        $orderId = (int)$row["id"];
        if (isset($recordedOrderIds[(string)$orderId])) {
            continue;
        }
        syncOrderRecord($ordersConnection, $recordsConnection, $orderId, $usersConnection);
        $count++;
        if ($count === 100) {
            break;
        }
    }
    return $count;
}

?>
