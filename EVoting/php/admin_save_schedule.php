<?php
session_start();

header('Content-Type: application/json');

require_once 'db_connect.php';

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access.']);
    exit;
}

$electionType  = isset($_POST['election_type']) ? trim($_POST['election_type']) : '';
$courseCode    = isset($_POST['course_code']) ? trim($_POST['course_code']) : '';
$startInput    = isset($_POST['start_datetime']) ? trim($_POST['start_datetime']) : '';
$endInput      = isset($_POST['end_datetime']) ? trim($_POST['end_datetime']) : '';
$scheduleIdRaw = isset($_POST['schedule_id']) ? trim($_POST['schedule_id']) : '';
$scheduleIdEdit = ($scheduleIdRaw !== '' && ctype_digit($scheduleIdRaw)) ? (int) $scheduleIdRaw : 0;

if (!in_array($electionType, ['course', 'republic'], true)) {
    echo json_encode(['success' => false, 'message' => 'Invalid election type.']);
    exit;
}

if ($electionType === 'republic') {
    $courseCode = null;
} else {
    if (!preg_match('/^[0-9]{2}$/', $courseCode)) {
        echo json_encode(['success' => false, 'message' => 'Please choose a department for Course Council schedule.']);
        exit;
    }
}

$startTs = strtotime($startInput);
$endTs   = strtotime($endInput);

if (!$startTs || !$endTs) {
    echo json_encode(['success' => false, 'message' => 'Please pick valid start and end date/time.']);
    exit;
}

if ($endTs <= $startTs) {
    echo json_encode(['success' => false, 'message' => 'End date/time must be after start date/time.']);
    exit;
}

$startSql = date('Y-m-d H:i:s', $startTs);
$endSql   = date('Y-m-d H:i:s', $endTs);

$schoolYearResult = $conn->query("SELECT school_year_id FROM school_years WHERE is_current = 1 LIMIT 1");
if (!$schoolYearResult || !$schoolYearRow = $schoolYearResult->fetch_assoc()) {
    echo json_encode(['success' => false, 'message' => 'No active school year found.']);
    exit;
}
$schoolYearId = (int) $schoolYearRow['school_year_id'];

$findSql = "
    SELECT e.election_id
    FROM elections e
    INNER JOIN election_types et ON et.election_type_id = e.election_type_id
    WHERE e.school_year_id = ? AND et.code = ?
    LIMIT 1
";
$findStmt = $conn->prepare($findSql);
$findStmt->bind_param("is", $schoolYearId, $electionType);
$findStmt->execute();
$findResult = $findStmt->get_result();

if (!$findResult || !$electionRow = $findResult->fetch_assoc()) {
    echo json_encode(['success' => false, 'message' => 'Election not found for the current school year.']);
    exit;
}
$electionId = (int) $electionRow['election_id'];

if ($scheduleIdEdit > 0) {
    $updateSql = "UPDATE election_schedules SET start_datetime = ?, end_datetime = ? WHERE schedule_id = ? AND election_id = ? LIMIT 1";
    $updateStmt = $conn->prepare($updateSql);
    $updateStmt->bind_param("ssii", $startSql, $endSql, $scheduleIdEdit, $electionId);
    if (!$updateStmt->execute()) {
        echo json_encode(['success' => false, 'message' => 'Failed to update schedule.']);
        exit;
    }
    if ($updateStmt->affected_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'Schedule not found.']);
        exit;
    }
    $scheduleId = $scheduleIdEdit;
} else {
    if ($courseCode === null) {
        $insertSql = "INSERT INTO election_schedules (election_id, course_code, start_datetime, end_datetime) VALUES (?, NULL, ?, ?)";
        $insertStmt = $conn->prepare($insertSql);
        $insertStmt->bind_param("iss", $electionId, $startSql, $endSql);
    } else {
        $insertSql = "INSERT INTO election_schedules (election_id, course_code, start_datetime, end_datetime) VALUES (?, ?, ?, ?)";
        $insertStmt = $conn->prepare($insertSql);
        $insertStmt->bind_param("isss", $electionId, $courseCode, $startSql, $endSql);
    }
    if (!$insertStmt->execute()) {
        if ((int) $insertStmt->errno === 1062) {
            echo json_encode(['success' => false, 'message' => 'A schedule already exists for this scope. Drop the legacy unique index uq_schedule_per_election_course on election_schedules to allow multiple cycles per scope, then try again.']);
            exit;
        }
        echo json_encode(['success' => false, 'message' => 'Failed to create schedule: ' . $insertStmt->error]);
        exit;
    }
    $scheduleId = $conn->insert_id;
}

echo json_encode([
    'success' => true,
    'message' => 'Schedule saved.',
    'schedule' => [
        'scheduleId'    => $scheduleId,
        'electionType'  => $electionType,
        'courseCode'    => $courseCode,
        'startDatetime' => $startSql,
        'endDatetime'   => $endSql
    ]
]);
exit;
?>
