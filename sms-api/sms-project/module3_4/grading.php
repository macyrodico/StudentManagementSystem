<?php
// Grading and Performance Evaluation.
// RULES 
function isValidGradeScore($score)
{
    return is_numeric($score) && (float) $score >= 0.0 && (float) $score <= 100.0;
}

function gradeScoreToPoint($score)
{
    $s = (float) $score;
    if ($s >= 97.0) return 1.00;
    if ($s >= 94.0) return 1.25;
    if ($s >= 91.0) return 1.50;
    if ($s >= 88.0) return 1.75;
    if ($s >= 85.0) return 2.00;
    if ($s >= 82.0) return 2.25;
    if ($s >= 79.0) return 2.50;
    if ($s >= 76.0) return 2.75;
    if ($s >= 75.0) return 3.00;
    return 5.00;
}

function computeGwaFromItems($items)
{
    $totalWeighted = 0.0;
    $totalUnits = 0;

    foreach ($items as $item) {
        if ($item['midterm'] === null || $item['final'] === null) {
            continue;
        }
        $avgScore = (0.40 * (float) $item['midterm']) + (0.60 * (float) $item['final']);
        $point = gradeScoreToPoint($avgScore);
        $units = (int) $item['units'];
        $totalWeighted += ($point * $units);
        $totalUnits += $units;
    }

    if ($totalUnits === 0) {
        return null;
    }
    return round($totalWeighted / $totalUnits, 2);
}

function determineAcademicStanding($gwa, $hasFailed)
{
    if ($gwa === null) {
        return 'In Progress';
    }
    if ($hasFailed || $gwa > 3.00) {
        return 'Needs Academic Review';
    }
    if ($gwa <= 1.45) {
        return "President's Lister";
    }
    if ($gwa <= 1.75) {
        return "Dean's Lister";
    }
    return 'Good Standing';
}

function validateGradeSubmission($actorFacultyId, $sectionFacultyId, $midterm, $final)
{
    if ($sectionFacultyId === null || (int) $sectionFacultyId === 0) {
        return makeError('NO_SCHEDULE', 'Section has no assigned faculty schedule yet');
    }
    if ((int) $actorFacultyId !== (int) $sectionFacultyId) {
        return makeError('NOT_ASSIGNED_FACULTY', 'You are not assigned to this section');
    }
    if (!isValidGradeScore($midterm) || !isValidGradeScore($final)) {
        return makeError('INVALID_GRADE', 'Midterm and final grades must be between 0 and 100');
    }
    return null;
}

function canViewGradeSummary($role, $actorId, $studentId)
{
    if ($role === 'Student') {
        return $actorId === $studentId;
    }
    return in_array($role, array('Faculty', 'Registrar', 'Admin'), true);
}

// DATABASE 
function findEnrollmentGradingContext($enrollmentId)
{
    return fetchOne(
        'SELECT e.id AS enrollment_id, e.student_id, e.section_id, e.status,
                s.units, sc.faculty_id
         FROM enrollments e
         JOIN sections s ON s.id = e.section_id
         LEFT JOIN schedules sc ON sc.section_id = e.section_id
         WHERE e.id = ? LIMIT 1',
        array($enrollmentId)
    );
}

function getStudentGradeRows($studentId)
{
    return fetchAllRows(
        "SELECT e.id AS enrollment_id, s.subject_code, s.subject_title, s.units, e.status AS enrollment_status,
                g.midterm, g.final, g.gwa, g.standing, g.updated_at
         FROM enrollments e
         JOIN sections s ON s.id = e.section_id
         LEFT JOIN grades g ON g.enrollment_id = e.id
         WHERE e.student_id = ? AND e.status = 'Enrolled'
         ORDER BY s.subject_code ASC",
        array($studentId)
    );
}

function upsertGrade($enrollmentId, $midterm, $final, $gwa, $standing, $encodedBy)
{
    $existing = fetchOne('SELECT id FROM grades WHERE enrollment_id = ? LIMIT 1', array($enrollmentId));
    if ($existing === null) {
        runQuery(
            'INSERT INTO grades (enrollment_id, midterm, final, gwa, standing, encoded_by)
             VALUES (?, ?, ?, ?, ?, ?)',
            array($enrollmentId, round((float) $midterm, 2), round((float) $final, 2), $gwa, $standing, $encodedBy)
        );
        return (int) db()->lastInsertId();
    }

    runQuery(
        'UPDATE grades
         SET midterm = ?, final = ?, gwa = ?, standing = ?, encoded_by = ?
         WHERE enrollment_id = ?',
        array(round((float) $midterm, 2), round((float) $final, 2), $gwa, $standing, $encodedBy, $enrollmentId)
    );
    return (int) $existing['id'];
}

function refreshStudentGwa($studentId)
{
    $rows = getStudentGradeRows($studentId);
    $gwa = computeGwaFromItems($rows);
    $hasFailed = false;
    foreach ($rows as $r) {
        if ($r['midterm'] !== null && $r['final'] !== null) {
            $avg = (0.40 * (float) $r['midterm']) + (0.60 * (float) $r['final']);
            if (gradeScoreToPoint($avg) >= 5.00) {
                $hasFailed = true;
            }
        }
    }
    $standing = determineAcademicStanding($gwa, $hasFailed);

    if ($gwa !== null) {
        runQuery(
            'UPDATE grades g
             JOIN enrollments e ON e.id = g.enrollment_id
             SET g.gwa = ?, g.standing = ?
             WHERE e.student_id = ?',
            array($gwa, $standing, $studentId)
        );
    }

    return array('gwa' => $gwa, 'standing' => $standing);
}

// ENDPOINTS 
// POST /grades
function handleEncodeGrade()
{
    $user = requireLogin();
    requireRole($user, array('Faculty'));

    $body = readJsonBody();
    $enrollmentId = (int) bodyValue($body, 'enrollment_id', 0);
    $midterm = bodyValue($body, 'midterm', null);
    $final = bodyValue($body, 'final', null);

    $ctx = findEnrollmentGradingContext($enrollmentId);
    if ($ctx === null) {
        sendError(makeError('NOT_FOUND', 'Enrollment record not found'));
    }
    if ($ctx['status'] !== 'Enrolled') {
        sendError(makeError('INVALID_STATUS', 'Grades can only be encoded for enrolled subjects'));
    }

    $error = validateGradeSubmission($user['user_id'], $ctx['faculty_id'], $midterm, $final);
    if ($error !== null) {
        sendError($error);
    }

    $studentId = (int) $ctx['student_id'];
    $avgScore = (0.40 * (float) $midterm) + (0.60 * (float) $final);
    $point = gradeScoreToPoint($avgScore);
    $standingHint = ($point >= 5.00) ? 'Failed' : 'Recorded';

    try {
        db()->beginTransaction();
        $gradeId = upsertGrade($enrollmentId, $midterm, $final, null, $standingHint, (int) $user['user_id']);
        $summary = refreshStudentGwa($studentId);
        db()->commit();

        sendJson(array(
            'message' => 'Grade recorded and GWA updated',
            'grade_id' => $gradeId,
            'enrollment_id' => $enrollmentId,
            'student_id' => $studentId,
            'midterm' => round((float) $midterm, 2),
            'final' => round((float) $final, 2),
            'grade_point' => $point,
            'gwa' => $summary['gwa'],
            'standing' => $summary['standing']
        ), 201);
    } catch (Throwable $e) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        throw $e;
    }
}

// GET /grades/{student_id}/summary
function handleGetGradeSummary($studentId)
{
    $user = requireLogin();
    if (!canViewGradeSummary($user['role'], $user['user_id'], $studentId)) {
        sendError(makeError('FORBIDDEN_ROLE', 'You are not allowed to view this grade summary'));
    }

    $student = findStudentUser($studentId);
    if ($student === null || $student['role'] !== 'Student') {
        sendError(makeError('NOT_FOUND', 'Student not found'));
    }

    $summary = refreshStudentGwa($studentId);
    $rows = getStudentGradeRows($studentId);

    $subjects = array();
    foreach ($rows as $r) {
        $mid = ($r['midterm'] !== null) ? (float) $r['midterm'] : null;
        $fin = ($r['final'] !== null) ? (float) $r['final'] : null;
        $point = ($mid !== null && $fin !== null) ? gradeScoreToPoint((0.40 * $mid) + (0.60 * $fin)) : null;

        $subjects[] = array(
            'enrollment_id' => (int) $r['enrollment_id'],
            'subject_code' => $r['subject_code'],
            'subject_title' => $r['subject_title'],
            'units' => (int) $r['units'],
            'midterm' => $mid,
            'final' => $fin,
            'grade_point' => $point
        );
    }

    sendJson(array(
        'student_id' => (int) $student['id'],
        'school_id' => $student['school_id'],
        'student_name' => $student['full_name'],
        'gwa' => $summary['gwa'],
        'standing' => $summary['standing'],
        'subjects' => $subjects
    ));
}