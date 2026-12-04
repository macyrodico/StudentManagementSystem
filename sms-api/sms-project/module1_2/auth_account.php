<?php
//Sign Up, Login, Logout, Forgot Password
//RULES (decide only)|| DATABASE (queries)|| ENDPOINTS (glue).

//RULES 
function isValidEmail($email)
{
    return strlen($email) <= 100 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}
function isValidPassword($password)
{
    return strlen($password) >= 8 && strlen($password) <= 64;
}
function isValidFullName($name)
{
    return trim($name) !== '' && strlen($name) <= 100;
}
function isValidSchoolId($schoolId)
{
    return strlen($schoolId) >= 3 && strlen($schoolId) <= 20;
}

function validateSignUp($fullName, $email, $schoolId, $role, $password, $emailExists, $schoolIdExists)
{
    if (!isValidFullName($fullName)) {
        return makeError('INVALID_NAME', 'Full name is required (max 100 characters)');
    }
    if (!isValidEmail($email)) {
        return makeError('INVALID_EMAIL', 'Email format is invalid');
    }
    if (!isValidSchoolId($schoolId)) {
        return makeError('INVALID_SCHOOL_ID', 'School ID must be 3 to 20 characters');
    }
    if (!isValidPassword($password)) {
        return makeError('WEAK_PASSWORD', 'Password must be 8 to 64 characters');
    }
    if (!isValidRole($role)) {
        return makeError('INVALID_ROLE', 'Role is not recognized');
    }
    if ($role !== 'Student') {
        return makeError('ROLE_NOT_ALLOWED', 'Only Student accounts can self-register');
    }
    if ($emailExists) {
        return makeError('DUPLICATE_EMAIL', 'Email is already registered');
    }
    if ($schoolIdExists) {
        return makeError('DUPLICATE_SCHOOL_ID', 'School ID is already registered');
    }
    return null;
}

function isAccountLocked($lockedUntil, $now)
{
    return $lockedUntil > $now;
}

function shouldLockAccount($failedAttempts)
{
    return $failedAttempts >= 5;         
}

function lockUntil($now)
{
    return $now + 15 * 60;               
}

function validateLogin($accountFound, $passwordCorrect, $failedAttempts, $lockedUntil, $now)
{
    if (!$accountFound) {
        return makeError('INVALID_CREDENTIALS', 'Incorrect email or password');
    }
    if (isAccountLocked($lockedUntil, $now)) {
        return makeError('ACCOUNT_LOCKED', 'Too many failed attempts. Try again later');
    }
    if (!$passwordCorrect) {
        if (shouldLockAccount($failedAttempts + 1)) {
            return makeError('ACCOUNT_LOCKED', 'Too many failed attempts. Account locked for 15 minutes');
        }
        return makeError('INVALID_CREDENTIALS', 'Incorrect email or password');
    }
    return null;
}

function validateResetRequest($email, $requestsInLastHour)
{
    if (!isValidEmail($email)) {
        return makeError('INVALID_EMAIL', 'Email format is invalid');
    }
    if (!isWithinRequestRate($requestsInLastHour, 3)) {   
        return makeError('RATE_LIMIT', 'Too many reset requests. Try again later');
    }
    return null;
}

// DATABASE 
function findUserByEmail($email)
{
    return fetchOne('SELECT * FROM users WHERE email = ? LIMIT 1', array($email));
}

function schoolIdExists($schoolId)
{
    return (int) fetchValue('SELECT COUNT(*) FROM users WHERE school_id = ?', array($schoolId)) > 0;
}

function insertUser($fullName, $email, $schoolId, $role, $passwordHash)
{
    runQuery(
        'INSERT INTO users (full_name, email, school_id, role, password_hash) VALUES (?, ?, ?, ?, ?)',
        array($fullName, $email, $schoolId, $role, $passwordHash)
    );
    return (int) db()->lastInsertId();
}

function saveFailedAttempts($userId, $failedAttempts, $lockedUntil)
{
    runQuery(
        'UPDATE users SET failed_attempts = ?, locked_until = ? WHERE id = ?',
        array($failedAttempts, $lockedUntil, $userId)
    );
}

function countResetRequests($email, $since)
{
    return (int) fetchValue(
        'SELECT COUNT(*) FROM password_reset_requests WHERE email = ? AND requested_at > ?',
        array($email, $since)
    );
}

function insertResetRequest($email, $now)
{
    runQuery('INSERT INTO password_reset_requests (email, requested_at) VALUES (?, ?)', array($email, $now));
}

// ENDPOINTS 
// POST /auth/register
function handleRegister()
{
    $body = readJsonBody();
    $fullName = trim((string) bodyValue($body, 'full_name'));
    $email = strtolower(trim((string) bodyValue($body, 'email')));
    $schoolId = trim((string) bodyValue($body, 'school_id'));
    $role = (string) bodyValue($body, 'role', 'Student');
    $password = (string) bodyValue($body, 'password');

    $error = validateSignUp(
        $fullName, $email, $schoolId, $role, $password,
        findUserByEmail($email) !== null,
        schoolIdExists($schoolId)
    );
    if ($error !== null) {
        sendError($error);
    }

    $hash = password_hash($password, PASSWORD_BCRYPT, array('cost' => 10));
    try {
        $userId = insertUser($fullName, $email, $schoolId, $role, $hash);
    } catch (PDOException $e) {
        sendError(makeError('DUPLICATE_EMAIL', 'Email or school ID is already registered'));
    }
    sendJson(array('message' => 'Account created', 'user_id' => $userId), 201);
}

// POST /auth/login
function handleLogin()
{
    $body = readJsonBody();
    $email = strtolower(trim((string) bodyValue($body, 'email')));
    $password = (string) bodyValue($body, 'password');
    if (!isValidEmail($email) || $password === '') {
        sendError(makeError('INVALID_SUBMISSION', 'Email and password are required'));
    }

    $now = time();
    $user = findUserByEmail($email);
    $found = ($user !== null);
    $correct = $found && password_verify($password, $user['password_hash']);
    $failed = $found ? (int) $user['failed_attempts'] : 0;
    $lockedUntil = $found ? (int) $user['locked_until'] : 0;

    $error = validateLogin($found, $correct, $failed, $lockedUntil, $now);
    if ($error !== null) {
        if ($found && !$correct && !isAccountLocked($lockedUntil, $now)) {
            if (shouldLockAccount($failed + 1)) {
                saveFailedAttempts((int) $user['id'], 0, lockUntil($now));
            } else {
                saveFailedAttempts((int) $user['id'], $failed + 1, 0);
            }
        }
        sendError($error);
    }

    saveFailedAttempts((int) $user['id'], 0, 0);
    $sessionId = createSession((int) $user['id'], $now);
    $token = createJwt(
        array('sub' => (int) $user['id'], 'role' => $user['role'], 'jti' => $sessionId, 'iat' => $now),
        getJwtSecret()
    );
    sendJson(array(
        'token' => $token,
        'token_type' => 'Bearer',
        'user' => array(
            'id' => (int) $user['id'],
            'full_name' => $user['full_name'],
            'email' => $user['email'],
            'role' => $user['role']
        )
    ));
}

// POST /auth/logout
function handleLogout()
{
    $user = requireLogin();
    closeSession($user['session_id']);
    sendJson(array('message' => 'Logged out'));
}

// POST /auth/forgot-password
function handleForgotPassword()
{
    $body = readJsonBody();
    $email = strtolower(trim((string) bodyValue($body, 'email')));
    $now = time();

    $error = validateResetRequest($email, countResetRequests($email, $now - 60 * 60));
    if ($error !== null) {
        sendError($error);
    }
    insertResetRequest($email, $now);

    // If the account exists, the reset email would be sent here.(NOT IMPLEMENTED YET)
    sendJson(array('message' => 'If that email is registered, a reset link has been sent'));
}
