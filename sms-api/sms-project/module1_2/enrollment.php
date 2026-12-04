<?php
// MODULE 2: Online Enrollment and Subject Tagging.
// RULES 
function isWithinEnrollmentWindow($now, $start, $end)
{
    return $now >= $start && $now <= $end;
}
function hasSlotAvailable($enrolled, $capacity)
{
    return $enrolled < $capacity;
}
function validateEnrollmentRequest($now, $windowStart, $windowEnd, $alreadyEnrolled)
{
    if (!isWithinEnrollmentWindow($now, $windowStart, $windowEnd)) {
        return makeError('ENROLLMENT_CLOSED', 'Enrollment window is closed for this section');
    }
    if ($alreadyEnrolled) {
        return makeError('DUPLICATE_ENROLLMENT', 'Already enrolled in this section');
    }
    return null;
}
function validateSectionFit($enrolled, $capacity, $hasScheduleConflict, $currentUnits, $sectionUnits)
{
    if (!hasSlotAvailable($enrolled, $capacity)) {
        return makeError('SECTION_FULL', 'Section has no available slots');
    }
    if ($hasScheduleConflict) {
        return makeError('SCHEDULE_CONFLICT', 'Conflicts with a subject you are already enrolled in');
    }
    if (!isValidUnits($currentUnits + $sectionUnits)) {   
        return makeError('UNIT_LIMIT', 'Total units must stay between 1 and 24');
    }
    return null;
}
function validateDrop($now, $windowStart, $addDropDeadline)
{
    if (!isWithinEnrollmentWindow($now, $windowStart, $addDropDeadline)) {
        return makeError('ENROLLMENT_CLOSED', 'Add/drop period is closed for this section');
    }
    return null;
}
function validateTaggingRequest($studentType, $pendingRequests)
{
    if ($studentType !== 'Irregular' && $studentType !== 'Transferee') {
        return makeError('NOT_ELIGIBLE', 'Only irregular or transferee students need manual tagging');
    }
    if (!isWithinRequestRate($pendingRequests, 5)) {   
        return makeError('RATE_LIMIT', 'Too many pending tagging requests');
    }
    return null;
}
function validateTaggingReview($status)
{
    if ($status !== 'Pending Tagging') {
        return makeError('INVALID_STATUS', 'Request is not pending');
    }
    return null;
}

// DATABASE 
function findSectionWithTerm($sectionId, $lock = false)
{
    return fetchOne(
        'SELECT s.id, s.units, s.capacity,
                UNIX_TIMESTAMP(t.enroll_start) AS enroll_start,
                UNIX_TIMESTAMP(t.enroll_end) AS enroll_end,
                UNIX_TIMESTAMP(t.add_drop_deadline) AS add_drop_deadline
         FROM sections s JOIN terms t ON t.id = s.term_id
         WHERE s.id = ?' . ($lock ? ' FOR UPDATE' : ''),
        array($sectionId)
    );
}

function countEnrolledInSection($sectionId)
{
    return (int) fetchValue("SELECT COUNT(*) FROM enrollments WHERE section_id = ? AND status = 'Enrolled'", array($sectionId));
}
function isAlreadyEnrolled($studentId, $sectionId)
{
    return (int) fetchValue(
        "SELECT COUNT(*) FROM enrollments WHERE student_id = ? AND section_id = ? AND status IN ('Enrolled', 'Pending Tagging')",
        array($studentId, $sectionId)
    ) > 0;
}
function totalEnrolledUnits($studentId)
{
    return (int) fetchValue(
        "SELECT COALESCE(SUM(s.units), 0) FROM enrollments e JOIN sections s ON s.id = e.section_id
         WHERE e.student_id = ? AND e.status = 'Enrolled'",
        array($studentId)
    );
}

function hasStudentScheduleConflict($studentId, $sectionId)
{
    $candidate = fetchOne('SELECT day, start_min, end_min FROM schedules WHERE section_id = ?', array($sectionId));
    if ($candidate === null) {
        return false;   
    }
    return (int) fetchValue(
        "SELECT COUNT(*) FROM enrollments e JOIN schedules sc ON sc.section_id = e.section_id
         WHERE e.student_id = ? AND e.status = 'Enrolled' AND sc.day = ? AND sc.start_min < ? AND sc.end_min > ?",
        array($studentId, $candidate['day'], (int) $candidate['end_min'], (int) $candidate['start_min'])
    ) > 0;
}

function countPendingTagging($studentId)
{
    return (int) fetchValue("SELECT COUNT(*) FROM enrollments WHERE student_id = ? AND status = 'Pending Tagging'", array($studentId));
}
function insertEnrollment($studentId, $sectionId, $type, $status)
{
    runQuery(
        'INSERT INTO enrollments (student_id, section_id, enrollment_type, status) VALUES (?, ?, ?, ?)',
        array($studentId, $sectionId, $type, $status)
    );
    return (int) db()->lastInsertId();
}
function findEnrolledRow($studentId, $sectionId)
{
    return fetchOne(
        "SELECT id FROM enrollments WHERE student_id = ? AND section_id = ? AND status = 'Enrolled' LIMIT 1",
        array($studentId, $sectionId)
    );
}
function findEnrollmentForUpdate($enrollmentId)
{
    return fetchOne('SELECT id, student_id, section_id, status FROM enrollments WHERE id = ? FOR UPDATE', array($enrollmentId));
}
function setEnrollmentStatus($enrollmentId, $status, $approvedBy = null)
{
    runQuery('UPDATE enrollments SET status = ?, approved_by = ? WHERE id = ?', array($status, $approvedBy, $enrollmentId));
}
function failInTransaction($error)
{
    if (db()->inTransaction()) {
        db()->rollBack();
    }
    sendError($error);
}

// ENDPOINTS 
function handleEnrollments()
{
    $user = requireLogin();
    requireRole($user, array('Student'));

    $body = readJsonBody();
    $action = strtolower((string) bodyValue($body, 'action', 'add'));
    $sectionId = (int) bodyValue($body, 'section_id', 0);
    $type = ucfirst(strtolower((string) bodyValue($body, 'type', 'Regular')));

    if ($action === 'drop') {
        dropSubject($user, $sectionId);
    } elseif ($action === 'add' && ($type === 'Regular' || $type === 'Tagged')) {
        addSubject($user, $sectionId, $type);
    } else {
        sendError(makeError('INVALID_SUBMISSION', 'action must be add or drop, and type must be Regular or Tagged'));
    }
}
function addSubject($user, $sectionId, $type)
{
    $studentId = $user['user_id'];
    $now = time();

    db()->beginTransaction();
    $section = findSectionWithTerm($sectionId, true);
    if ($section === null) {
        failInTransaction(makeError('NOT_FOUND', 'Section not found'));
    }

    $error = validateEnrollmentRequest(
        $now,
        (int) $section['enroll_start'],
        (int) $section['enroll_end'],
        isAlreadyEnrolled($studentId, $sectionId)
    );
    if ($error === null && $type === 'Tagged') {
        $error = validateTaggingRequest($user['student_type'], countPendingTagging($studentId));
        if ($error === null && hasStudentScheduleConflict($studentId, $sectionId)) {
            $error = makeError('SCHEDULE_CONFLICT', 'Conflicts with a subject you are already enrolled in');
        }
    }
    if ($error === null && $type === 'Regular') {
        $error = validateSectionFit(
            countEnrolledInSection($sectionId),
            (int) $section['capacity'],
            hasStudentScheduleConflict($studentId, $sectionId),
            totalEnrolledUnits($studentId),
            (int) $section['units']
        );
    }
    if ($error !== null) {
        failInTransaction($error);
    }

    $status = ($type === 'Tagged') ? 'Pending Tagging' : 'Enrolled';
    $enrollmentId = insertEnrollment($studentId, $sectionId, $type, $status);
    db()->commit();
    sendJson(array('enrollment_id' => $enrollmentId, 'status' => $status), 201);
}
function dropSubject($user, $sectionId)
{
    $section = findSectionWithTerm($sectionId);
    if ($section === null) {
        sendError(makeError('NOT_FOUND', 'Section not found'));
    }
    $error = validateDrop(time(), (int) $section['enroll_start'], (int) $section['add_drop_deadline']);
    if ($error !== null) {
        sendError($error);
    }
    $row = findEnrolledRow($user['user_id'], $sectionId);
    if ($row === null) {
        sendError(makeError('NOT_FOUND', 'You are not enrolled in this section'));
    }
    setEnrollmentStatus((int) $row['id'], 'Dropped');
    sendJson(array('message' => 'Subject dropped'));
}
function handleReviewTagging($enrollmentId)
{
    $user = requireLogin();
    requireRole($user, array('Registrar', 'Admin'));

    $body = readJsonBody();
    if (!isset($body['approve']) || !is_bool($body['approve'])) {
        sendError(makeError('INVALID_SUBMISSION', 'approve must be true or false'));
    }
    $approve = $body['approve'];

    db()->beginTransaction();
    $enrollment = findEnrollmentForUpdate($enrollmentId);
    if ($enrollment === null) {
        failInTransaction(makeError('NOT_FOUND', 'Tagging request not found'));
    }
    $error = validateTaggingReview($enrollment['status']);
    if ($error !== null) {
        failInTransaction($error);
    }

    if (!$approve) {
        setEnrollmentStatus($enrollmentId, 'Rejected', $user['user_id']);
        db()->commit();
        sendJson(array('message' => 'Tagging rejected'));
    }

    $studentId = (int) $enrollment['student_id'];
    $sectionId = (int) $enrollment['section_id'];
    $section = findSectionWithTerm($sectionId, true);
    $error = validateSectionFit(
        countEnrolledInSection($sectionId),
        (int) $section['capacity'],
        hasStudentScheduleConflict($studentId, $sectionId),
        totalEnrolledUnits($studentId),
        (int) $section['units']
    );
    if ($error !== null) {
        failInTransaction($error);
    }
    setEnrollmentStatus($enrollmentId, 'Enrolled', $user['user_id']);
    db()->commit();
    sendJson(array('message' => 'Tagging approved'));
}
