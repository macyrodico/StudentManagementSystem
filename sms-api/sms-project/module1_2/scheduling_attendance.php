<?php
// Attendance and Class Scheduling.
// RULES 
function isValidDay($day)
{
    return in_array($day, array('Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'), true);
}
function isValidTimeSlot($startMin, $endMin)
{
    if ($startMin < 7 * 60 || $endMin > 21 * 60) {   
        return false;
    }
    $length = $endMin - $startMin;
    return $length >= 30 && $length <= 240;          
}
function isValidRoom($room)
{
    return $room !== '' && strlen($room) <= 20;
}
function timeToMinutes($time)
{
    if (!preg_match('/^([01][0-9]|2[0-3]):([0-5][0-9])$/', $time, $m)) {
        return -1;
    }
    return ((int) $m[1]) * 60 + (int) $m[2];
}
function minutesToTime($minutes)
{
    return sprintf('%02d:%02d', intdiv((int) $minutes, 60), ((int) $minutes) % 60);
}
function validateScheduleFields($sectionId, $facultyId, $day, $startMin, $endMin, $room)
{
    if ($sectionId < 1 || $facultyId < 1 || !isValidDay($day) ||
        !isValidTimeSlot($startMin, $endMin) || !isValidRoom($room)) {
        return makeError('INVALID_SCHEDULE', 'Invalid section, faculty, day (Mon-Sat), time (07:00-21:00, 30-240 min) or room');
    }
    return null;
}
function validateScheduleConflicts($sectionAlreadyScheduled, $roomConflict, $facultyConflict, $facultyClassesThatDay)
{
    if ($sectionAlreadyScheduled) {
        return makeError('DUPLICATE_SCHEDULE', 'This section already has a schedule');
    }
    if ($roomConflict) {
        return makeError('ROOM_CONFLICT', 'Room is already booked at that time');
    }
    if ($facultyConflict) {
        return makeError('FACULTY_CONFLICT', 'Faculty already has a class at that time');
    }
    if ($facultyClassesThatDay >= 4) {   
        return makeError('FACULTY_LOAD_LIMIT', 'Faculty already has the maximum classes for that day');
    }
    return null;
}
function isValidAttendanceStatus($status)
{
    return in_array($status, array('P', 'A', 'L', 'E'), true);   
}
function isValidDate($date)
{
    if (!preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/', $date, $m)) {
        return false;
    }
    return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
}
function validateAttendanceSubmission($actorFacultyId, $sectionFacultyId, $date, $status, $alreadyRecorded)
{
    if ($actorFacultyId !== $sectionFacultyId) {
        return makeError('NOT_ASSIGNED_FACULTY', 'You are not assigned to this section');
    }
    if (!isValidDate($date)) {
        return makeError('INVALID_DATE', 'Date must be a real date in YYYY-MM-DD format');
    }
    if (!isValidAttendanceStatus($status)) {
        return makeError('INVALID_STATUS', 'Status must be P, A, L or E');
    }
    if ($alreadyRecorded) {
        return makeError('DUPLICATE_ATTENDANCE', 'Attendance already recorded for that date');
    }
    return null;
}
function hasExceededAbsenceLimit($absences)
{
    return $absences > 5;
}
function canViewStudentAttendance($role, $actorId, $studentId)
{
    if ($role === 'Student') {
        return $actorId === $studentId;
    }
    return $role === 'Faculty' || $role === 'Registrar' || $role === 'Admin';
}

// DATABASE 
{
    $row = fetchOne('SELECT role FROM users WHERE id = ?', array($userId));
    return ($row === null) ? null : $row['role'];
}

function sectionExists($sectionId)
{
    return (int) fetchValue('SELECT COUNT(*) FROM sections WHERE id = ?', array($sectionId)) > 0;
}

function isSectionScheduled($sectionId)
{
    return (int) fetchValue('SELECT COUNT(*) FROM schedules WHERE section_id = ?', array($sectionId)) > 0;
}

function hasRoomConflictInDb($day, $startMin, $endMin, $room)
{
    return (int) fetchValue(
        'SELECT COUNT(*) FROM schedules WHERE day = ? AND room = ? AND start_min < ? AND end_min > ?',
        array($day, $room, $endMin, $startMin)
    ) > 0;
}

function hasFacultyConflictInDb($day, $startMin, $endMin, $facultyId)
{
    return (int) fetchValue(
        'SELECT COUNT(*) FROM schedules WHERE day = ? AND faculty_id = ? AND start_min < ? AND end_min > ?',
        array($day, $facultyId, $endMin, $startMin)
    ) > 0;
}

function countFacultyClassesOnDay($facultyId, $day)
{
    return (int) fetchValue('SELECT COUNT(*) FROM schedules WHERE faculty_id = ? AND day = ?', array($facultyId, $day));
}

function insertSchedule($sectionId, $facultyId, $day, $startMin, $endMin, $room)
{
    runQuery(
        'INSERT INTO schedules (section_id, faculty_id, day, start_min, end_min, room) VALUES (?, ?, ?, ?, ?, ?)',
        array($sectionId, $facultyId, $day, $startMin, $endMin, $room)
    );
    return (int) db()->lastInsertId();
}

function listSchedules($user, $sectionId, $facultyId, $page, $limit)
{
    $where = array('1 = 1');
    $params = array();
    if ($user['role'] === 'Faculty') {
        $where[] = 'sc.faculty_id = ?';
        $params[] = $user['user_id'];
    }
    if ($user['role'] === 'Student') {
        $where[] = "sc.section_id IN (SELECT section_id FROM enrollments WHERE student_id = ? AND status = 'Enrolled')";
        $params[] = $user['user_id'];
    }
    if ($sectionId > 0) {
        $where[] = 'sc.section_id = ?';
        $params[] = $sectionId;
    }
    if ($facultyId > 0) {
        $where[] = 'sc.faculty_id = ?';
        $params[] = $facultyId;
    }
    $whereSql = implode(' AND ', $where);
    $offset = ($page - 1) * $limit;

    $total = (int) fetchValue('SELECT COUNT(*) FROM schedules sc WHERE ' . $whereSql, $params);
    $rows = fetchAllRows(
        'SELECT sc.id, sc.section_id, s.subject_code, s.subject_title, sc.faculty_id, u.full_name AS faculty_name,
                sc.day, sc.start_min, sc.end_min, sc.room
         FROM schedules sc
         JOIN sections s ON s.id = sc.section_id
         JOIN users u ON u.id = sc.faculty_id
         WHERE ' . $whereSql . '
         ORDER BY sc.day, sc.start_min
         LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset,
        $params
    );
    return array('total' => $total, 'rows' => $rows);
}

function findEnrollmentWithFaculty($enrollmentId)
{
    return fetchOne(
        'SELECT e.id, e.status, sc.faculty_id
         FROM enrollments e JOIN schedules sc ON sc.section_id = e.section_id
         WHERE e.id = ?',
        array($enrollmentId)
    );
}

function attendanceExists($enrollmentId, $date)
{
    return (int) fetchValue(
        'SELECT COUNT(*) FROM attendance WHERE enrollment_id = ? AND attendance_date = ?',
        array($enrollmentId, $date)
    ) > 0;
}

function insertAttendance($enrollmentId, $date, $status)
{
    runQuery(
        'INSERT INTO attendance (enrollment_id, attendance_date, status) VALUES (?, ?, ?)',
        array($enrollmentId, $date, $status)
    );
    return (int) db()->lastInsertId();
}

function getAttendanceSummary($studentId)
{
    return fetchAllRows(
        "SELECT e.id AS enrollment_id, s.subject_code, s.subject_title,
                COUNT(a.id) AS days_recorded,
                COALESCE(SUM(a.status = 'A'), 0) AS absences
         FROM enrollments e
         JOIN sections s ON s.id = e.section_id
         LEFT JOIN attendance a ON a.enrollment_id = e.id
         WHERE e.student_id = ? AND e.status = 'Enrolled'
         GROUP BY e.id, s.subject_code, s.subject_title",
        array($studentId)
    );
}

function getAttendanceRecords($enrollmentId)
{
    return fetchAllRows(
        'SELECT attendance_date AS date, status FROM attendance WHERE enrollment_id = ? ORDER BY attendance_date',
        array($enrollmentId)
    );
}

// ENDPOINTS 
// POST /schedules  (Admin)
function handleCreateSchedule()
{
    $user = requireLogin();
    requireRole($user, array('Admin'));

    $body = readJsonBody();
    $sectionId = (int) bodyValue($body, 'section_id', 0);
    $facultyId = (int) bodyValue($body, 'faculty_id', 0);
    $day = (string) bodyValue($body, 'day');
    $startMin = timeToMinutes((string) bodyValue($body, 'start_time'));
    $endMin = timeToMinutes((string) bodyValue($body, 'end_time'));
    $room = trim((string) bodyValue($body, 'room'));

    $error = validateScheduleFields($sectionId, $facultyId, $day, $startMin, $endMin, $room);
    if ($error !== null) {
        sendError($error);
    }
    if (!sectionExists($sectionId)) {
        sendError(makeError('NOT_FOUND', 'Section not found'));
    }
    if (getUserRole($facultyId) !== 'Faculty') {
        sendError(makeError('NOT_FOUND', 'Faculty not found'));
    }

    $error = validateScheduleConflicts(
        isSectionScheduled($sectionId),
        hasRoomConflictInDb($day, $startMin, $endMin, $room),
        hasFacultyConflictInDb($day, $startMin, $endMin, $facultyId),
        countFacultyClassesOnDay($facultyId, $day)
    );
    if ($error !== null) {
        sendError($error);
    }

    $scheduleId = insertSchedule($sectionId, $facultyId, $day, $startMin, $endMin, $room);
    sendJson(array('message' => 'Schedule created', 'schedule_id' => $scheduleId), 201);
}

// GET /schedules?page=1&limit=10&section_id=1&faculty_id=2  (all roles)
function handleListSchedules()
{
    $user = requireLogin();
    $page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
    $limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 10;
    $sectionId = isset($_GET['section_id']) ? (int) $_GET['section_id'] : 0;
    $facultyId = isset($_GET['faculty_id']) ? (int) $_GET['faculty_id'] : 0;

    $error = validatePagination($page, $limit);
    if ($error !== null) {
        sendError($error);
    }

    $result = listSchedules($user, $sectionId, $facultyId, $page, $limit);
    $schedules = array();
    foreach ($result['rows'] as $row) {
        $schedules[] = array(
            'id' => (int) $row['id'],
            'section_id' => (int) $row['section_id'],
            'subject_code' => $row['subject_code'],
            'subject_title' => $row['subject_title'],
            'faculty_id' => (int) $row['faculty_id'],
            'faculty_name' => $row['faculty_name'],
            'day' => $row['day'],
            'start_time' => minutesToTime($row['start_min']),
            'end_time' => minutesToTime($row['end_min']),
            'room' => $row['room']
        );
    }
    sendJson(array('page' => $page, 'limit' => $limit, 'total' => $result['total'], 'schedules' => $schedules));
}

// POST /attendance  (Faculty)
function handleRecordAttendance()
{
    $user = requireLogin();
    requireRole($user, array('Faculty'));

    $body = readJsonBody();
    $enrollmentId = (int) bodyValue($body, 'enrollment_id', 0);
    $date = trim((string) bodyValue($body, 'date'));
    $status = strtoupper(trim((string) bodyValue($body, 'status')));

    $enrollment = findEnrollmentWithFaculty($enrollmentId);
    if ($enrollment === null) {
        sendError(makeError('NOT_FOUND', 'Enrollment not found, or its section has no schedule yet'));
    }
    if ($enrollment['status'] !== 'Enrolled') {
        sendError(makeError('INVALID_STATUS', 'Only enrolled students can have attendance'));
    }

    $error = validateAttendanceSubmission(
        $user['user_id'],
        (int) $enrollment['faculty_id'],
        $date,
        $status,
        attendanceExists($enrollmentId, $date)
    );
    if ($error !== null) {
        sendError($error);
    }

    $attendanceId = insertAttendance($enrollmentId, $date, $status);
    sendJson(array('message' => 'Attendance recorded', 'attendance_id' => $attendanceId), 201);
}

// GET /attendance/{student_id}  
function handleViewAttendance($studentId)
{
    $user = requireLogin();
    if (!canViewStudentAttendance($user['role'], $user['user_id'], $studentId)) {
        sendError(makeError('FORBIDDEN_ROLE', 'You can only view your own attendance'));
    }
    if (getUserRole($studentId) !== 'Student') {
        sendError(makeError('NOT_FOUND', 'Student not found'));
    }

    $subjects = array();
    foreach (getAttendanceSummary($studentId) as $row) {
        $absences = (int) $row['absences'];
        $subjects[] = array(
            'enrollment_id' => (int) $row['enrollment_id'],
            'subject_code' => $row['subject_code'],
            'subject_title' => $row['subject_title'],
            'days_recorded' => (int) $row['days_recorded'],
            'absences' => $absences,
            'exceeded_absence_limit' => hasExceededAbsenceLimit($absences),
            'records' => getAttendanceRecords((int) $row['enrollment_id'])
        );
    }
    sendJson(array('student_id' => $studentId, 'subjects' => $subjects));
}
