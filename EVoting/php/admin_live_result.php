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

$schoolYearSql = "SELECT school_year_id, start_year, end_year FROM school_years WHERE is_current = 1 LIMIT 1";
$schoolYearResult = $conn->query($schoolYearSql);

if (!$schoolYearResult || !$schoolYearRow = $schoolYearResult->fetch_assoc()) {
    echo json_encode([
        'success' => false,
        'message' => 'No active school year found.'
    ]);
    exit;
}

$schoolYearId = (int) $schoolYearRow['school_year_id'];

$elections = [
    'course' => [
        'electionId' => 0,
        'title' => 'Course Council',
        'isOpen' => false
    ],
    'republic' => [
        'electionId' => 0,
        'title' => 'Student Republic',
        'isOpen' => false
    ]
];

$candidates = [
    'course' => [],
    'republic' => []
];

$votes = [
    'course' => [],
    'republic' => []
];

$electionSql = "
    SELECT
        e.election_id,
        e.is_open,
        et.code,
        et.name
    FROM elections e
    INNER JOIN election_types et ON et.election_type_id = e.election_type_id
    WHERE e.school_year_id = ?
    ORDER BY e.election_id ASC
";
$electionStmt = $conn->prepare($electionSql);
$electionStmt->bind_param("i", $schoolYearId);
$electionStmt->execute();
$electionResult = $electionStmt->get_result();

while ($row = $electionResult->fetch_assoc()) {
    $code = $row['code'];

    if (isset($elections[$code])) {
        $elections[$code]['electionId'] = (int) $row['election_id'];
        $elections[$code]['title'] = $row['name'];
        $elections[$code]['isOpen'] = (bool) $row['is_open'];
    }
}

$candidateSql = "
    SELECT
        et.code,
        c.position_id,
        c.candidate_id,
        c.full_name,
        cc.course_abbr AS course,
        c.partylist,
        c.motto
    FROM candidates c
    INNER JOIN elections e ON e.election_id = c.election_id
    INNER JOIN election_types et ON et.election_type_id = e.election_type_id
    INNER JOIN course_codes cc ON cc.code = c.course_code
    WHERE e.school_year_id = ?
      AND c.status = 'active'
    ORDER BY et.election_type_id ASC, c.position_id ASC, c.full_name ASC
";
$candidateStmt = $conn->prepare($candidateSql);
$candidateStmt->bind_param("i", $schoolYearId);
$candidateStmt->execute();
$candidateResult = $candidateStmt->get_result();

while ($row = $candidateResult->fetch_assoc()) {
    $code = $row['code'];
    $positionId = (string) ((int) $row['position_id']);

    if (!isset($candidates[$code][$positionId])) {
        $candidates[$code][$positionId] = [];
    }

    $candidates[$code][$positionId][] = [
        'id' => (int) $row['candidate_id'],
        'name' => $row['full_name'],
        'course' => $row['course'],
        'partylist' => $row['partylist'],
        'motto' => $row['motto']
    ];
}

$voteSql = "
    SELECT
        et.code,
        c.position_id,
        c.candidate_id,
        COUNT(bc.ballot_choice_id) AS total_votes
    FROM candidates c
    INNER JOIN elections e ON e.election_id = c.election_id
    INNER JOIN election_types et ON et.election_type_id = e.election_type_id
    LEFT JOIN ballot_choices bc
        ON bc.candidate_id = c.candidate_id
       AND bc.is_abstain = 0
    LEFT JOIN ballots b
        ON b.ballot_id = bc.ballot_id
    LEFT JOIN students s
        ON s.student_id = b.student_id
    LEFT JOIN election_schedules es
        ON es.election_id = e.election_id
       AND (
            (et.code = 'republic' AND es.course_code IS NULL)
            OR (et.code = 'course' AND es.course_code = s.course_code)
       )
    WHERE e.school_year_id = ?
      AND c.status = 'active'
      AND (
            bc.ballot_choice_id IS NULL
            OR es.start_datetime IS NULL
            OR b.submitted_at >= es.start_datetime
      )
    GROUP BY et.code, c.position_id, c.candidate_id
    ORDER BY et.code ASC, c.position_id ASC, c.candidate_id ASC
";
$voteStmt = $conn->prepare($voteSql);
$voteStmt->bind_param("i", $schoolYearId);
$voteStmt->execute();
$voteResult = $voteStmt->get_result();

while ($row = $voteResult->fetch_assoc()) {
    $code = $row['code'];
    $positionId = (string) ((int) $row['position_id']);
    $candidateId = (string) ((int) $row['candidate_id']);

    if (!isset($votes[$code][$positionId])) {
        $votes[$code][$positionId] = [];
    }

    $votes[$code][$positionId][$candidateId] = (int) $row['total_votes'];
}

$schedules = loadSchedules($conn, $schoolYearId);
$clearLogs = loadClearLogs($conn, $schoolYearId);

echo json_encode([
    'success' => true,
    'refreshedAt' => date('F j, Y h:i:s A'),
    'elections' => $elections,
    'candidates' => $candidates,
    'votes' => $votes,
    'schedules' => $schedules,
    'clearLogs' => $clearLogs,
    'serverTime' => date('Y-m-d H:i:s')
]);
exit;
?>