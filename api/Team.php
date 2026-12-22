<?php
require_once __DIR__ . '/cors.php';
require_once __DIR__ . '/connect.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    respond(['success' => false, 'error' => 'Method not allowed'], 405);
}

try {
    $stmt = $conn->prepare("
        SELECT TeamMemberID, Name, Role, Responsibility, ImageURL,
               FacebookURL, TelegramURL, GitHubURL
        FROM TeamMembers
        WHERE IsActive = 1
        ORDER BY SortOrder, TeamMemberID
    ");
    $stmt->execute();

    respond([
        'success' => true,
        'team' => $stmt->fetchAll(PDO::FETCH_ASSOC),
    ]);
} catch (Throwable $e) {
    error_log('Team API error: ' . $e->getMessage());
    respond(['success' => false, 'error' => 'Could not load team members'], 500);
}
