<?php
require_once __DIR__ . '/cors.php';
require_once __DIR__ . '/connect.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    respond(['success' => false, 'error' => 'Method not allowed'], 405);
}

$code = strtoupper(trim((string)($_GET['code'] ?? '')));
$subtotal = filter_var($_GET['subtotal'] ?? null, FILTER_VALIDATE_FLOAT);

if (!preg_match('/^[A-Z0-9_-]{3,40}$/', $code)) {
    respond(['success' => false, 'error' => 'Enter a valid promo code'], 422);
}

if ($subtotal === false || $subtotal <= 0) {
    respond(['success' => false, 'error' => 'A valid subtotal is required'], 422);
}

try {
    $stmt = db()->prepare("
        SELECT Code, DiscountType, DiscountValue, UsageLimit, UsedCount
        FROM Discounts
        WHERE Code = ?
          AND IsActive = 1
          AND StartDate <= NOW()
          AND EndDate >= NOW()
        LIMIT 1
    ");
    $stmt->execute([$code]);
    $discount = $stmt->fetch();

    if (!$discount) {
        respond(['success' => false, 'error' => 'Promo code is invalid or inactive'], 404);
    }

    if (
        $discount['UsageLimit'] !== null &&
        (int)$discount['UsedCount'] >= (int)$discount['UsageLimit']
    ) {
        respond(['success' => false, 'error' => 'This promo code has reached its usage limit'], 409);
    }

    $value = (float)$discount['DiscountValue'];
    $discountAmount = $discount['DiscountType'] === 'Percent'
        ? round($subtotal * $value / 100, 2)
        : round(min($value, $subtotal), 2);

    respond([
        'success' => true,
        'code' => $discount['Code'],
        'discountType' => $discount['DiscountType'],
        'discountValue' => $value,
        'discountAmount' => $discountAmount,
        'total' => round(max(0, $subtotal - $discountAmount), 2),
    ]);
} catch (Throwable $e) {
    error_log($e->getMessage());
    respond(['success' => false, 'error' => 'Unable to validate promo code'], 500);
}
