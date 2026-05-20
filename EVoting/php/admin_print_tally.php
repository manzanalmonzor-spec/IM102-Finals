<?php
session_start();

require_once 'db_connect.php';
require_once 'functions.php';

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: ../index.html');
    exit;
}

$scheduleIdRaw = $_GET['schedule_id'] ?? '';
if (!ctype_digit((string) $scheduleIdRaw)) {
    die('Invalid schedule id.');
}
$scheduleId = (int) $scheduleIdRaw;

$scheduleSql = "
    SELECT
        s.schedule_id,
        s.election_id,
        s.course_code,
        s.start_datetime,
        s.end_datetime,
        et.code AS election_code,
        et.name AS election_name,
        cc.course_abbr,
        sy.school_year_id,
        sy.start_year,
        sy.end_year
    FROM election_schedules s
    INNER JOIN elections e ON e.election_id = s.election_id
    INNER JOIN election_types et ON et.election_type_id = e.election_type_id
    LEFT JOIN course_codes cc ON cc.code = s.course_code
    INNER JOIN school_years sy ON sy.school_year_id = e.school_year_id
    WHERE s.schedule_id = ?
    LIMIT 1
";
$scheduleStmt = $conn->prepare($scheduleSql);
$scheduleStmt->bind_param("i", $scheduleId);
$scheduleStmt->execute();
$scheduleResult = $scheduleStmt->get_result();
$schedule = $scheduleResult ? $scheduleResult->fetch_assoc() : null;

if (!$schedule) {
    die('Schedule not found.');
}

$electionId   = (int) $schedule['election_id'];
$electionType = $schedule['election_code'];
$electionName = $schedule['election_name'];
$courseCode   = $schedule['course_code'];
$courseAbbr   = $schedule['course_abbr'];
$startDt      = $schedule['start_datetime'];
$endDt        = $schedule['end_datetime'];
$schoolYearId    = (int) $schedule['school_year_id'];
$schoolYearLabel = 'S.Y. ' . $schedule['start_year'] . '-' . $schedule['end_year'];

if ($electionType === 'course') {
    $candidateSql = "
        SELECT
            p.position_id,
            p.title AS position_title,
            p.sort_order,
            c.candidate_id,
            c.full_name,
            cc.course_abbr,
            c.partylist,
            COALESCE((
                SELECT COUNT(*)
                FROM ballot_choices bc
                INNER JOIN ballots b ON b.ballot_id = bc.ballot_id
                INNER JOIN students s ON s.student_id = b.student_id
                WHERE bc.candidate_id = c.candidate_id
                  AND bc.is_abstain = 0
                  AND b.election_id = ?
                  AND b.status = 'submitted'
                  AND b.submitted_at >= ?
                  AND b.submitted_at <= ?
                  AND s.course_code = ?
            ), 0) AS total_votes
        FROM candidates c
        INNER JOIN positions p ON p.position_id = c.position_id
        INNER JOIN course_codes cc ON cc.code = c.course_code
        WHERE c.election_id = ?
          AND c.status = 'active'
          AND c.course_code = ?
        ORDER BY p.sort_order ASC, p.position_id ASC, total_votes DESC, c.full_name ASC
    ";
    $candidateStmt = $conn->prepare($candidateSql);
    $candidateStmt->bind_param("isssis", $electionId, $startDt, $endDt, $courseCode, $electionId, $courseCode);
} else {
    $candidateSql = "
        SELECT
            p.position_id,
            p.title AS position_title,
            p.sort_order,
            c.candidate_id,
            c.full_name,
            cc.course_abbr,
            c.partylist,
            COALESCE((
                SELECT COUNT(*)
                FROM ballot_choices bc
                INNER JOIN ballots b ON b.ballot_id = bc.ballot_id
                WHERE bc.candidate_id = c.candidate_id
                  AND bc.is_abstain = 0
                  AND b.election_id = ?
                  AND b.status = 'submitted'
                  AND b.submitted_at >= ?
                  AND b.submitted_at <= ?
            ), 0) AS total_votes
        FROM candidates c
        INNER JOIN positions p ON p.position_id = c.position_id
        INNER JOIN course_codes cc ON cc.code = c.course_code
        WHERE c.election_id = ?
          AND c.status = 'active'
        ORDER BY p.sort_order ASC, p.position_id ASC, total_votes DESC, c.full_name ASC
    ";
    $candidateStmt = $conn->prepare($candidateSql);
    $candidateStmt->bind_param("issi", $electionId, $startDt, $endDt, $electionId);
}
$candidateStmt->execute();
$candidateResult = $candidateStmt->get_result();

$grouped = [];
while ($row = $candidateResult->fetch_assoc()) {
    $pid = (int) $row['position_id'];
    if (!isset($grouped[$pid])) {
        $grouped[$pid] = [
            'title' => $row['position_title'],
            'candidates' => []
        ];
    }
    $grouped[$pid]['candidates'][] = $row;
}

$abstainSql = "
    SELECT bc.position_id, COUNT(*) AS abstain_count
    FROM ballot_choices bc
    INNER JOIN ballots b ON b.ballot_id = bc.ballot_id
    " . ($electionType === 'course' ? "INNER JOIN students s ON s.student_id = b.student_id" : "") . "
    WHERE b.election_id = ?
      AND b.status = 'submitted'
      AND b.submitted_at >= ?
      AND b.submitted_at <= ?
      AND bc.is_abstain = 1
      " . ($electionType === 'course' ? "AND s.course_code = ?" : "") . "
    GROUP BY bc.position_id
";
$abstainStmt = $conn->prepare($abstainSql);
if ($electionType === 'course') {
    $abstainStmt->bind_param("isss", $electionId, $startDt, $endDt, $courseCode);
} else {
    $abstainStmt->bind_param("iss", $electionId, $startDt, $endDt);
}
$abstainStmt->execute();
$abstainResult = $abstainStmt->get_result();
$abstainMap = [];
while ($row = $abstainResult->fetch_assoc()) {
    $abstainMap[(int) $row['position_id']] = (int) $row['abstain_count'];
}

$totalBallotsSql = "
    SELECT COUNT(*) AS total_ballots
    FROM ballots b
    " . ($electionType === 'course' ? "INNER JOIN students s ON s.student_id = b.student_id" : "") . "
    WHERE b.election_id = ?
      AND b.status = 'submitted'
      AND b.submitted_at >= ?
      AND b.submitted_at <= ?
      " . ($electionType === 'course' ? "AND s.course_code = ?" : "") . "
";
$totalStmt = $conn->prepare($totalBallotsSql);
if ($electionType === 'course') {
    $totalStmt->bind_param("isss", $electionId, $startDt, $endDt, $courseCode);
} else {
    $totalStmt->bind_param("iss", $electionId, $startDt, $endDt);
}
$totalStmt->execute();
$totalResult = $totalStmt->get_result();
$totalBallots = 0;
if ($totalResult && $totalRow = $totalResult->fetch_assoc()) {
    $totalBallots = (int) $totalRow['total_ballots'];
}

$scopeLabel = $electionType === 'republic' ? 'All Students' : ($courseAbbr ?? '—');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Tally — <?php echo escape($electionName . ' (' . $scopeLabel . ')'); ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Crimson+Pro:wght@400;500;600;700;800;900&family=DM+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: 'DM Sans', system-ui, sans-serif;
            background: #f5f3f0;
            color: #1a1410;
            padding: 24px;
        }
        .tally-page {
            max-width: 880px;
            margin: 0 auto;
            background: #fff;
            border: 1px solid #ede8e3;
            border-radius: 18px;
            padding: 36px 44px;
            box-shadow: 0 8px 24px rgba(0,0,0,0.06);
        }
        .tally-head {
            text-align: center;
            border-bottom: 2px solid #7f1d1d;
            padding-bottom: 18px;
            margin-bottom: 22px;
        }
        .tally-head img {
            width: 64px;
            height: 64px;
            border-radius: 50%;
            margin-bottom: 10px;
        }
        .tally-school {
            margin: 0;
            font-family: 'Crimson Pro', Georgia, serif;
            font-size: 22px;
            font-weight: 800;
            color: #7f1d1d;
        }
        .tally-subtitle {
            margin: 4px 0 0;
            font-size: 12px;
            letter-spacing: 3px;
            color: #6b6560;
            text-transform: uppercase;
        }
        .tally-meta {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 12px 24px;
            margin-bottom: 24px;
            font-size: 13px;
        }
        .tally-meta-item label {
            display: block;
            font-size: 10px;
            font-weight: 800;
            color: #a09a94;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            margin-bottom: 3px;
        }
        .tally-meta-item span {
            font-weight: 600;
            color: #1a1410;
        }
        .tally-position {
            margin-bottom: 22px;
            border: 1px solid #ede8e3;
            border-radius: 12px;
            overflow: hidden;
        }
        .tally-position h3 {
            margin: 0;
            padding: 12px 18px;
            font-family: 'Crimson Pro', Georgia, serif;
            font-size: 16px;
            color: #fff;
            background: linear-gradient(135deg, #7f1d1d, #991b1b);
        }
        .tally-table {
            width: 100%;
            border-collapse: collapse;
        }
        .tally-table th, .tally-table td {
            text-align: left;
            padding: 10px 16px;
            border-bottom: 1px solid #f5f0eb;
            font-size: 13px;
        }
        .tally-table th {
            font-size: 10px;
            text-transform: uppercase;
            letter-spacing: 1.5px;
            color: #a09a94;
            background: #fdf8ef;
            font-weight: 800;
        }
        .tally-table td.votes {
            text-align: right;
            font-weight: 800;
            color: #7f1d1d;
            font-family: 'Crimson Pro', Georgia, serif;
            font-size: 16px;
        }
        .tally-table tr.top-row td {
            background: rgba(184, 134, 11, 0.08);
        }
        .tally-table tr.top-row td.votes {
            color: #b8860b;
        }
        .tally-abstain {
            padding: 8px 16px;
            background: #f7f5f2;
            font-size: 11px;
            color: #6b6560;
            text-align: right;
            border-top: 1px solid #f5f0eb;
        }
        .tally-summary {
            margin-top: 18px;
            padding: 14px 18px;
            background: #fdf8ef;
            border: 1px solid #f5e6c8;
            border-radius: 10px;
            font-size: 13px;
            color: #6b6560;
            display: flex;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 8px;
        }
        .tally-summary strong {
            color: #1a1410;
            font-weight: 700;
        }
        .tally-foot {
            margin-top: 26px;
            padding-top: 18px;
            border-top: 1px dashed #d0cbc6;
            font-size: 11px;
            color: #a09a94;
            text-align: center;
            line-height: 1.6;
        }
        .print-actions {
            max-width: 880px;
            margin: 0 auto 16px;
            display: flex;
            gap: 10px;
            justify-content: flex-end;
        }
        .print-actions button, .print-actions a {
            padding: 10px 20px;
            border: 1px solid #ede8e3;
            border-radius: 10px;
            background: #fff;
            color: #6b6560;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
            font-family: inherit;
        }
        .print-actions .primary {
            background: linear-gradient(135deg, #7f1d1d, #991b1b);
            color: #fff;
            border: none;
        }
        @media print {
            body { background: #fff; padding: 0; }
            .tally-page { box-shadow: none; border: none; padding: 22px 0; }
            .print-actions { display: none; }
        }
    </style>
</head>
<body>
    <div class="print-actions">
        <a href="admin_dashboard.php">← Back</a>
        <button class="primary" onclick="window.print()">🖨 Print</button>
    </div>

    <div class="tally-page">
        <div class="tally-head">
            <img src="../images/logo.png" alt="SAC Logo">
            <h1 class="tally-school">Saint Anthony's College</h1>
            <p class="tally-subtitle">Official Election Tally</p>
        </div>

        <div class="tally-meta">
            <div class="tally-meta-item">
                <label>Election</label>
                <span><?php echo escape($electionName); ?></span>
            </div>
            <div class="tally-meta-item">
                <label>Scope</label>
                <span><?php echo escape($scopeLabel); ?></span>
            </div>
            <div class="tally-meta-item">
                <label>School Year</label>
                <span><?php echo escape($schoolYearLabel); ?></span>
            </div>
            <div class="tally-meta-item">
                <label>Voting Window</label>
                <span>
                    <?php
                    if ($schedule) {
                        echo escape(date('M j, Y h:i A', strtotime($schedule['start_datetime']))) . ' → ' . escape(date('M j, Y h:i A', strtotime($schedule['end_datetime'])));
                    } else {
                        echo '—';
                    }
                    ?>
                </span>
            </div>
            <div class="tally-meta-item">
                <label>Total Ballots Submitted</label>
                <span><?php echo (int) $totalBallots; ?></span>
            </div>
            <div class="tally-meta-item">
                <label>Generated At</label>
                <span><?php echo escape(date('F j, Y h:i:s A')); ?></span>
            </div>
        </div>

        <?php if (empty($grouped)): ?>
            <p style="text-align:center; color:#6b6560; font-style:italic; padding: 40px 0;">No candidates found for this election.</p>
        <?php else: ?>
            <?php foreach ($grouped as $positionId => $group): ?>
                <div class="tally-position">
                    <h3><?php echo escape($group['title']); ?></h3>
                    <table class="tally-table">
                        <thead>
                            <tr>
                                <th style="width:40px;">#</th>
                                <th>Candidate</th>
                                <th>Course</th>
                                <th>Partylist</th>
                                <th style="text-align:right; width:90px;">Votes</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $rank = 1;
                            $isFirst = true;
                            foreach ($group['candidates'] as $candidate):
                                $top = $isFirst && (int) $candidate['total_votes'] > 0;
                                $isFirst = false;
                            ?>
                                <tr class="<?php echo $top ? 'top-row' : ''; ?>">
                                    <td><?php echo $rank++; ?></td>
                                    <td><strong><?php echo escape($candidate['full_name']); ?></strong></td>
                                    <td><?php echo escape($candidate['course_abbr']); ?></td>
                                    <td><?php echo escape($candidate['partylist'] ?? '—'); ?></td>
                                    <td class="votes"><?php echo (int) $candidate['total_votes']; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php if (isset($abstainMap[$positionId]) && $abstainMap[$positionId] > 0): ?>
                        <div class="tally-abstain">Abstain: <strong><?php echo (int) $abstainMap[$positionId]; ?></strong></div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <div class="tally-summary">
            <span>Total Ballots: <strong><?php echo (int) $totalBallots; ?></strong></span>
            <span>Tabulated by: <strong><?php echo escape($_SESSION['admin_name'] ?? 'Administrator'); ?></strong> (<?php echo escape($_SESSION['admin_email'] ?? ''); ?>)</span>
        </div>

        <p class="tally-foot">
            This is an official, system-generated tally for the SAC E-Voting System. Print and archive this document before clearing candidate data.<br>
            © <?php echo date('Y'); ?> Saint Anthony's College — Web-Based Decentralized E-Voting System.
        </p>
    </div>
</body>
</html>
