<?php
header('Content-Type: application/json');

require_once 'db_connect.php';
require_once 'functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(["valid" => false]);
    exit;
}

$studentId = isset($_POST['student_id']) ? trim($_POST['student_id']) : '';
$inputPassword = isset($_POST['password']) ? $_POST['password'] : '';

if ($studentId === '' || $inputPassword === '') {
    echo json_encode(["valid" => false]);
    exit;
}

$currentSchoolYearEnd = getCurrentSchoolYearEnd($conn);
$validation = validateStudentIdFormat($studentId, $currentSchoolYearEnd);

if (!$validation['valid']) {
    echo json_encode(["valid" => false]);
    exit;
}

$student = getStudentProfile($conn, $studentId);

if (!$student || $student['status'] !== 'active') {
    echo json_encode(["valid" => false]);
    exit;
}

$pwStmt = $conn->prepare("SELECT password FROM students WHERE student_id = ? LIMIT 1");
$pwStmt->bind_param("s", $studentId);
$pwStmt->execute();
$pwResult = $pwStmt->get_result();
$pwRow = $pwResult ? $pwResult->fetch_assoc() : null;

if (!$pwRow || $inputPassword !== $pwRow['password']) {
    echo json_encode(["valid" => false]);
    exit;
}

echo json_encode([
    "valid" => true,
    "name" => $student['full_name'],
    "course" => $student['course'],
    "year_label" => $student['year_label']
]);
exit;
