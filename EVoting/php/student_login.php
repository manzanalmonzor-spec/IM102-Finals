<?php
session_start();

require_once 'db_connect.php';
require_once 'functions.php';

$isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) &&
          strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

function respondError($message, $isAjax) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(["success" => false, "message" => $message]);
    } else {
        $safe = htmlspecialchars($message, ENT_QUOTES);
        echo "<script>alert('".$safe."'); window.location.href='../index.html';</script>";
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../index.html');
    exit;
}

$studentId = isset($_POST['student_id']) ? trim($_POST['student_id']) : '';
$inputPassword = isset($_POST['password']) ? $_POST['password'] : '';
$currentSchoolYearEnd = getCurrentSchoolYearEnd($conn);

$validation = validateStudentIdFormat($studentId, $currentSchoolYearEnd);

if (!$validation['valid']) {
    respondError($validation['message'], $isAjax);
}

$student = getStudentProfile($conn, $studentId);

if (!$student) {
    respondError('Student ID not found. Contact your registrar.', $isAjax);
}

if ($student['status'] !== 'active') {
    respondError('This student account is inactive.', $isAjax);
}

$pwStmt = $conn->prepare("SELECT password FROM students WHERE student_id = ? LIMIT 1");
$pwStmt->bind_param("s", $studentId);
$pwStmt->execute();
$pwResult = $pwStmt->get_result();
$pwRow = $pwResult ? $pwResult->fetch_assoc() : null;

if (!$pwRow || $inputPassword !== $pwRow['password']) {
    respondError('Incorrect password.', $isAjax);
}

$_SESSION['user_role'] = 'student';
$_SESSION['student_id'] = $student['student_id'];
$_SESSION['student_name'] = $student['full_name'];
$_SESSION['student_course'] = $student['course'];
$_SESSION['student_year_level'] = $student['year_level'];
$_SESSION['student_year_label'] = $student['year_label'];

if ($isAjax) {
    header('Content-Type: application/json');
    echo json_encode([
        "success" => true,
        "redirect" => "php/student_dashboard.php",
        "name" => $student['full_name'],
        "course" => $student['course'],
        "year_label" => $student['year_label']
    ]);
    exit;
}

header('Location: student_dashboard.php');
exit;
?>