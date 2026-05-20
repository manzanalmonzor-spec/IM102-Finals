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

$candidateId = isset($_POST['candidate_id']) ? (int) $_POST['candidate_id'] : 0;

if ($candidateId <= 0) {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid candidate.'
    ]);
    exit;
}

$findSql = "
    SELECT c.candidate_id
    FROM candidates c
    INNER JOIN elections e ON e.election_id = c.election_id
    INNER JOIN school_years sy ON sy.school_year_id = e.school_year_id
    WHERE c.candidate_id = ?
      AND sy.is_current = 1
    LIMIT 1
";
$findStmt = $conn->prepare($findSql);
$findStmt->bind_param("i", $candidateId);
$findStmt->execute();
$findResult = $findStmt->get_result();

if (!$findResult || !$findResult->fetch_assoc()) {
    echo json_encode([
        'success' => false,
        'message' => 'Candidate not found.'
    ]);
    exit;
}

$voteCheckSql = "
    SELECT COUNT(*) AS total_votes
    FROM ballot_choices
    WHERE candidate_id = ?
      AND is_abstain = 0
";
$voteCheckStmt = $conn->prepare($voteCheckSql);
$voteCheckStmt->bind_param("i", $candidateId);
$voteCheckStmt->execute();
$voteCheckResult = $voteCheckStmt->get_result();
$voteCheckRow = $voteCheckResult->fetch_assoc();

if ((int) $voteCheckRow['total_votes'] > 0) {
    echo json_encode([
        'success' => false,
        'message' => 'This candidate already has recorded votes and cannot be deleted.'
    ]);
    exit;
}

$deleteSql = "DELETE FROM candidates WHERE candidate_id = ? LIMIT 1";
$deleteStmt = $conn->prepare($deleteSql);
$deleteStmt->bind_param("i", $candidateId);

if (!$deleteStmt->execute()) {
    echo json_encode([
        'success' => false,
        'message' => 'Failed to delete candidate.'
    ]);
    exit;
}

echo json_encode([
    'success' => true
]);
exit;
?>