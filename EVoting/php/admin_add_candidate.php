<?php
session_start();

header('Content-Type: application/json');

require_once 'db_connect.php';
require_once 'functions.php';

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    echo json_encode([
        'success' => false,
        'message' => 'Unauthorized access.'
    ]);
    exit;
}

$electionType = isset($_POST['election_type']) ? trim($_POST['election_type']) : '';
$positionId = isset($_POST['position_id']) ? (int) $_POST['position_id'] : 0;
$name = isset($_POST['name']) ? trim($_POST['name']) : '';
$courseCode = isset($_POST['course_code']) ? trim($_POST['course_code']) : '';
$partylist = isset($_POST['partylist']) ? trim($_POST['partylist']) : '';
$motto = isset($_POST['motto']) ? trim($_POST['motto']) : '';

if (!in_array($electionType, ['course', 'republic'], true)) {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid election type.'
    ]);
    exit;
}

if ($positionId <= 0 || $name === '' || $courseCode === '') {
    echo json_encode([
        'success' => false,
        'message' => 'Please complete the required fields.'
    ]);
    exit;
}

$currentSchoolYearSql = "SELECT school_year_id FROM school_years WHERE is_current = 1 LIMIT 1";
$currentSchoolYearResult = $conn->query($currentSchoolYearSql);

if (!$currentSchoolYearResult || !$schoolYearRow = $currentSchoolYearResult->fetch_assoc()) {
    echo json_encode([
        'success' => false,
        'message' => 'No active school year found.'
    ]);
    exit;
}

$schoolYearId = (int) $schoolYearRow['school_year_id'];

$electionSql = "
    SELECT e.election_id, et.election_type_id
    FROM elections e
    INNER JOIN election_types et ON et.election_type_id = e.election_type_id
    WHERE e.school_year_id = ?
      AND et.code = ?
    LIMIT 1
";
$electionStmt = $conn->prepare($electionSql);
$electionStmt->bind_param("is", $schoolYearId, $electionType);
$electionStmt->execute();
$electionResult = $electionStmt->get_result();

if (!$electionResult || !$electionRow = $electionResult->fetch_assoc()) {
    echo json_encode([
        'success' => false,
        'message' => 'Election not found.'
    ]);
    exit;
}

$electionId = (int) $electionRow['election_id'];
$electionTypeId = (int) $electionRow['election_type_id'];

if ($electionType === 'course') {
    $schedSql = "
        SELECT start_datetime
        FROM election_schedules
        WHERE election_id = ?
          AND course_code = ?
        LIMIT 1
    ";
    $schedStmt = $conn->prepare($schedSql);
    $schedStmt->bind_param("is", $electionId, $courseCode);
} else {
    $schedSql = "
        SELECT start_datetime
        FROM election_schedules
        WHERE election_id = ?
          AND course_code IS NULL
        LIMIT 1
    ";
    $schedStmt = $conn->prepare($schedSql);
    $schedStmt->bind_param("i", $electionId);
}
$schedStmt->execute();
$schedResult = $schedStmt->get_result();
$schedRow = $schedResult ? $schedResult->fetch_assoc() : null;

if ($schedRow && strtotime($schedRow['start_datetime']) <= time()) {
    echo json_encode([
        'success' => false,
        'message' => 'Voting has already started for this scope. Adding candidates is no longer allowed.'
    ]);
    exit;
}

$positionSql = "
    SELECT position_id
    FROM positions
    WHERE position_id = ?
      AND election_type_id = ?
    LIMIT 1
";
$positionStmt = $conn->prepare($positionSql);
$positionStmt->bind_param("ii", $positionId, $electionTypeId);
$positionStmt->execute();
$positionResult = $positionStmt->get_result();

if (!$positionResult || !$positionResult->fetch_assoc()) {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid position selected.'
    ]);
    exit;
}

$courseSql = "SELECT course_abbr FROM course_codes WHERE code = ? LIMIT 1";
$courseStmt = $conn->prepare($courseSql);
$courseStmt->bind_param("s", $courseCode);
$courseStmt->execute();
$courseResult = $courseStmt->get_result();

if (!$courseResult || !$courseRow = $courseResult->fetch_assoc()) {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid course selected.'
    ]);
    exit;
}

$insertSql = "
    INSERT INTO candidates (election_id, position_id, full_name, course_code, partylist, motto, status)
    VALUES (?, ?, ?, ?, ?, ?, 'active')
";
$insertStmt = $conn->prepare($insertSql);
$insertStmt->bind_param("iissss", $electionId, $positionId, $name, $courseCode, $partylist, $motto);

if (!$insertStmt->execute()) {
    if ((int) $insertStmt->errno === 1062) {
        echo json_encode([
            'success' => false,
            'message' => 'A candidate with that name already exists in this position.'
        ]);
        exit;
    }

    echo json_encode([
        'success' => false,
        'message' => 'Failed to add candidate.'
    ]);
    exit;
}

$candidateId = (int) $conn->insert_id;

echo json_encode([
    'success' => true,
    'candidate' => [
        'id' => $candidateId,
        'name' => $name,
        'course' => $courseRow['course_abbr'],
        'partylist' => $partylist,
        'motto' => $motto
    ]
]);
exit;
?>