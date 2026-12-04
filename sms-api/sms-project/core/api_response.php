// API responses
// Turns an error code into the HTTP status code. Anything not listed is 400.

<?php
function httpStatusFor($code)
{
    $statuses = array(
        'API_KEY_MISSING' => 401,
        'INVALID_CREDENTIALS' => 401,
        'UNAUTHENTICATED' => 401,
        'SESSION_EXPIRED' => 401,
        'API_KEY_INVALID' => 403,
        'FORBIDDEN_ROLE' => 403,
        'ACCOUNT_LOCKED' => 403,
        'NOT_ASSIGNED_FACULTY' => 403,
        'ROLE_NOT_ALLOWED' => 403,
        'NOT_FOUND' => 404,
        'DUPLICATE_EMAIL' => 409,
        'DUPLICATE_SCHOOL_ID' => 409,
        'DUPLICATE_SCHEDULE' => 409,
        'DUPLICATE_ATTENDANCE' => 409,
        'DUPLICATE_ENROLLMENT' => 409,
        'ROOM_CONFLICT' => 409,
        'FACULTY_CONFLICT' => 409,
        'SCHEDULE_CONFLICT' => 409,
        'SECTION_FULL' => 409,
        'RATE_LIMIT' => 429,
        'SERVER_MISCONFIGURED' => 500,
        'SERVER_ERROR' => 500
    );
    return isset($statuses[$code]) ? $statuses[$code] : 400;
}

function sendJson($data, $status = 200)
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

function sendError($error)
{
    sendJson(array('error' => array('code' => $error['code'], 'message' => $error['message'])), httpStatusFor($error['code']));
}

// Reads as JSON and returns as an array.
function readJsonBody()
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return array();
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        sendError(makeError('INVALID_SUBMISSION', 'Request body must be valid JSON'));
    }
    return $data;
}

function bodyValue($body, $key, $default = '')
{
    return isset($body[$key]) ? $body[$key] : $default;
}
