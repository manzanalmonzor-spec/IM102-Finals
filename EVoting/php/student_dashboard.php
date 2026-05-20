<?php
session_start();

require_once 'db_connect.php';
require_once 'functions.php';

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'student') {
    header('Location: ../index.html');
    exit;
}

$user = [
    'name' => $_SESSION['student_name'],
    'studentId' => $_SESSION['student_id'],
    'course' => $_SESSION['student_course'],
    'yearLevel' => (int) $_SESSION['student_year_level'],
    'yearLabel' => $_SESSION['student_year_label']
];

$schoolYear = [
    'id' => 0,
    'startYear' => 0,
    'endYear' => 0,
    'label' => ''
];

$schoolYearQuery = "SELECT school_year_id, start_year, end_year FROM school_years WHERE is_current = 1 LIMIT 1";
$schoolYearResult = $conn->query($schoolYearQuery);

if ($schoolYearResult && $schoolYearRow = $schoolYearResult->fetch_assoc()) {
    $schoolYear['id'] = (int) $schoolYearRow['school_year_id'];
    $schoolYear['startYear'] = (int) $schoolYearRow['start_year'];
    $schoolYear['endYear'] = (int) $schoolYearRow['end_year'];
    $schoolYear['label'] = 'S.Y. ' . $schoolYear['startYear'] . '-' . $schoolYear['endYear'];
}

$elections = [
    'course' => [
        'electionId' => 0,
        'title' => 'Department Vote',
        'isOpen' => false,
        'done' => false,
        'txHash' => null,
        'timestamp' => null,
        'permitCode' => null,
        'schedule' => null
    ],
    'republic' => [
        'electionId' => 0,
        'title' => 'Student Republic',
        'isOpen' => false,
        'done' => false,
        'txHash' => null,
        'timestamp' => null,
        'permitCode' => null,
        'schedule' => null
    ]
];

$positions = [
    'course' => [],
    'republic' => []
];

$candidates = [
    'course' => [],
    'republic' => []
];

$votes = [
    'course' => [],
    'republic' => []
];

if ($schoolYear['id'] > 0) {
    $allSchedules = loadSchedules($conn, $schoolYear['id']);
    foreach (['course', 'republic'] as $code) {
        $elections[$code]['schedule'] = getStudentScheduleStatus($allSchedules, $code, $user['course']);
    }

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
    $electionStmt->bind_param("i", $schoolYear['id']);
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

    $positionSql = "
        SELECT
            et.code,
            p.position_id,
            p.position_code,
            p.title,
            p.description,
            p.year_restrict,
            p.sort_order
        FROM positions p
        INNER JOIN election_types et ON et.election_type_id = p.election_type_id
        ORDER BY et.election_type_id ASC, p.sort_order ASC, p.position_id ASC
    ";
    $positionResult = $conn->query($positionSql);

    if ($positionResult) {
        while ($row = $positionResult->fetch_assoc()) {
            $code = $row['code'];

            if (!isset($positions[$code])) {
                continue;
            }

            $positions[$code][] = [
                'id' => (int) $row['position_id'],
                'code' => $row['position_code'],
                'title' => $row['title'],
                'description' => $row['description'],
                'yearRestrict' => $row['year_restrict'] !== null ? (int) $row['year_restrict'] : null
            ];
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
          AND (et.code != 'course' OR cc.course_abbr = ?)
        ORDER BY et.election_type_id ASC, c.position_id ASC, c.full_name ASC
    ";
    $candidateStmt = $conn->prepare($candidateSql);
    $candidateStmt->bind_param("is", $schoolYear['id'], $user['course']);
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

    $ballotSql = "
        SELECT
            et.code,
            b.ballot_id,
            b.transaction_hash,
            b.submitted_at,
            vp.permit_code
        FROM ballots b
        INNER JOIN elections e ON e.election_id = b.election_id
        INNER JOIN election_types et ON et.election_type_id = e.election_type_id
        LEFT JOIN voting_permits vp ON vp.ballot_id = b.ballot_id
        WHERE e.school_year_id = ?
          AND b.student_id = ?
          AND b.status = 'submitted'
    ";
    $ballotStmt = $conn->prepare($ballotSql);
    $ballotStmt->bind_param("is", $schoolYear['id'], $user['studentId']);
    $ballotStmt->execute();
    $ballotResult = $ballotStmt->get_result();

    while ($row = $ballotResult->fetch_assoc()) {
        $code = $row['code'];

        if (!isset($elections[$code])) {
            continue;
        }

        $cycleStart = isset($elections[$code]['schedule']['startDatetime'])
            ? $elections[$code]['schedule']['startDatetime']
            : null;

        if ($cycleStart && strtotime($row['submitted_at']) < strtotime($cycleStart)) {
            continue;
        }

        $elections[$code]['done'] = true;
        $elections[$code]['txHash'] = $row['transaction_hash'];
        $elections[$code]['timestamp'] = date('F j, Y h:i:s A', strtotime($row['submitted_at']));
        $elections[$code]['permitCode'] = $row['permit_code'];
    }

    $choiceSql = "
        SELECT
            et.code,
            bc.position_id,
            bc.candidate_id,
            bc.is_abstain,
            b.submitted_at
        FROM ballot_choices bc
        INNER JOIN ballots b ON b.ballot_id = bc.ballot_id
        INNER JOIN elections e ON e.election_id = b.election_id
        INNER JOIN election_types et ON et.election_type_id = e.election_type_id
        WHERE e.school_year_id = ?
          AND b.student_id = ?
          AND b.status = 'submitted'
    ";
    $choiceStmt = $conn->prepare($choiceSql);
    $choiceStmt->bind_param("is", $schoolYear['id'], $user['studentId']);
    $choiceStmt->execute();
    $choiceResult = $choiceStmt->get_result();

    while ($row = $choiceResult->fetch_assoc()) {
        $code = $row['code'];
        $positionId = (string) ((int) $row['position_id']);

        $cycleStart = isset($elections[$code]['schedule']['startDatetime'])
            ? $elections[$code]['schedule']['startDatetime']
            : null;

        if ($cycleStart && strtotime($row['submitted_at']) < strtotime($cycleStart)) {
            continue;
        }

        if ((int) $row['is_abstain'] === 1) {
            $votes[$code][$positionId] = '__ABSTAIN__';
        } else {
            $votes[$code][$positionId] = (int) $row['candidate_id'];
        }
    }
}

$appData = [
    'user' => $user,
    'schoolYear' => $schoolYear,
    'elections' => $elections,
    'positions' => $positions,
    'candidates' => $candidates,
    'votes' => $votes,
    'serverTime' => date('Y-m-d H:i:s')
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Voting Page - SAC E-Voting</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Crimson+Pro:wght@400;500;600;700;800;900&family=DM+Mono:wght@400;500;700&family=DM+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="../css/voting.css">
</head>
<body class="v-body">
    <header class="v-head">
        <div class="v-head-in">
            <div class="v-head-left">
                <div class="v-logo">
                    <img src="../images/logo.png" alt="SAC Logo">
                </div>
                <div>
                    <h1 class="v-title">SAC E-Voting System</h1>
                    <p class="v-subtitle"><?php echo escape($schoolYear['label']); ?> Election</p>
                </div>
            </div>

            <div class="v-head-right">
                <div class="v-profile-card">
                    <div class="v-profile-avatar"><?php echo escape(substr($user['name'], 0, 1)); ?></div>
                    <div class="v-profile-info">
                        <div class="v-profile-name"><?php echo escape($user['name']); ?></div>
                        <div class="v-profile-course"><?php echo escape($user['course']); ?> · <?php echo escape($user['yearLabel']); ?> Level</div>
                        <div class="v-profile-id">ID: <?php echo escape($user['studentId']); ?></div>
                    </div>
                </div>

                <a href="logout.php" class="v-logout-btn">Logout</a>
            </div>
        </div>
    </header>

    <main class="v-main">
        <div class="v-tabs">
            <button class="v-tab-btn active" data-tab="course">Department Vote (<?php echo escape($user['course']); ?>)</button>
            <button class="v-tab-btn" data-tab="republic">Student Republic</button>
        </div>

        <div id="statusArea"></div>
        <div id="contentArea"></div>
    </main>

    <footer class="v-footer">© 2026 Saint Anthony's College — Web-Based Decentralized E-Voting System</footer>

    <div id="modalRoot"></div>

    <script>
        const APP_DATA = <?php echo json_encode($appData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    </script>
    <script src="../javascript/voting.js"></script>
</body>
</html>