<?php
// JWT (HS256) 
function base64UrlEncode($data)
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function base64UrlDecode($data)
{
    return base64_decode(strtr($data, '-_', '+/'));
}

function createJwt($payload, $secret)
{
    $header = base64UrlEncode(json_encode(array('alg' => 'HS256', 'typ' => 'JWT')));
    $body = base64UrlEncode(json_encode($payload));
    $signature = base64UrlEncode(hash_hmac('sha256', $header . '.' . $body, $secret, true));
    return $header . '.' . $body . '.' . $signature;
}

function verifyJwt($token, $secret)
{
    $parts = explode('.', $token);
    if (count($parts) !== 3) {
        return null;
    }
    $expected = base64UrlEncode(hash_hmac('sha256', $parts[0] . '.' . $parts[1], $secret, true));
    if (!hash_equals($expected, $parts[2])) {
        return null;
    }
    $payload = json_decode(base64UrlDecode($parts[1]), true);
    return is_array($payload) ? $payload : null;
}

function getJwtSecret()
{
    $secret = env('JWT_SECRET');
    if (strlen($secret) < 16) {
        sendError(makeError('SERVER_MISCONFIGURED', 'JWT secret is not configured on the server'));
    }
    return $secret;
}

function getBearerToken()
{
    $header = '';
    if (isset($_SERVER['HTTP_AUTHORIZATION'])) {
        $header = $_SERVER['HTTP_AUTHORIZATION'];
    } elseif (isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        $header = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
    }
    if (strpos($header, 'Bearer ') === 0) {
        return trim(substr($header, 7));
    }
    return '';
}

// Session rules 
function isSessionExpired($lastActivity, $now)
{
    return $now - $lastActivity > 30 * 60;   // 30 minutes idle (NFR-05)
}

function validateSession($sessionActive, $lastActivity, $now)
{
    if (!$sessionActive) {
        return makeError('UNAUTHENTICATED', 'Please log in first');
    }
    if (isSessionExpired($lastActivity, $now)) {
        return makeError('SESSION_EXPIRED', 'Session expired after 30 minutes of inactivity');
    }
    return null;
}

// Session data (database)
function createSession($userId, $now)
{
    runQuery('INSERT INTO sessions (user_id, last_activity, active) VALUES (?, ?, 1)', array($userId, $now));
    return (int) db()->lastInsertId();
}

function findSession($sessionId)
{
    return fetchOne(
        'SELECT s.id, s.user_id, s.last_activity, s.active, u.role, u.student_type
         FROM sessions s JOIN users u ON u.id = s.user_id
         WHERE s.id = ?',
        array($sessionId)
    );
}

function touchSession($sessionId, $now)
{
    runQuery('UPDATE sessions SET last_activity = ? WHERE id = ?', array($now, $sessionId));
}

function closeSession($sessionId)
{
    runQuery('UPDATE sessions SET active = 0 WHERE id = ?', array($sessionId));
}

function requireLogin()
{
    $token = getBearerToken();
    if ($token === '') {
        sendError(makeError('UNAUTHENTICATED', 'Please log in first'));
    }
    $payload = verifyJwt($token, getJwtSecret());
    if ($payload === null || !isset($payload['jti'])) {
        sendError(makeError('UNAUTHENTICATED', 'Token is invalid'));
    }
    $session = findSession((int) $payload['jti']);
    if ($session === null) {
        sendError(makeError('UNAUTHENTICATED', 'Please log in first'));
    }
    $now = time();
    $error = validateSession((int) $session['active'] === 1, (int) $session['last_activity'], $now);
    if ($error !== null) {
        if ($error['code'] === 'SESSION_EXPIRED') {
            closeSession((int) $session['id']);
        }
        sendError($error);
    }
    touchSession((int) $session['id'], $now);
    return array(
        'user_id' => (int) $session['user_id'],
        'role' => $session['role'],
        'student_type' => $session['student_type'],
        'session_id' => (int) $session['id']
    );
}

function requireRole($user, $allowedRoles)
{
    if (!in_array($user['role'], $allowedRoles, true)) {
        sendError(makeError('FORBIDDEN_ROLE', 'Your role is not allowed to do this'));
    }
}
