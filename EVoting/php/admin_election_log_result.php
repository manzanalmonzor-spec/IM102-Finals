<?php
session_start();

header('Content-Type: application/json');

require_once 'db_connect.php';

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access.']);
    exit;
}

$scheduleIdRaw = $_GET['schedule_id'] ?? $_POST['schedule_id'] ?? '';
if (!ctype_digit((string) $scheduleIdRaw)) {
    echo json_encode(['success' => false, 'message' => 'Invalid schedule id.']);
    exit;
}
$scheduleId = (int) $scheduleIdRaw;

$schedSql = "
    SELECT
        s.schedule_id,
        s.election_id,
        s.course_code,
        s.start_datetime,
        s.end_datetime,
        et.code AS election_code,
        et.election_type_id,
        cc.course_abbr
    FROM election_schedules s
    INNER JOIN elections e ON e.election_id = s.election_id
    INNER JOIN election_types et ON et.election_type_id = e.election_type_id
    LEFT JOIN course_codes cc ON cc.code = s.course_code
    WHERE s.schedule_id = ?
    LIMIT 1
";
$schedStmt = $conn->prepare($schedSql);
$schedStmt->bind_param("i", $scheduleId);
$schedStmt->execute();
$schedResult = $schedStmt->get_result();
$schedule = $schedResult ? $schedResult->fetch_assoc() : null;

if (!$schedule) {
    echo json_encode(['success' => false, 'message' => 'Schedule not found.']);
    exit;
}

$electionId    = (int) $schedule['election_id'];
$electionTypeId = (int) $schedule['election_type_id'];
$electionCode  = $schedule['election_code'];
$courseCode    = $schedule['course_code'];
$courseAbbr    = $schedule['course_abbr'];
$start         = $schedule['start_datetime'];
$end           = $schedule['end_datetime'];

$positionSql = "
    SELECT position_id, position_code, title, description, year_restrict, sort_order
    FROM positions
    WHERE election_type_id = ?
    ORDER BY sort_order ASC, position_id ASC
";
$positionStmt = $conn->prepare($positionSql);
$positionStmt->bind_param("i", $electionTypeId);
$positionStmt->execute();
$positionResult = $positionStmt->get_result();

$positions = [];
while ($row = $positionResult->fetch_assoc()) {
    $positions[] = [
        'id' => (int) $row['position_id'],
        'code' => $row['position_code'],
        'title' => $row['title'],
        'description' => $row['description'],
        'yearRestrict' => $row['year_restrict'] !== null ? (int) $row['year_restrict'] : null
    ];
}

if ($electionCode === 'course') {
    $candidateSql = "
        SELECT
            c.candidate_id,
            c.position_id,
            c.full_name,
            cc.course_abbr,
            c.partylist,
            c.motto
        FROM candidates c
        INNER JOIN course_codes cc ON cc.code = c.course_code
        WHERE c.election_id = ?
          AND c.status = 'active'
          AND cc.course_abbr = ?
        ORDER BY c.position_id ASC, c.full_name ASC
    ";
    $candidateStmt = $conn->prepare($candidateSql);
    $candidateStmt->bind_param("is", $electionId, $courseAbbr);
} else {
    $candidateSql = "
        SELECT
            c.candidate_id,
            c.position_id,
            c.full_name,
            cc.course_abbr,
            c.partylist,
            c.motto
        FROM candidates c
        INNER JOIN course_codes cc ON cc.code = c.course_code
        WHERE c.election_id = ?
          AND c.status = 'active'
        ORDER BY c.position_id ASC, c.full_name ASC
    ";
    $candidateStmt = $conn->prepare($candidateSql);
    $candidateStmt->bind_param("i", $electionId);
}
$candidateStmt->execute();
$candidateResult = $candidateStmt->get_result();

$candidatesByPosition = [];
while ($row = $candidateResult->fetch_assoc()) {
    $posKey = (string) ((int) $row['position_id']);
    if (!isset($candidatesByPosition[$posKey])) {
        $candidatesByPosition[$posKey] = [];
    }
    $candidatesByPosition[$posKey][] = [
        'id' => (int) $row['candidate_id'],
        'name' => $row['full_name'],
        'course' => $row['course_abbr'],
        'partylist' => $row['partylist'],
        'motto' => $row['motto']
    ];
}

if ($electionCode === 'course') {
    $voteSql = "
        SELECT
            bc.candidate_id,
            COUNT(bc.ballot_choice_id) AS total_votes
        FROM ballot_choices bc
        INNER JOIN ballots b ON b.ballot_id = bc.ballot_id
        INNER JOIN students s ON s.student_id = b.student_id
        WHERE b.election_id = ?
          AND b.status = 'submitted'
          AND b.submitted_at >= ?
          AND b.submitted_at <= ?
          AND bc.is_abstain = 0
          AND s.course_code = ?
        GROUP BY bc.candidate_id
    ";
    $voteStmt = $conn->prepare($voteSql);
    $voteStmt->bind_param("isss", $electionId, $start, $end, $courseCode);
} else {
    $voteSql = "
        SELECT
            bc.candidate_id,
            COUNT(bc.ballot_choice_id) AS total_votes
        FROM ballot_choices bc
        INNER JOIN ballots b ON b.ballot_id = bc.ballot_id
        WHERE b.election_id = ?
          AND b.status = 'submitted'
          AND b.submitted_at >= ?
          AND b.submitted_at <= ?
          AND bc.is_abstain = 0
        GROUP BY bc.candidate_id
    ";
    $voteStmt = $conn->prepare($voteSql);
    $voteStmt->bind_param("iss", $electionId, $start, $end);
}
$voteStmt->execute();
$voteResult = $voteStmt->get_result();

$votesByCandidate = [];
while ($row = $voteResult->fetch_assoc()) {
    $votesByCandidate[(int) $row['candidate_id']] = (int) $row['total_votes'];
}

if ($electionCode === 'course') {
    $ballotCountSql = "
        SELECT COUNT(*) AS cnt
        FROM ballots b
        INNER JOIN students s ON s.student_id = b.student_id
        WHERE b.election_id = ?
          AND b.status = 'submitted'
          AND b.submitted_at >= ?
          AND b.submitted_at <= ?
          AND s.course_code = ?
    ";
    $ballotCountStmt = $conn->prepare($ballotCountSql);
    $ballotCountStmt->bind_param("isss", $electionId, $start, $end, $courseCode);
} else {
    $ballotCountSql = "
        SELECT COUNT(*) AS cnt
        FROM ballots b
        WHERE b.election_id = ?
          AND b.status = 'submitted'
          AND b.submitted_at >= ?
          AND b.submitted_at <= ?
    ";
    $ballotCountStmt = $conn->prepare($ballotCountSql);
    $ballotCountStmt->bind_param("iss", $electionId, $start, $end);
}
$ballotCountStmt->execute();
$ballotCountRow = $ballotCountStmt->get_result()->fetch_assoc();
$totalBallots = (int) ($ballotCountRow['cnt'] ?? 0);

echo json_encode([
    'success' => true,
    'schedule' => [
        'scheduleId' => (int) $schedule['schedule_id'],
        'electionCode' => $electionCode,
        'courseCode' => $courseCode,
        'courseAbbr' => $courseAbbr,
        'startDatetime' => $start,
        'endDatetime' => $end
    ],
    'positions' => $positions,
    'candidates' => $candidatesByPosition,
    'votes' => $votesByCandidate,
    'totalBallots' => $totalBallots
]);
exit;
