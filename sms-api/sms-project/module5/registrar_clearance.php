<?php

function createDocumentRequest(
    int $requestId,
    int $studentId,
    string $docType,
    int $copies,
    string $purpose
): array {
    return [
        'id' => $requestId,
        'student_id' => $studentId,
        'document_type' => $docType,
        'copies' => $copies,
        'purpose' => $purpose,
        'status' => 'Pending Clearance',
    ];
}

function isStudentCleared(float $unpaidBalance, bool $academicCleared): bool {
    if ($unpaidBalance > 0.0) {
        return false;
    }
    if (!$academicCleared) {
        return false;
    }
    return true;
}

function isValidCopies(int $copies): bool {
    return $copies >= 1 && $copies <= 5;
}

function isValidDocumentType(string $docType): bool {
    return in_array($docType, ['TOR', 'COR', 'Good Moral'], true);
}

function isValidRequestSubmission(string $docType, int $copies, string $purpose): bool {
    if (!isValidDocumentType($docType)) {
        return false;
    }
    if (!isValidCopies($copies)) {
        return false;
    }
    if ($purpose === '') {
        return false;
    }
    return true;
}

function advanceRequestStatus(array &$req): void {
    $status = $req['status'] ?? '';
    if ($status === 'Pending Clearance') {
        $req['status'] = 'Processing';
    } elseif ($status === 'Processing') {
        $req['status'] = 'Ready for Pick-up';
    } elseif ($status === 'Ready for Pick-up') {
        $req['status'] = 'Released';
    }
}

function tryAdvanceRequest(array &$req, float $unpaidBalance, bool $academicCleared): bool {
    if (!isStudentCleared($unpaidBalance, $academicCleared)) {
        return false;
    }
    advanceRequestStatus($req);
    return true;
}

function isRequestReleased(array $req): bool {
    return ($req['status'] ?? '') === 'Released';
}

function formatDocumentRequest(array $req): string {
    return "Request ID: " . ($req['id'] ?? '') . "\n"
         . "Student ID: " . ($req['student_id'] ?? '') . "\n"
         . "Document:   " . ($req['document_type'] ?? '') . "\n"
         . "Copies:     " . ($req['copies'] ?? '') . "\n"
         . "Purpose:    " . ($req['purpose'] ?? '') . "\n"
         . "Status:     " . ($req['status'] ?? '') . "\n";
}

// HTTP API Handlers 

function handleSubmitDocumentRequest()
{
    $body = readJsonBody();

    $studentId = (int) bodyValue($body, 'student_id', 0);
    $docType   = trim((string) bodyValue($body, 'document_type', ''));
    $copies    = (int) bodyValue($body, 'copies', 1);
    $purpose   = trim((string) bodyValue($body, 'purpose', ''));

    if ($studentId <= 0 || !isValidRequestSubmission($docType, $copies, $purpose)) {
        sendError(makeError('VALIDATION_ERROR', 'Invalid student_id, document_type (TOR, COR, Good Moral), copies (1-5), or empty purpose'));
    }

    runQuery(
        "INSERT INTO document_requests (student_id, document_type, copies, purpose, status)
         VALUES (?, ?, ?, ?, 'Pending Clearance')",
        array($studentId, $docType, $copies, $purpose)
    );
    $newId = (int) db()->lastInsertId();

    $req = createDocumentRequest($newId, $studentId, $docType, $copies, $purpose);
    sendJson($req, 201);
}

function handleListDocumentRequests()
{
    $page   = max(1, (int) ($_GET['page'] ?? 1));
    $limit  = min(100, max(1, (int) ($_GET['limit'] ?? 10)));
    $offset = ($page - 1) * $limit;

    $total = (int) fetchValue("SELECT COUNT(*) FROM document_requests");

    $stmt = db()->prepare("SELECT * FROM document_requests ORDER BY id DESC LIMIT :limit OFFSET :offset");
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    sendJson(array(
        'items' => $stmt->fetchAll(PDO::FETCH_ASSOC),
        'pagination' => array(
            'page'  => $page,
            'limit' => $limit,
            'total' => $total,
        ),
    ));
}

function handleAdvanceDocumentRequest($requestId)
{
    $requestId = (int) $requestId;
    $req = fetchOne("SELECT * FROM document_requests WHERE id = ? LIMIT 1", array($requestId));

    if ($req === null) {
        sendError(makeError('NOT_FOUND', 'Document request not found'));
    }

    if (isRequestReleased($req)) {
        sendError(makeError('CONFLICT', 'Request is already Released'));
    }

    $studentId = (int) $req['student_id'];

    // Check unpaid balance from Module 3.
    $unpaidBalance = (float) fetchValue(
        "SELECT COALESCE(SUM(balance), 0) FROM assessments WHERE student_id = ?",
        array($studentId)
    );

    // Check academic clearance from Module 4.
    $failedCount = (int) fetchValue(
        "SELECT COUNT(*)
         FROM grades g
         JOIN enrollments e ON e.id = g.enrollment_id
         WHERE e.student_id = ?
           AND (g.gwa > 3.00 OR g.standing IN ('Failed', 'INC', 'Dropped'))",
        array($studentId)
    );
    $academicCleared = ($failedCount === 0);

    if (!tryAdvanceRequest($req, $unpaidBalance, $academicCleared)) {
        sendError(makeError('CLEARANCE_HOLD', 'Student has unpaid balance or academic clearance hold'));
    }

    runQuery(
        "UPDATE document_requests SET status = ? WHERE id = ?",
        array($req['status'], $requestId)
    );

    sendJson($req);
}