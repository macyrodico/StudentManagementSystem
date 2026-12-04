<?php
ini_set('display_errors', '0');   
// MODULE 1&2
require_once __DIR__ . '/../core/limits.php';
require_once __DIR__ . '/../core/api_response.php';
require_once __DIR__ . '/../core/database.php';
require_once __DIR__ . '/../core/secret_validation.php';
require_once __DIR__ . '/../core/auth_guard.php';
require_once __DIR__ . '/../module1_2/auth_account.php';
require_once __DIR__ . '/../module1_2/scheduling_attendance.php';
require_once __DIR__ . '/../module1_2/enrollment.php';

// MODULE 3&4
require_once __DIR__ . '/../module3_4/billing_payment.php';
require_once __DIR__ . '/../module3_4/grading.php';

// MODULE 5
require_once __DIR__ . '/../module5/registrar_clearance.php';

loadEnv(__DIR__ . '/../.env');

// Crash handler.
set_exception_handler(function ($e) {
    error_log($e->getMessage());
    sendError(makeError('SERVER_ERROR', 'Something went wrong on the server'));
});

header('Access-Control-Allow-Origin: ' . env('CORS_ORIGIN', '*'));
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-API-Key');
header('Access-Control-Allow-Methods: GET, POST, PATCH, DELETE, OPTIONS');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

requireApiKey();

$method = $_SERVER['REQUEST_METHOD'];
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$pos = strpos($path, '/api/v1');
if ($pos !== false) {
    $path = substr($path, $pos + strlen('/api/v1'));
}
$path = '/' . trim($path, '/');

// ACCOUNTS
if ($method === 'POST' && $path === '/auth/register') {
    handleRegister();
} elseif ($method === 'POST' && $path === '/auth/login') {
    handleLogin();
} elseif ($method === 'POST' && $path === '/auth/logout') {
    handleLogout();
} elseif ($method === 'POST' && $path === '/auth/forgot-password') {
    handleForgotPassword();

// Module 1: Scheduling and Attendance
} elseif ($method === 'GET' && $path === '/schedules') {
    handleListSchedules();
} elseif ($method === 'POST' && $path === '/schedules') {
    handleCreateSchedule();
} elseif ($method === 'POST' && $path === '/attendance') {
    handleRecordAttendance();
} elseif ($method === 'GET' && preg_match('#^/attendance/([0-9]+)$#', $path, $m)) {
    handleViewAttendance((int) $m[1]);

// Module 2: Enrollment and Tagging
} elseif ($method === 'POST' && $path === '/enrollments') {
    handleEnrollments();
} elseif ($method === 'PATCH' && preg_match('#^/enrollments/([0-9]+)/tagging$#', $path, $m)) {
    handleReviewTagging((int) $m[1]);

// Module 3: Billing and Payments
} elseif ($method === 'GET' && preg_match('#^/billings/([0-9]+)$#', $path, $m)) {
    handleGetBilling((int) $m[1]);
} elseif ($method === 'POST' && $path === '/payments/checkout') {
    handlePaymentCheckout();

// Module 4: Grades and GWA summary
} elseif ($method === 'POST' && $path === '/grades') {
    handleEncodeGrade();
} elseif ($method === 'GET' && preg_match('#^/grades/([0-9]+)/summary$#', $path, $m)) {
    handleGetGradeSummary((int) $m[1]);

// Module 5: Registrar clearance and Document requests
} elseif ($method === 'POST' && ($path === '/api/registrar/requests' || $path === '/registrar/requests')) {
    handleSubmitDocumentRequest();
} elseif ($method === 'GET' && ($path === '/api/registrar/requests' || $path === '/registrar/requests')) {
    handleListDocumentRequests();
} elseif ($method === 'PATCH' && preg_match('#^/(?:api/)?registrar/requests/([0-9]+)/advance$#', $path, $m)) {
    handleAdvanceDocumentRequest((int) $m[1]);

} else {
    sendError(makeError('NOT_FOUND', 'Endpoint not found'));
}