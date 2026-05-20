<?php
session_start();

header('Content-Type: application/json');

require_once 'db_connect.php';

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    echo json_encode([
        'success' => false,
        'message' => 'Unauthorized access.'
    ]);
    exit;
}

$electionType = isset($_POST['election_type']) ? trim($_POST['election_type']) : '';

if (!in_array($electionType, ['course', 'republic'], true)) {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid election type.'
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

$findSql = "
    SELECT e.election_id, e.is_open
    FROM elections e
    INNER JOIN election_types et ON et.election_type_id = e.election_type_id
    WHERE e.school_year_id = ?
      AND et.code = ?
    LIMIT 1
";
$findStmt = $conn->prepare($findSql);
$findStmt->bind_param("is", $schoolYearId, $electionType);
$findStmt->execute();
$findResult = $findStmt->get_result();

if (!$findResult || !$electionRow = $findResult->fetch_assoc()) {
    echo json_encode([
        'success' => false,
        'message' => 'Election not found.'
    ]);
    exit;
}

$electionId = (int) $electionRow['election_id'];
$newStatus = ((int) $electionRow['is_open'] === 1) ? 0 : 1;

$updateSql = "UPDATE elections SET is_open = ? WHERE election_id = ? LIMIT 1";
$updateStmt = $conn->prepare($updateSql);
$updateStmt->bind_param("ii", $newStatus, $electionId);

if (!$updateStmt->execute()) {
    echo json_encode([
        'success' => false,
        'message' => 'Failed to update election status.'
    ]);
    exit;
}

echo json_encode([
    'success' => true,
    'isOpen' => (bool) $newStatus
]);
exit;
?>