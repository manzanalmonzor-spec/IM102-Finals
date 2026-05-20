<?php
header('Content-Type: application/json');

require_once 'db_connect.php';
require_once 'functions.php';

$studentId = isset($_GET['student_id']) ? trim($_GET['student_id']) : '';
$currentSchoolYearEnd = getCurrentSchoolYearEnd($conn);

$validation = validateStudentIdFormat($studentId, $currentSchoolYearEnd);

if (!$validation['valid']) {
    echo json_encode([
        "valid" => false,
        "message" => $validation['message']
    ]);
    exit;
}

$student = getStudentProfile($conn, $studentId);

if (!$student) {
    echo json_encode([
        "valid" => false,
        "message" => "Student ID not found. Contact your registrar."
    ]);
    exit;
}

if ($student['status'] !== 'active') {
    echo json_encode([
        "valid" => false,
        "message" => "This student account is inactive."
    ]);
    exit;
}

echo json_encode([
    "valid" => true,
    "student_id" => $student['student_id'],
    "name" => $student['full_name'],
    "course" => $student['course'],
    "year_level" => $student['year_level'],
    "year_label" => $student['year_label']
]);
exit;
?>