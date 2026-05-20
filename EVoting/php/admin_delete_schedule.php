<?php
session_start();

header('Content-Type: application/json');

require_once 'db_connect.php';

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access.']);
    exit;
}

$scheduleId = isset($_POST['schedule_id']) ? (int) $_POST['schedule_id'] : 0;

if ($scheduleId <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid schedule.']);
    exit;
}

$deleteSql = "DELETE FROM election_schedules WHERE schedule_id = ? LIMIT 1";
$deleteStmt = $conn->prepare($deleteSql);
$deleteStmt->bind_param("i", $scheduleId);

if (!$deleteStmt->execute()) {
    echo json_encode(['success' => false, 'message' => 'Failed to delete schedule.']);
    exit;
}

echo json_encode(['success' => true, 'message' => 'Schedule deleted.']);
exit;
?>
