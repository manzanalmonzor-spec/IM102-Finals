<?php
session_start();

header('Content-Type: application/json');

require_once 'db_connect.php';
require_once 'functions.php';

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'student') {
    echo json_encode([
        'success' => false,
        'message' => 'Unauthorized access.'
    ]);
    exit;
}

$rawInput = file_get_contents('php://input');
$data = json_decode($rawInput, true);

if (!is_array($data)) {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid request payload.'
    ]);
    exit;
}

$electionType = isset($data['election_type']) ? trim($data['election_type']) : '';
$choices = isset($data['choices']) && is_array($data['choices']) ? $data['choices'] : [];

if (!in_array($electionType, ['course', 'republic'], true)) {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid election type.'
    ]);
    exit;
}

if (count($choices) === 0) {
    echo json_encode([
        'success' => false,
        'message' => 'Please vote for or abstain from at least one position before submitting.'
    ]);
    exit;
}

$studentId = $_SESSION['student_id'];
$studentYearLevel = (int) $_SESSION['student_year_level'];
$studentCourse = isset($_SESSION['student_course']) ? $_SESSION['student_course'] : '';

function generateTransactionHash()
{
    return strtoupper(bin2hex(random_bytes(16)));
}

function generatePermitCode()
{
    return 'SAC-VP-' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(3)));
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
    SELECT
        e.election_id,
        e.is_open,
        et.election_type_id,
        et.name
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

if (!$electionResult || !$election = $electionResult->fetch_assoc()) {
    echo json_encode([
        'success' => false,
        'message' => 'Election not found.'
    ]);
    exit;
}

$electionId = (int) $election['election_id'];
$electionTypeId = (int) $election['election_type_id'];

if ((int) $election['is_open'] !== 1) {
    echo json_encode([
        'success' => false,
        'message' => 'Voting for this election is currently closed.'
    ]);
    exit;
}

$schedules = loadSchedules($conn, $schoolYearId);
$scheduleStatus = getStudentScheduleStatus($schedules, $electionType, $studentCourse);

if (!$scheduleStatus['hasSchedule']) {
    echo json_encode([
        'success' => false,
        'message' => 'No election schedule has been set for your group yet. Please wait for the administrator.'
    ]);
    exit;
}

if ($scheduleStatus['state'] === 'pending') {
    echo json_encode([
        'success' => false,
        'message' => 'Voting has not started yet. It opens on ' . date('F j, Y h:i A', strtotime($scheduleStatus['startDatetime'])) . '.'
    ]);
    exit;
}

if ($scheduleStatus['state'] === 'ended') {
    echo json_encode([
        'success' => false,
        'message' => 'Voting has already ended on ' . date('F j, Y h:i A', strtotime($scheduleStatus['endDatetime'])) . '.'
    ]);
    exit;
}

$cycleStart = $scheduleStatus['startDatetime'];

$existingBallotSql = "
    SELECT ballot_id
    FROM ballots
    WHERE election_id = ?
      AND student_id = ?
      AND status = 'submitted'
      AND submitted_at >= ?
    LIMIT 1
";
$existingBallotStmt = $conn->prepare($existingBallotSql);
$existingBallotStmt->bind_param("iss", $electionId, $studentId, $cycleStart);
$existingBallotStmt->execute();
$existingBallotResult = $existingBallotStmt->get_result();

if ($existingBallotResult && $existingBallotResult->fetch_assoc()) {
    echo json_encode([
        'success' => false,
        'message' => 'You have already submitted your ballot for this voting cycle.'
    ]);
    exit;
}

$allowedPositions = [];

if ($electionType === 'course') {
    $positionSql = "
        SELECT DISTINCT
            p.position_id,
            p.year_restrict
        FROM positions p
        INNER JOIN candidates c ON c.position_id = p.position_id
        INNER JOIN course_codes cc ON cc.code = c.course_code
        WHERE p.election_type_id = ?
          AND c.election_id = ?
          AND c.status = 'active'
          AND cc.course_abbr = ?
    ";
    $positionStmt = $conn->prepare($positionSql);
    $positionStmt->bind_param("iis", $electionTypeId, $electionId, $studentCourse);
} else {
    $positionSql = "
        SELECT DISTINCT
            p.position_id,
            p.year_restrict
        FROM positions p
        INNER JOIN candidates c ON c.position_id = p.position_id
        WHERE p.election_type_id = ?
          AND c.election_id = ?
          AND c.status = 'active'
    ";
    $positionStmt = $conn->prepare($positionSql);
    $positionStmt->bind_param("ii", $electionTypeId, $electionId);
}

$positionStmt->execute();
$positionResult = $positionStmt->get_result();

while ($row = $positionResult->fetch_assoc()) {
    $yearRestrict = $row['year_restrict'] !== null ? (int) $row['year_restrict'] : null;

    if ($yearRestrict === null || $yearRestrict === $studentYearLevel) {
        $allowedPositions[(int) $row['position_id']] = true;
    }
}

if (count($allowedPositions) === 0) {
    echo json_encode([
        'success' => false,
        'message' => 'No eligible ballot positions are available for you in this election.'
    ]);
    exit;
}

$candidateMap = [];

if ($electionType === 'course') {
    if ($studentCourse === '') {
        echo json_encode([
            'success' => false,
            'message' => 'Your department could not be determined. Contact the registrar.'
        ]);
        exit;
    }

    $candidateSql = "
        SELECT c.candidate_id, c.position_id
        FROM candidates c
        INNER JOIN course_codes cc ON cc.code = c.course_code
        WHERE c.election_id = ?
          AND c.status = 'active'
          AND cc.course_abbr = ?
    ";
    $candidateStmt = $conn->prepare($candidateSql);
    $candidateStmt->bind_param("is", $electionId, $studentCourse);
} else {
    $candidateSql = "
        SELECT candidate_id, position_id
        FROM candidates
        WHERE election_id = ?
          AND status = 'active'
    ";
    $candidateStmt = $conn->prepare($candidateSql);
    $candidateStmt->bind_param("i", $electionId);
}

$candidateStmt->execute();
$candidateResult = $candidateStmt->get_result();

while ($row = $candidateResult->fetch_assoc()) {
    $candidateMap[(int) $row['candidate_id']] = (int) $row['position_id'];
}

$validatedChoices = [];

foreach ($choices as $positionId => $value) {
    if (!preg_match('/^\d+$/', (string) $positionId)) {
        continue;
    }

    $positionId = (int) $positionId;

    if (!isset($allowedPositions[$positionId])) {
        echo json_encode([
            'success' => false,
            'message' => 'One or more selected positions are invalid for your ballot.'
        ]);
        exit;
    }

    if ($value === '__ABSTAIN__') {
        $validatedChoices[$positionId] = [
            'candidate_id' => null,
            'is_abstain' => 1
        ];
        continue;
    }

    if (!is_numeric($value)) {
        echo json_encode([
            'success' => false,
            'message' => 'One or more candidate selections are invalid.'
        ]);
        exit;
    }

    $candidateId = (int) $value;

    if (!isset($candidateMap[$candidateId]) || $candidateMap[$candidateId] !== $positionId) {
        echo json_encode([
            'success' => false,
            'message' => 'One or more candidate selections do not match the selected positions.'
        ]);
        exit;
    }

    $validatedChoices[$positionId] = [
        'candidate_id' => $candidateId,
        'is_abstain' => 0
    ];
}

if (count($validatedChoices) === 0) {
    echo json_encode([
        'success' => false,
        'message' => 'Please vote for or abstain from at least one valid position before submitting.'
    ]);
    exit;
}

$transactionHash = generateTransactionHash();
$permitCode = generatePermitCode();
$submittedAt = date('Y-m-d H:i:s');

$conn->begin_transaction();

try {
    $ballotInsertSql = "
        INSERT INTO ballots (election_id, student_id, transaction_hash, submitted_at, status)
        VALUES (?, ?, ?, ?, 'submitted')
    ";
    $ballotInsertStmt = $conn->prepare($ballotInsertSql);
    $ballotInsertStmt->bind_param("isss", $electionId, $studentId, $transactionHash, $submittedAt);
    @$ballotInsertStmt->execute();

    if ((int) $ballotInsertStmt->errno === 1062) {
        $conn->rollback();
        echo json_encode([
            'success' => false,
            'message' => 'The database is blocking a new ballot for this student because of the legacy unique index on ballots(election_id, student_id). Run: ALTER TABLE ballots DROP INDEX uq_ballot_per_student_per_election; — then try again.'
        ]);
        exit;
    }

    $ballotId = $conn->insert_id;

    $choiceInsertSql = "
        INSERT INTO ballot_choices (ballot_id, position_id, candidate_id, is_abstain)
        VALUES (?, ?, ?, ?)
    ";
    $choiceInsertStmt = $conn->prepare($choiceInsertSql);

    foreach ($validatedChoices as $positionId => $choice) {
        $candidateId = $choice['candidate_id'];
        $isAbstain = $choice['is_abstain'];

        if ($candidateId === null) {
            $choiceInsertStmt->bind_param("iisi", $ballotId, $positionId, $candidateId, $isAbstain);
        } else {
            $choiceInsertStmt->bind_param("iiii", $ballotId, $positionId, $candidateId, $isAbstain);
        }

        $choiceInsertStmt->execute();
    }

    $permitInsertSql = "
        INSERT INTO voting_permits (ballot_id, permit_code, issued_at, verification_status)
        VALUES (?, ?, ?, 'verified')
    ";
    $permitInsertStmt = $conn->prepare($permitInsertSql);
    $permitInsertStmt->bind_param("iss", $ballotId, $permitCode, $submittedAt);
    $permitInsertStmt->execute();

    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Ballot submitted successfully.',
        'txHash' => $transactionHash,
        'permitCode' => $permitCode,
        'timestamp' => date('F j, Y h:i:s A', strtotime($submittedAt))
    ]);
    exit;
} catch (mysqli_sql_exception $e) {
    $conn->rollback();

    if ((int) $e->getCode() === 1062) {
        echo json_encode([
            'success' => false,
            'message' => 'A previous ballot still exists in the database for this cycle. Ask your admin to drop the legacy unique index on ballots(election_id, student_id) so new cycles can record a fresh ballot.'
        ]);
        exit;
    }

    echo json_encode([
        'success' => false,
        'message' => 'Failed to submit ballot: ' . $e->getMessage()
    ]);
    exit;
} catch (Throwable $e) {
    $conn->rollback();

    echo json_encode([
        'success' => false,
        'message' => 'Failed to submit ballot. Please try again.'
    ]);
    exit;
}
?>