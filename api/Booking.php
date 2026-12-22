<?php
require_once __DIR__ . '/cors.php';
require_once __DIR__ . '/connect.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST, OPTIONS');
    respond(['error' => 'Method not allowed'], 405);
}

$input = readJson();
$name = trim((string)($input['customerName'] ?? ''));
$email = filter_var(trim((string)($input['customerEmail'] ?? '')), FILTER_VALIDATE_EMAIL);
$phone = trim((string)($input['customerPhone'] ?? ''));
$showtimeId = filter_var($input['showtimeId'] ?? null, FILTER_VALIDATE_INT);
$seatIds = $input['seatIds'] ?? [];
$concessions = $input['concessions'] ?? [];
$promoCode = strtoupper(trim((string)($input['promoCode'] ?? '')));

if ($name === '' || mb_strlen($name) > 120 || !$email || !$showtimeId || $showtimeId < 1 ||
    !preg_match('/^[0-9+\s().-]{7,30}$/', $phone) || !is_array($seatIds) || count($seatIds) < 1 || count($seatIds) > 10 || !is_array($concessions)) {
    respond(['error' => 'Please provide valid booking details'], 422);
}

$seatIds = array_map(fn($id) => filter_var($id, FILTER_VALIDATE_INT), $seatIds);
if (in_array(false, $seatIds, true) || in_array(null, $seatIds, true) || min($seatIds) < 1 || count(array_unique($seatIds)) !== count($seatIds)) {
    respond(['error' => 'Invalid or duplicate seat IDs'], 422);
}

$cleanConcessions = [];
foreach ($concessions as $item) {
    $id = filter_var($item['concessionId'] ?? null, FILTER_VALIDATE_INT);
    $quantity = filter_var($item['quantity'] ?? null, FILTER_VALIDATE_INT);
    if ($id && $id > 0 && $quantity && $quantity > 0 && $quantity <= 50) {
        $cleanConcessions[$id] = ($cleanConcessions[$id] ?? 0) + $quantity;
    }
}

try {
    $pdo = db();
    $pdo->beginTransaction();

    $showStmt = $pdo->prepare("SELECT ShowtimeID, HallID, TicketPrice FROM Showtimes WHERE ShowtimeID = ? AND Status = 'Scheduled' AND StartTime > NOW()");
    $showStmt->execute([$showtimeId]);
    $show = $showStmt->fetch();
    if (!$show) { $pdo->rollBack(); respond(['error' => 'Showtime is unavailable'], 409); }

    $marks = implode(',', array_fill(0, count($seatIds), '?'));
    $seatStmt = $pdo->prepare("SELECT SeatID, SeatType FROM Seats WHERE HallID = ? AND SeatID IN ($marks)");
    $seatStmt->execute(array_merge([$show['HallID']], $seatIds));
    $seatRows = $seatStmt->fetchAll();
    if (count($seatRows) !== count($seatIds)) {
        $pdo->rollBack(); respond(['error' => 'One or more seats are invalid'], 422);
    }
    $seatTypes = [];
    foreach ($seatRows as $seatRow) {
        $seatTypes[(int)$seatRow['SeatID']] = $seatRow['SeatType'];
    }

    $takenStmt = $pdo->prepare("SELECT SeatID FROM BookingSeats WHERE ShowtimeID = ? AND SeatID IN ($marks)");
    $takenStmt->execute(array_merge([$showtimeId], $seatIds));
    if ($takenStmt->fetch()) { $pdo->rollBack(); respond(['error' => 'One or more seats have already been booked'], 409); }

    $ticketTotal = 0.0;
    $seatPrices = [];
    foreach ($seatIds as $seatId) {
        $seatPrice = (float)$show['TicketPrice']
            + ($seatTypes[$seatId] === 'Premium' ? 2.0 : 0.0);
        $seatPrices[$seatId] = $seatPrice;
        $ticketTotal += $seatPrice;
    }
    $ticketTotal = round($ticketTotal, 2);
    $concessionRows = [];
    $concessionTotal = 0.0;
    if ($cleanConcessions) {
        $ids = array_keys($cleanConcessions);
        $cmarks = implode(',', array_fill(0, count($ids), '?'));
        $cstmt = $pdo->prepare("SELECT ConcessionID, Name, Price FROM Concessions WHERE IsAvailable = 1 AND ConcessionID IN ($cmarks)");
        $cstmt->execute($ids);
        $rows = $cstmt->fetchAll();
        if (count($rows) !== count($ids)) { $pdo->rollBack(); respond(['error' => 'One or more concession items are unavailable'], 409); }
        foreach ($rows as $row) {
            $quantity = $cleanConcessions[(int)$row['ConcessionID']];
            $concessionTotal += (float)$row['Price'] * $quantity;
            $concessionRows[] = [$row['ConcessionID'], $quantity, $row['Price'], $row['Name']];
        }
    }
    $subtotal = round($ticketTotal + $concessionTotal, 2);
    $discountAmount = 0.0;

    if ($promoCode !== '') {
        $discountStmt = $pdo->prepare("
            SELECT DiscountID, DiscountType, DiscountValue, UsageLimit, UsedCount
            FROM Discounts
            WHERE Code = ?
              AND IsActive = 1
              AND StartDate <= NOW()
              AND EndDate >= NOW()
            LIMIT 1
        ");
        $discountStmt->execute([$promoCode]);
        $discount = $discountStmt->fetch();

        if (!$discount) {
            $pdo->rollBack();
            respond(['error' => 'Promo code is invalid or inactive'], 422);
        }
        if (
            $discount['UsageLimit'] !== null &&
            (int)$discount['UsedCount'] >= (int)$discount['UsageLimit']
        ) {
            $pdo->rollBack();
            respond(['error' => 'This promo code has reached its usage limit'], 409);
        }

        $discountValue = (float)$discount['DiscountValue'];
        $discountAmount = $discount['DiscountType'] === 'Percent'
            ? round($subtotal * $discountValue / 100, 2)
            : round(min($discountValue, $subtotal), 2);

        $increment = $pdo->prepare("
            UPDATE Discounts
            SET UsedCount = UsedCount + 1
            WHERE DiscountID = ?
              AND (UsageLimit IS NULL OR UsedCount < UsageLimit)
        ");
        $increment->execute([(int)$discount['DiscountID']]);
        if ($increment->rowCount() !== 1) {
            $pdo->rollBack();
            respond(['error' => 'This promo code has reached its usage limit'], 409);
        }
    }

    $total = round(max(0, $subtotal - $discountAmount), 2);

    $bookingStmt = $pdo->prepare("INSERT INTO Bookings (CustomerName, CustomerEmail, CustomerPhone, ShowtimeID, OriginalAmount, DiscountCode, DiscountAmount, TotalAmount, Status, BookingCode) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Confirmed', UUID())");
    $bookingStmt->execute([
        $name,
        $email,
        $phone,
        $showtimeId,
        $subtotal,
        $promoCode !== '' ? $promoCode : null,
        $discountAmount,
        $total,
    ]);
    $booking = [
        'BookingID' => (int)$pdo->lastInsertId(),
        'BookingCode' => $pdo->query("SELECT BookingCode FROM Bookings WHERE BookingID = " . (int)$pdo->lastInsertId())->fetchColumn(),
    ];

    $insertSeat = $pdo->prepare("INSERT INTO BookingSeats (BookingID, ShowtimeID, SeatID, TicketPrice) VALUES (?, ?, ?, ?)");
    foreach ($seatIds as $seatId) $insertSeat->execute([$booking['BookingID'], $showtimeId, $seatId, $seatPrices[$seatId]]);

    $insertConcession = $pdo->prepare("INSERT INTO BookingConcessions (BookingID, ConcessionID, Quantity, UnitPrice) VALUES (?, ?, ?, ?)");
    foreach ($concessionRows as [$id, $quantity, $price, $itemName]) $insertConcession->execute([$booking['BookingID'], $id, $quantity, $price]);

    $pdo->commit();
    respond(['message' => 'Booking confirmed', 'booking' => [
        'bookingCode' => $booking['BookingCode'], 'customerName' => $name, 'customerEmail' => $email,
        'customerPhone' => $phone, 'showtimeId' => $showtimeId, 'seatIds' => $seatIds,
        'concessions' => $concessionRows, 'subtotalAmount' => $subtotal,
        'promoCode' => $promoCode !== '' ? $promoCode : null,
        'discountAmount' => $discountAmount, 'totalAmount' => $total, 'status' => 'Confirmed'
    ]], 201);
} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    error_log($e->getMessage());
    if ((int)($e->errorInfo[1] ?? 0) === 1062) respond(['error' => 'A selected seat was just booked. Please choose again.'], 409);
    respond(['error' => 'Booking could not be completed'], 500);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    error_log($e->getMessage());
    respond(['error' => 'Booking could not be completed'], 500);
}
