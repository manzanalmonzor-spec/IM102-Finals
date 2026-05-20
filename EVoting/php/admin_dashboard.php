<?php
session_start();

require_once 'db_connect.php';
require_once 'functions.php';

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: ../index.html');
    exit;
}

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

$courses = [];
$courseQuery = "SELECT code, course_abbr FROM course_codes ORDER BY course_abbr ASC";
$courseResult = $conn->query($courseQuery);

if ($courseResult) {
    while ($row = $courseResult->fetch_assoc()) {
        $courses[] = [
            'code' => $row['code'],
            'abbr' => $row['course_abbr']
        ];
    }
}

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

$schedules = [
    'course' => [],
    'republic' => []
];

$clearLogs = [];

if ($schoolYear['id'] > 0) {
    $schedules = loadSchedules($conn, $schoolYear['id']);
    $clearLogs = loadClearLogs($conn, $schoolYear['id']);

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
        ORDER BY et.election_type_id ASC, c.position_id ASC, c.full_name ASC
    ";
    $candidateStmt = $conn->prepare($candidateSql);
    $candidateStmt->bind_param("i", $schoolYear['id']);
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
        WHERE e.school_year_id = ?
          AND c.status = 'active'
        GROUP BY et.code, c.position_id, c.candidate_id
        ORDER BY et.code ASC, c.position_id ASC, c.candidate_id ASC
    ";
    $voteStmt = $conn->prepare($voteSql);
    $voteStmt->bind_param("i", $schoolYear['id']);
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
}

$appData = [
    'admin' => [
        'id' => $_SESSION['admin_id'],
        'name' => $_SESSION['admin_name'],
        'username' => $_SESSION['admin_username']
    ],
    'schoolYear' => $schoolYear,
    'courses' => $courses,
    'elections' => $elections,
    'positions' => $positions,
    'candidates' => $candidates,
    'votes' => $votes,
    'schedules' => $schedules,
    'clearLogs' => $clearLogs,
    'serverTime' => date('Y-m-d H:i:s')
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - SAC E-Voting</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Crimson+Pro:wght@400;500;600;700;800;900&family=DM+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="../css/admin.css">
</head>
<body class="admin-body">
    <div class="admin-layout">
        <aside class="admin-sidebar">
            <div class="admin-sidebar-top">
                <div class="admin-logo-box">
                    <img src="../images/logo.png" alt="SAC Logo">
                </div>
                <div>
                    <div class="admin-sidebar-title">Admin Panel</div>
                    <div class="admin-sidebar-role">Election Manager</div>
                </div>
            </div>

            <nav class="admin-sidebar-nav">
                <div class="admin-nav-section">ELECTION TYPE</div>

                <button class="admin-nav-btn active" data-nav="course">
                    <span class="admin-nav-icon">👥</span>
                    <span>Course Council</span>
                </button>

                <button class="admin-nav-btn" data-nav="republic">
                    <span class="admin-nav-icon">👑</span>
                    <span>Student Republic</span>
                </button>

                <div class="admin-nav-section space-top">ANALYTICS</div>

                <button class="admin-nav-btn" data-nav="results">
                    <span class="admin-nav-icon">📊</span>
                    <span>Live Results</span>
                </button>

                <div class="admin-nav-section space-top">CONFIGURATION</div>

                <button class="admin-nav-btn" data-nav="settings">
                    <span class="admin-nav-icon">⚙</span>
                    <span>Election Schedule</span>
                </button>
            </nav>

            <div class="admin-sidebar-bottom">
                <a href="logout.php" class="admin-signout-btn">Sign Out</a>
            </div>
        </aside>

        <main class="admin-main">
            <header class="admin-topbar">
                <div>
                    <h1 class="admin-page-title" id="pageTitle">Course Council Election</h1>
                    <p class="admin-page-subtitle" id="pageSubtitle">Manage candidates and monitor elections</p>
                </div>

                <div class="admin-top-actions">
                    <div class="admin-pill" id="candidatePill">0 Candidates</div>
                    <div class="admin-pill" id="votePill">0 Votes</div>
                    <button class="admin-toggle-btn" id="toggleElectionBtn">● Voting Open</button>
                </div>
            </header>

            <section id="adminContent"></section>
        </main>
    </div>

    <div id="adminModalRoot"></div>

    <script>
        const ADMIN_APP_DATA = <?php echo json_encode($appData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    </script>
    <script src="../javascript/admin.js"></script>
</body>
</html>