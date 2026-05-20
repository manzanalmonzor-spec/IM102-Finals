<?php
session_start();

require_once 'db_connect.php';
require_once 'functions.php';

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'student') {
    header('Location: ../index.html');
    exit;
}

$type = isset($_GET['type']) ? trim($_GET['type']) : '';

if (!in_array($type, ['course', 'republic'], true)) {
    die('Invalid permit type.');
}

$studentId = $_SESSION['student_id'];
$studentName = $_SESSION['student_name'];
$studentCourse = $_SESSION['student_course'];
$studentYearLabel = $_SESSION['student_year_label'];

$schoolYear = [
    'id' => 0,
    'startYear' => 0,
    'endYear' => 0,
    'label' => ''
];

$schoolYearSql = "SELECT school_year_id, start_year, end_year FROM school_years WHERE is_current = 1 LIMIT 1";
$schoolYearResult = $conn->query($schoolYearSql);

if ($schoolYearResult && $schoolYearRow = $schoolYearResult->fetch_assoc()) {
    $schoolYear['id'] = (int) $schoolYearRow['school_year_id'];
    $schoolYear['startYear'] = (int) $schoolYearRow['start_year'];
    $schoolYear['endYear'] = (int) $schoolYearRow['end_year'];
    $schoolYear['label'] = 'S.Y. ' . $schoolYear['startYear'] . '-' . $schoolYear['endYear'];
}

$election = null;

$electionSql = "
    SELECT
        e.election_id,
        et.code,
        et.name
    FROM elections e
    INNER JOIN election_types et ON et.election_type_id = e.election_type_id
    WHERE e.school_year_id = ?
      AND et.code = ?
    LIMIT 1
";
$electionStmt = $conn->prepare($electionSql);
$electionStmt->bind_param("is", $schoolYear['id'], $type);
$electionStmt->execute();
$electionResult = $electionStmt->get_result();

if ($electionResult && $electionRow = $electionResult->fetch_assoc()) {
    $election = [
        'id' => (int) $electionRow['election_id'],
        'code' => $electionRow['code'],
        'name' => $electionRow['name']
    ];
}

if (!$election) {
    die('Election not found.');
}

$ballot = null;

$ballotSql = "
    SELECT
        b.ballot_id,
        b.transaction_hash,
        b.submitted_at,
        vp.permit_code,
        vp.verification_status
    FROM ballots b
    LEFT JOIN voting_permits vp ON vp.ballot_id = b.ballot_id
    WHERE b.election_id = ?
      AND b.student_id = ?
      AND b.status = 'submitted'
    LIMIT 1
";
$ballotStmt = $conn->prepare($ballotSql);
$ballotStmt->bind_param("is", $election['id'], $studentId);
$ballotStmt->execute();
$ballotResult = $ballotStmt->get_result();

if ($ballotResult && $ballotRow = $ballotResult->fetch_assoc()) {
    $ballot = [
        'id' => (int) $ballotRow['ballot_id'],
        'transactionHash' => $ballotRow['transaction_hash'],
        'submittedAt' => date('F j, Y h:i:s A', strtotime($ballotRow['submitted_at'])),
        'permitCode' => $ballotRow['permit_code'],
        'verificationStatus' => $ballotRow['verification_status']
    ];
}

if (!$ballot) {
    die('No submitted permit found for this election.');
}

$summary = [];
$votedCount = 0;
$abstainCount = 0;

$choiceSql = "
    SELECT
        p.title AS position_title,
        bc.is_abstain,
        c.full_name AS candidate_name
    FROM ballot_choices bc
    INNER JOIN positions p ON p.position_id = bc.position_id
    LEFT JOIN candidates c ON c.candidate_id = bc.candidate_id
    WHERE bc.ballot_id = ?
    ORDER BY p.sort_order ASC, p.position_id ASC
";
$choiceStmt = $conn->prepare($choiceSql);
$choiceStmt->bind_param("i", $ballot['id']);
$choiceStmt->execute();
$choiceResult = $choiceStmt->get_result();

while ($choiceResult && $row = $choiceResult->fetch_assoc()) {
    $choiceText = ((int) $row['is_abstain'] === 1) ? 'Abstained' : ($row['candidate_name'] ?: '—');

    if ((int) $row['is_abstain'] === 1) {
        $abstainCount++;
    } else {
        $votedCount++;
    }

    $summary[] = [
        'position' => $row['position_title'],
        'choice' => $choiceText,
        'abstained' => ((int) $row['is_abstain'] === 1)
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Printable Voting Permit - <?php echo escape($election['name']); ?></title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Crimson+Pro:wght@400;500;600;700;800;900&family=DM+Mono:wght@400;500;700&family=DM+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="../css/print-permit.css">
</head>
<body>
    <div class="print-toolbar no-print">
        <button type="button" class="toolbar-btn primary-btn" onclick="window.print()">Print Permit</button>
        <button type="button" class="toolbar-btn" onclick="window.close()">Close</button>
    </div>

    <div class="permit-sheet">
        <div class="permit-head">
            <div class="permit-badge">
                <img src="../images/logo.png" alt="SAC Logo">
            </div>

            <h1 class="permit-school">Saint Anthony's College</h1>
            <p class="permit-label">OFFICIAL VOTING PERMIT</p>

            <div class="permit-divider">
                <div class="permit-divider-line"></div>
                <div class="permit-divider-star">★</div>
                <div class="permit-divider-line"></div>
            </div>
        </div>

        <div class="permit-body">
            <div class="permit-section">
                <div class="permit-section-title">VOTER INFORMATION</div>

                <div class="permit-info-grid">
                    <div class="permit-info-item">
                        <div class="permit-info-label">Full Name</div>
                        <div class="permit-info-value"><?php echo escape($studentName); ?></div>
                    </div>

                    <div class="permit-info-item">
                        <div class="permit-info-label">Student ID</div>
                        <div class="permit-info-value"><?php echo escape($studentId); ?></div>
                    </div>

                    <div class="permit-info-item">
                        <div class="permit-info-label">Course & Year</div>
                        <div class="permit-info-value"><?php echo escape($studentCourse . ' — ' . $studentYearLabel); ?></div>
                    </div>

                    <div class="permit-info-item">
                        <div class="permit-info-label">Election Type</div>
                        <div class="permit-info-value"><?php echo escape($election['name']); ?></div>
                    </div>
                </div>
            </div>

            <div class="permit-section">
                <div class="permit-section-title">VERIFICATION</div>

                <div class="permit-info-grid">
                    <div class="permit-info-item">
                        <div class="permit-info-label">Transaction Hash</div>
                        <div class="permit-info-value mono"><?php echo escape($ballot['transactionHash']); ?></div>
                    </div>

                    <div class="permit-info-item">
                        <div class="permit-info-label">Timestamp</div>
                        <div class="permit-info-value"><?php echo escape($ballot['submittedAt']); ?></div>
                    </div>

                    <div class="permit-info-item">
                        <div class="permit-info-label">Permit Code</div>
                        <div class="permit-info-value"><?php echo escape($ballot['permitCode'] ?: '—'); ?></div>
                    </div>

                    <div class="permit-info-item">
                        <div class="permit-info-label">Status</div>
                        <div class="permit-info-value verified">
                            <?php echo strtoupper($ballot['verificationStatus']) === 'VERIFIED' ? '✓ VERIFIED & RECORDED' : escape(strtoupper($ballot['verificationStatus'])); ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="permit-seal">
                <img src="../images/logo.png" alt="SAC Logo" class="permit-seal-logo">

                <p class="permit-seal-text">
                    This document certifies that the above-named student has successfully cast their ballot for the
                    <?php echo escape($election['name']); ?> Election under <?php echo escape($schoolYear['label']); ?>.
                </p>
            </div>
        </div>
    </div>

    <script>
        window.addEventListener("load", function () {
            const params = new URLSearchParams(window.location.search);
            if (params.get("autoprint") === "1") {
                window.print();
            }
        });
    </script>
</body>
</html>