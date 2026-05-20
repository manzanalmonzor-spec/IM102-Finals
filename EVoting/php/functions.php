<?php

function getCurrentSchoolYearEnd($conn) {
    $sql = "SELECT end_year FROM school_years WHERE is_current = 1 LIMIT 1";
    $result = $conn->query($sql);

    if ($result && $row = $result->fetch_assoc()) {
        return (int) $row['end_year'];
    }

    return (int) date('Y');
}

function getYearLabel($yearLevel) {
    $labels = [
        1 => "First Year",
        2 => "Second Year",
        3 => "Third Year",
        4 => "Fourth Year"
    ];

    return $labels[$yearLevel] ?? "Unknown Year";
}

function validateStudentIdFormat($studentId, $currentSchoolYearEnd) {
    $studentId = preg_replace('/\D/', '', $studentId);

    if (!preg_match('/^[0-9]{12}$/', $studentId)) {
        return [
            "valid" => false,
            "message" => "Student ID must be a 12-digit number."
        ];
    }

    $enrollmentYear = (int) substr($studentId, 0, 4);
    $courseCode = substr($studentId, 4, 2);
    $departmentCode = substr($studentId, 6, 2);

    $validCourseCodes = ["11", "12", "13", "14", "15", "16", "17", "18", "19"];

    if (!in_array($courseCode, $validCourseCodes, true)) {
        return [
            "valid" => false,
            "message" => "Invalid student ID format."
        ];
    }

    if ($departmentCode !== "03") {
        return [
            "valid" => false,
            "message" => "Invalid student ID format."
        ];
    }

    if ($enrollmentYear < 2020 || $enrollmentYear > $currentSchoolYearEnd) {
        return [
            "valid" => false,
            "message" => "Invalid student ID format."
        ];
    }

    return [
        "valid" => true,
        "message" => ""
    ];
}

function getStudentProfile($conn, $studentId) {
    $currentSchoolYearEnd = getCurrentSchoolYearEnd($conn);

    $sql = "
        SELECT
            s.student_id,
            s.full_name,
            cc.course_abbr AS course,
            s.status,
            CASE
                WHEN (? - CAST(SUBSTRING(s.student_id, 1, 4) AS UNSIGNED)) < 1 THEN 1
                WHEN (? - CAST(SUBSTRING(s.student_id, 1, 4) AS UNSIGNED)) > 4 THEN 4
                ELSE (? - CAST(SUBSTRING(s.student_id, 1, 4) AS UNSIGNED))
            END AS year_level
        FROM students s
        INNER JOIN course_codes cc ON cc.code = SUBSTRING(s.student_id, 5, 2)
        WHERE s.student_id = ?
        LIMIT 1
    ";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("iiis", $currentSchoolYearEnd, $currentSchoolYearEnd, $currentSchoolYearEnd, $studentId);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result && $row = $result->fetch_assoc()) {
        $row['year_level'] = (int) $row['year_level'];
        $row['year_label'] = getYearLabel($row['year_level']);
        return $row;
    }

    return null;
}

function escape($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function loadSchedules($conn, $schoolYearId) {
    $schedules = ['course' => [], 'republic' => []];

    $sql = "
        SELECT
            s.schedule_id,
            s.election_id,
            s.course_code,
            s.start_datetime,
            s.end_datetime,
            et.code AS election_code,
            cc.course_abbr
        FROM election_schedules s
        INNER JOIN elections e ON e.election_id = s.election_id
        INNER JOIN election_types et ON et.election_type_id = e.election_type_id
        LEFT JOIN course_codes cc ON cc.code = s.course_code
        WHERE e.school_year_id = ?
        ORDER BY et.election_type_id ASC, s.course_code IS NULL DESC, s.course_code ASC
    ";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $schoolYearId);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $code = $row['election_code'];
        if (!isset($schedules[$code])) {
            continue;
        }
        $schedules[$code][] = [
            'scheduleId'    => (int) $row['schedule_id'],
            'electionId'    => (int) $row['election_id'],
            'courseCode'    => $row['course_code'],
            'courseAbbr'    => $row['course_abbr'],
            'startDatetime' => $row['start_datetime'],
            'endDatetime'   => $row['end_datetime']
        ];
    }

    return $schedules;
}

function loadClearLogs($conn, $schoolYearId) {
    $sql = "
        SELECT
            l.log_id,
            l.election_code,
            l.course_code,
            l.course_abbr,
            l.admin_username,
            l.admin_email,
            l.cleared_count,
            l.confirmation_code,
            l.cleared_at
        FROM candidate_clear_logs l
        INNER JOIN elections e ON e.election_id = l.election_id
        WHERE e.school_year_id = ?
        ORDER BY l.cleared_at DESC
        LIMIT 50
    ";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $schoolYearId);
    $stmt->execute();
    $result = $stmt->get_result();

    $logs = [];
    while ($row = $result->fetch_assoc()) {
        $logs[] = [
            'logId'            => (int) $row['log_id'],
            'electionCode'     => $row['election_code'],
            'courseCode'       => $row['course_code'],
            'courseAbbr'       => $row['course_abbr'],
            'adminUsername'    => $row['admin_username'],
            'adminEmail'       => $row['admin_email'],
            'clearedCount'     => (int) $row['cleared_count'],
            'confirmationCode' => $row['confirmation_code'],
            'clearedAt'        => $row['cleared_at']
        ];
    }
    return $logs;
}

function getStudentScheduleStatus($schedules, $electionCode, $studentCourseAbbr) {
    $list = isset($schedules[$electionCode]) ? $schedules[$electionCode] : [];
    $now = time();

    $candidates = [];
    foreach ($list as $schedule) {
        if ($electionCode === 'republic') {
            if ($schedule['courseCode'] === null) {
                $candidates[] = $schedule;
            }
        } else {
            if ($schedule['courseAbbr'] === $studentCourseAbbr) {
                $candidates[] = $schedule;
            }
        }
    }

    if (!$candidates) {
        return [
            'hasSchedule' => false,
            'inWindow'    => false,
            'state'       => 'unscheduled',
            'startDatetime' => null,
            'endDatetime'   => null
        ];
    }

    $open = null;
    $pending = null;
    $ended = null;

    foreach ($candidates as $sched) {
        $startTs = strtotime($sched['startDatetime']);
        $endTs   = strtotime($sched['endDatetime']);

        if ($now >= $startTs && $now < $endTs) {
            if (!$open || $startTs > strtotime($open['startDatetime'])) {
                $open = $sched;
            }
        } elseif ($now < $startTs) {
            if (!$pending || $startTs < strtotime($pending['startDatetime'])) {
                $pending = $sched;
            }
        } else {
            if (!$ended || $endTs > strtotime($ended['endDatetime'])) {
                $ended = $sched;
            }
        }
    }

    $match = $open ?: ($pending ?: $ended);
    $state = 'open';
    if ($match === $pending) {
        $state = 'pending';
    } elseif ($match === $ended && !$open) {
        $state = 'ended';
    }

    return [
        'hasSchedule'   => true,
        'inWindow'      => $state === 'open',
        'state'         => $state,
        'startDatetime' => $match['startDatetime'],
        'endDatetime'   => $match['endDatetime']
    ];
}
?>