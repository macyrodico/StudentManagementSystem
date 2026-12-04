<?php
// Tuition Assessment, Billing and Payment Integration.

// RULES 
function computeTuitionAmount($units, $ratePerUnit = 500.00)
{
    return round(max(0, (int) $units) * $ratePerUnit, 2);
}

function computeBalance($tuition, $miscFees, $scholarship, $paidAmount)
{
    $net = max(0.00, round(((float) $tuition + (float) $miscFees) - (float) $scholarship, 2));
    return max(0.00, round($net - (float) $paidAmount, 2));
}

function canViewBilling($role, $actorId, $studentId)
{
    if ($role === 'Student') {
        return $actorId === $studentId;
    }
    return in_array($role, array('Cashier', 'Registrar', 'Admin'), true);
}
function validatePaymentRequest($amount, $balance)
{
    if (!is_numeric($amount) || (float) $amount <= 0) {
        return makeError('INVALID_AMOUNT', 'Payment amount must be greater than 0');
    }
    if ((float) $balance <= 0) {
        return makeError('NO_BALANCE_DUE', 'There is no remaining balance to pay');
    }
    if (round((float) $amount, 2) > round((float) $balance, 2)) {
        return makeError('OVERPAYMENT', 'Payment amount exceeds remaining balance');
    }
    return null;
}

// DATABASE 
function findStudentUser($studentId)
{
    return fetchOne(
        'SELECT id, school_id, full_name, email, role, student_type FROM users WHERE id = ? LIMIT 1',
        array($studentId)
    );
}

function getDefaultTermId()
{
    $row = fetchOne('SELECT id FROM terms ORDER BY id ASC LIMIT 1');
    return ($row === null) ? 1 : (int) $row['id'];
}

function getEnrolledUnitsForTerm($studentId, $termId)
{
    return (int) fetchValue(
        "SELECT COALESCE(SUM(s.units), 0)
         FROM enrollments e
         JOIN sections s ON s.id = e.section_id
         WHERE e.student_id = ? AND s.term_id = ? AND e.status = 'Enrolled'",
        array($studentId, $termId)
    );
}

function getTotalSucceededPayments($assessmentId)
{
    return (float) fetchValue(
        "SELECT COALESCE(SUM(amount), 0) FROM payments WHERE assessment_id = ? AND status = 'Succeeded'",
        array($assessmentId)
    );
}

function syncAssessmentRecord($studentId, $termId = null)
{
    if ($termId === null) {
        $termId = getDefaultTermId();
    }
    $units = getEnrolledUnitsForTerm($studentId, $termId);
    $tuition = computeTuitionAmount($units, 500.00);
    $miscFees = ($units > 0) ? 1500.00 : 0.00;

    $existing = fetchOne(
        'SELECT * FROM assessments WHERE student_id = ? AND term_id = ? LIMIT 1',
        array($studentId, $termId)
    );

    if ($existing === null) {
        $scholarship = 0.00;
        $balance = computeBalance($tuition, $miscFees, $scholarship, 0.00);
        $status = ($balance <= 0.00) ? 'Paid' : 'Unpaid';
        runQuery(
            'INSERT INTO assessments (student_id, term_id, enrolled_units, tuition_amount, misc_fees, scholarship_amount, balance, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            array($studentId, $termId, $units, $tuition, $miscFees, $scholarship, $balance, $status)
        );
        $assessmentId = (int) db()->lastInsertId();
    } else {
        $assessmentId = (int) $existing['id'];
        $scholarship = (float) $existing['scholarship_amount'];
        $paid = getTotalSucceededPayments($assessmentId);
        $balance = computeBalance($tuition, $miscFees, $scholarship, $paid);
        if ($balance <= 0.00) {
            $status = 'Paid';
        } elseif ($paid > 0.00) {
            $status = 'Partial';
        } else {
            $status = 'Unpaid';
        }
        runQuery(
            'UPDATE assessments
             SET enrolled_units = ?, tuition_amount = ?, misc_fees = ?, balance = ?, status = ?
             WHERE id = ?',
            array($units, $tuition, $miscFees, $balance, $status, $assessmentId)
        );
    }

    return fetchOne('SELECT * FROM assessments WHERE id = ? LIMIT 1', array($assessmentId));
}

function findAssessmentLocked($assessmentId)
{
    return fetchOne('SELECT * FROM assessments WHERE id = ? FOR UPDATE', array($assessmentId));
}

function insertPayment($assessmentId, $amount, $gatewayRef, $orNumber, $status)
{
    runQuery(
        'INSERT INTO payments (assessment_id, amount, currency, gateway_ref, or_number, status)
         VALUES (?, ?, ?, ?, ?, ?)',
        array($assessmentId, round((float) $amount, 2), 'PHP', $gatewayRef, $orNumber, $status)
    );
    return (int) db()->lastInsertId();
}

function updateAssessmentBalance($assessmentId, $balance, $status)
{
    runQuery(
        'UPDATE assessments SET balance = ?, status = ? WHERE id = ?',
        array(round((float) $balance, 2), $status, $assessmentId)
    );
}

// ENDPOINTS 
// GET /billings/{student_id}
function handleGetBilling($studentId)
{
    $user = requireLogin();
    if (!canViewBilling($user['role'], $user['user_id'], $studentId)) {
        sendError(makeError('FORBIDDEN_ROLE', 'You are not allowed to view this billing record'));
    }

    $student = findStudentUser($studentId);
    if ($student === null || $student['role'] !== 'Student') {
        sendError(makeError('NOT_FOUND', 'Student billing record not found'));
    }

    $assessment = syncAssessmentRecord($studentId);
    $paidTotal = getTotalSucceededPayments((int) $assessment['id']);
    $payments = fetchAllRows(
        'SELECT id, amount, currency, gateway_ref, or_number, status, paid_at
         FROM payments WHERE assessment_id = ? ORDER BY id DESC',
        array((int) $assessment['id'])
    );

    sendJson(array(
        'billing' => array(
            'assessment_id' => (int) $assessment['id'],
            'student_id' => (int) $student['id'],
            'school_id' => $student['school_id'],
            'student_name' => $student['full_name'],
            'term_id' => (int) $assessment['term_id'],
            'enrolled_units' => (int) $assessment['enrolled_units'],
            'tuition_amount' => (float) $assessment['tuition_amount'],
            'misc_fees' => (float) $assessment['misc_fees'],
            'scholarship_amount' => (float) $assessment['scholarship_amount'],
            'amount_paid' => round($paidTotal, 2),
            'balance' => (float) $assessment['balance'],
            'status' => $assessment['status']
        ),
        'payments' => $payments
    ));
}

// POST /payments/checkout
function handlePaymentCheckout()
{
    $user = requireLogin();
    requireRole($user, array('Student', 'Cashier'));

    $body = readJsonBody();
    $requestedStudentId = (int) bodyValue($body, 'student_id', 0);
    $studentId = ($user['role'] === 'Student' && $requestedStudentId === 0)
        ? (int) $user['user_id']
        : $requestedStudentId;

    if ($user['role'] === 'Student' && $studentId !== (int) $user['user_id']) {
        sendError(makeError('FORBIDDEN_ROLE', 'Students can only pay their own balance'));
    }

    $student = findStudentUser($studentId);
    if ($student === null || $student['role'] !== 'Student') {
        sendError(makeError('NOT_FOUND', 'Student not found'));
    }

    $amount = bodyValue($body, 'amount', 0);

    try {
        db()->beginTransaction();
        syncAssessmentRecord($studentId);
        $termId = getDefaultTermId();
        $row = fetchOne(
            'SELECT id FROM assessments WHERE student_id = ? AND term_id = ? LIMIT 1',
            array($studentId, $termId)
        );
        $assessment = findAssessmentLocked((int) $row['id']);
        $currentBalance = (float) $assessment['balance'];

        $error = validatePaymentRequest($amount, $currentBalance);
        if ($error !== null) {
            if (db()->inTransaction()) {
                db()->rollBack();
            }
            sendError($error);
        }

        $payAmount = round((float) $amount, 2);
        $newBalance = max(0.00, round($currentBalance - $payAmount, 2));
        $newStatus = ($newBalance <= 0.00) ? 'Paid' : 'Partial';
        $gatewayRef = 'SBX-' . strtoupper(bin2hex(random_bytes(6)));
        $orNumber = 'OR-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));

        $paymentId = insertPayment((int) $assessment['id'], $payAmount, $gatewayRef, $orNumber, 'Succeeded');
        updateAssessmentBalance((int) $assessment['id'], $newBalance, $newStatus);
        db()->commit();

        sendJson(array(
            'message' => 'Sandbox payment confirmed and Official Receipt issued',
            'payment_id' => $paymentId,
            'assessment_id' => (int) $assessment['id'],
            'student_id' => $studentId,
            'amount_paid' => $payAmount,
            'remaining_balance' => $newBalance,
            'status' => $newStatus,
            'gateway_ref' => $gatewayRef,
            'or_number' => $orNumber
        ), 201);
    } catch (Throwable $e) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        throw $e;
    }
}