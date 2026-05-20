<?php
session_start();

header('Content-Type: application/json');

require_once 'db_connect.php';

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access.']);
    exit;
}

$adminId       = (int) ($_SESSION['admin_id'] ?? 0);
$adminUsername = $_SESSION['admin_username'] ?? '';
$adminEmail    = $_SESSION['admin_email'] ?? '';

$electionType     = isset($_POST['election_type']) ? trim($_POST['election_type']) : '';
$courseCode       = isset($_POST['course_code']) ? trim($_POST['course_code']) : '';
$confirmationCode = isset($_POST['confirmation_code']) ? trim($_POST['confirmation_code']) : '';
$expectedCode     = isset($_POST['expected_code']) ? trim($_POST['expected_code']) : '';
$password         = isset($_POST['password']) ? $_POST['password'] : '';

if (!in_array($electionType, ['course', 'republic'], true)) {
    echo json_encode(['success' => false, 'message' => 'Invalid election type.']);
    exit;
}

if ($electionType === 'course' && !preg_match('/^[0-9]{2}$/', $courseCode)) {
    echo json_encode(['success' => false, 'message' => 'Department code is required for Course Council clearing.']);
    exit;
}

if ($confirmationCode === '' || $expectedCode === '' || strtoupper($confirmationCode) !== strtoupper($expectedCode)) {
    echo json_encode(['success' => false, 'message' => 'Confirmation code does not match.']);
    exit;
}

if ($password === '') {
    echo json_encode(['success' => false, 'message' => 'Please enter your admin password.']);
    exit;
}

$pwStmt = $conn->prepare("SELECT password_plain FROM admins WHERE admin_id = ? LIMIT 1");
$pwStmt->bind_param("i", $adminId);
$pwStmt->execute();
$pwResult = $pwStmt->get_result();
$pwRow = $pwResult ? $pwResult->fetch_assoc() : null;

if (!$pwRow || $password !== $pwRow['password_plain']) {
    echo json_encode(['success' => false, 'message' => 'Incorrect password.']);
    exit;
}

$schoolYearResult = $conn->query("SELECT school_year_id FROM school_years WHERE is_current = 1 LIMIT 1");
if (!$schoolYearResult || !$schoolYearRow = $schoolYearResult->fetch_assoc()) {
    echo json_encode(['success' => false, 'message' => 'No active school year.']);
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
    echo json_encode(['success' => false, 'message' => 'Election not found.']);
    exit;
}
$electionId = (int) $electionRow['election_id'];

$scheduleSql = "
    SELECT end_datetime
    FROM election_schedules
    WHERE election_id = ?
      AND " . ($electionType === 'republic' ? 'course_code IS NULL' : 'course_code = ?') . "
    ORDER BY end_datetime DESC
    LIMIT 1
";
if ($electionType === 'republic') {
    $scheduleStmt = $conn->prepare($scheduleSql);
    $scheduleStmt->bind_param("i", $electionId);
} else {
    $scheduleStmt = $conn->prepare($scheduleSql);
    $scheduleStmt->bind_param("is", $electionId, $courseCode);
}
$scheduleStmt->execute();
$scheduleResult = $scheduleStmt->get_result();
$scheduleRow = $scheduleResult ? $scheduleResult->fetch_assoc() : null;

if (!$scheduleRow) {
    echo json_encode(['success' => false, 'message' => 'No schedule exists for this scope, so it cannot be cleared. Set a schedule first or use the manual delete inside the management page.']);
    exit;
}

if (strtotime($scheduleRow['end_datetime']) > time()) {
    echo json_encode(['success' => false, 'message' => 'Election has not ended yet. Wait until ' . date('M j, Y h:i A', strtotime($scheduleRow['end_datetime'])) . ' before clearing.']);
    exit;
}

$courseAbbr = null;
if ($electionType === 'course') {
    $courseStmt = $conn->prepare("SELECT course_abbr FROM course_codes WHERE code = ? LIMIT 1");
    $courseStmt->bind_param("s", $courseCode);
    $courseStmt->execute();
    $courseResult = $courseStmt->get_result();
    if ($courseResult && $courseRow = $courseResult->fetch_assoc()) {
        $courseAbbr = $courseRow['course_abbr'];
    }
}

if ($electionType === 'course') {
    $countStmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM candidates WHERE election_id = ? AND course_code = ?");
    $countStmt->bind_param("is", $electionId, $courseCode);
} else {
    $countStmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM candidates WHERE election_id = ?");
    $countStmt->bind_param("i", $electionId);
}
$countStmt->execute();
$countResult = $countStmt->get_result();
$candidateCount = 0;
if ($countResult && $countRow = $countResult->fetch_assoc()) {
    $candidateCount = (int) $countRow['cnt'];
}

if ($candidateCount === 0) {
    echo json_encode(['success' => false, 'message' => 'There are no candidates to clear in this scope.']);
    exit;
}

$conn->begin_transaction();

try {
    if ($electionType === 'course') {
        $delChoices = "
            DELETE bc FROM ballot_choices bc
            INNER JOIN ballots b ON b.ballot_id = bc.ballot_id
            INNER JOIN students s ON s.student_id = b.student_id
            WHERE b.election_id = ? AND s.course_code = ?
        ";
        $stmt = $conn->prepare($delChoices);
        $stmt->bind_param("is", $electionId, $courseCode);
        $stmt->execute();

        $delPermits = "
            DELETE vp FROM voting_permits vp
            INNER JOIN ballots b ON b.ballot_id = vp.ballot_id
            INNER JOIN students s ON s.student_id = b.student_id
            WHERE b.election_id = ? AND s.course_code = ?
        ";
        $stmt = $conn->prepare($delPermits);
        $stmt->bind_param("is", $electionId, $courseCode);
        $stmt->execute();

        $delBallots = "
            DELETE b FROM ballots b
            INNER JOIN students s ON s.student_id = b.student_id
            WHERE b.election_id = ? AND s.course_code = ?
        ";
        $stmt = $conn->prepare($delBallots);
        $stmt->bind_param("is", $electionId, $courseCode);
        $stmt->execute();

        $delCandidates = "DELETE FROM candidates WHERE election_id = ? AND course_code = ?";
        $stmt = $conn->prepare($delCandidates);
        $stmt->bind_param("is", $electionId, $courseCode);
        $stmt->execute();
    } else {
        $delChoices = "
            DELETE bc FROM ballot_choices bc
            INNER JOIN ballots b ON b.ballot_id = bc.ballot_id
            WHERE b.election_id = ?
        ";
        $stmt = $conn->prepare($delChoices);
        $stmt->bind_param("i", $electionId);
        $stmt->execute();

        $delPermits = "
            DELETE vp FROM voting_permits vp
            INNER JOIN ballots b ON b.ballot_id = vp.ballot_id
            WHERE b.election_id = ?
        ";
        $stmt = $conn->prepare($delPermits);
        $stmt->bind_param("i", $electionId);
        $stmt->execute();

        $stmt = $conn->prepare("DELETE FROM ballots WHERE election_id = ?");
        $stmt->bind_param("i", $electionId);
        $stmt->execute();

        $stmt = $conn->prepare("DELETE FROM candidates WHERE election_id = ?");
        $stmt->bind_param("i", $electionId);
        $stmt->execute();
    }

    $logSql = "
        INSERT INTO candidate_clear_logs
            (election_id, election_code, course_code, course_abbr, admin_id, admin_username, admin_email, cleared_count, confirmation_code)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ";
    $logStmt = $conn->prepare($logSql);
    $courseCodeForLog = ($electionType === 'course') ? $courseCode : null;
    $courseAbbrForLog = ($electionType === 'course') ? $courseAbbr : null;
    $codeUpper = strtoupper($expectedCode);
    $logStmt->bind_param(
        "isssissis",
        $electionId,
        $electionType,
        $courseCodeForLog,
        $courseAbbrForLog,
        $adminId,
        $adminUsername,
        $adminEmail,
        $candidateCount,
        $codeUpper
    );
    $logStmt->execute();

    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => "Cleared {$candidateCount} candidate(s) and related ballots.",
        'clearedCount' => $candidateCount
    ]);
    exit;
} catch (Throwable $e) {
    $conn->rollback();
    echo json_encode(['success' => false, 'message' => 'Failed to clear candidates: ' . $e->getMessage()]);
    exit;
}
