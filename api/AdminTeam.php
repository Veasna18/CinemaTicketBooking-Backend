<?php
require_once __DIR__ . '/cors.php';
require_once __DIR__ . '/connect.php';
requireAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $stmt = $conn->query("
        SELECT TeamMemberID, Name, Role, Responsibility, ImageURL,
               FacebookURL, TelegramURL, GitHubURL, SortOrder, IsActive
        FROM TeamMembers
        ORDER BY SortOrder, TeamMemberID
    ");
    respond(['success' => true, 'team' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(['success' => false, 'error' => 'Method not allowed'], 405);
}

$data = readJson();
$action = $data['action'] ?? '';

if ($action === 'delete') {
    $id = filter_var($data['teamMemberId'] ?? null, FILTER_VALIDATE_INT);
    if (!$id) {
        respond(['success' => false, 'error' => 'Valid team member ID required'], 422);
    }

    $stmt = $conn->prepare("
        SELECT ImageURL
        FROM TeamMembers
        WHERE TeamMemberID = ?
    ");
    $stmt->execute([$id]);
    $member = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$member) {
        respond(['success' => false, 'error' => 'Team member not found'], 404);
    }

    $stmt = $conn->prepare("DELETE FROM TeamMembers WHERE TeamMemberID = ?");
    $stmt->execute([$id]);

    $imageURL = (string)($member['ImageURL'] ?? '');
    $imagePath = parse_url($imageURL, PHP_URL_PATH);
    if (is_string($imagePath) && preg_match('#/public/uploads/team/([^/?]+)$#', $imagePath, $matches)) {
        $localFile = dirname(__DIR__) . '/public/uploads/team/' . basename($matches[1]);
        if (is_file($localFile)) {
            @unlink($localFile);
        }
    }

    respond(['success' => true, 'message' => 'Team member permanently deleted']);
}

if ($action === 'toggle') {
    $id = filter_var($data['teamMemberId'] ?? null, FILTER_VALIDATE_INT);
    if (!$id || !array_key_exists('isActive', $data)) {
        respond(['success' => false, 'error' => 'Team member ID and status are required'], 422);
    }
    $stmt = $conn->prepare("UPDATE TeamMembers SET IsActive = ? WHERE TeamMemberID = ?");
    $stmt->execute([(int)(bool)$data['isActive'], $id]);
    respond(['success' => true, 'message' => 'Member status updated']);
}

if (!in_array($action, ['create', 'update'], true)) {
    respond(['success' => false, 'error' => 'Unsupported action'], 400);
}

$name = trim((string)($data['name'] ?? ''));
$role = trim((string)($data['role'] ?? ''));
$responsibility = trim((string)($data['responsibility'] ?? ''));
$imageURL = trim((string)($data['imageURL'] ?? ''));
$facebookURL = trim((string)($data['facebookURL'] ?? ''));
$telegramURL = trim((string)($data['telegramURL'] ?? ''));
$githubURL = trim((string)($data['githubURL'] ?? ''));
$sortOrder = filter_var($data['sortOrder'] ?? 0, FILTER_VALIDATE_INT);
$active = (int)(bool)($data['isActive'] ?? true);

if (
    $name === '' || mb_strlen($name) > 120 ||
    $role === '' || mb_strlen($role) > 80 ||
    mb_strlen($responsibility) > 300 ||
    mb_strlen($imageURL) > 500 ||
    mb_strlen($facebookURL) > 500 ||
    mb_strlen($telegramURL) > 500 ||
    mb_strlen($githubURL) > 500 ||
    $sortOrder === false
) {
    respond(['success' => false, 'error' => 'Enter valid team member details'], 422);
}

if ($imageURL !== '') {
    $scheme = strtolower((string)parse_url($imageURL, PHP_URL_SCHEME));
    $validAbsolute = filter_var($imageURL, FILTER_VALIDATE_URL) && in_array($scheme, ['http', 'https'], true);
    $validLocal = (bool)preg_match('#^/[A-Za-z0-9._-]+/(?:backend/)?public/uploads/team/[A-Za-z0-9._-]+$#', $imageURL);
    if (!$validAbsolute && !$validLocal) {
        respond(['success' => false, 'error' => 'Use an uploaded member image'], 422);
    }

    foreach ([
        'Facebook' => $facebookURL,
        'Telegram' => $telegramURL,
        'GitHub' => $githubURL,
    ] as $label => $url) {
        if ($url !== '') {
            $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
            if (!filter_var($url, FILTER_VALIDATE_URL) || !in_array($scheme, ['http', 'https'], true)) {
                respond(['success' => false, 'error' => $label . ' link must be a valid URL'], 422);
            }
        }
    }
}

if ($action === 'create') {
    $stmt = $conn->prepare("
        INSERT INTO TeamMembers
            (Name, Role, Responsibility, ImageURL, FacebookURL, TelegramURL, GitHubURL, SortOrder, IsActive)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $name, $role, $responsibility, $imageURL ?: null,
        $facebookURL ?: null, $telegramURL ?: null, $githubURL ?: null,
        $sortOrder, $active
    ]);
    respond(['success' => true, 'message' => 'Team member created'], 201);
}

$id = filter_var($data['teamMemberId'] ?? null, FILTER_VALIDATE_INT);
if (!$id) {
    respond(['success' => false, 'error' => 'Valid team member ID required'], 422);
}

$stmt = $conn->prepare("
    UPDATE TeamMembers
    SET Name = ?, Role = ?, Responsibility = ?, ImageURL = ?,
        FacebookURL = ?, TelegramURL = ?, GitHubURL = ?, SortOrder = ?, IsActive = ?
    WHERE TeamMemberID = ?
");
$stmt->execute([
    $name, $role, $responsibility, $imageURL ?: null,
    $facebookURL ?: null, $telegramURL ?: null, $githubURL ?: null,
    $sortOrder, $active, $id
]);
respond(['success' => true, 'message' => 'Team member updated']);
