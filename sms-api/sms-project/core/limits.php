<?php

function makeError($code, $message)
{
    return array('code' => $code, 'message' => $message);
}

function isValidPage($page)
{
    return $page >= 1;
}

function isValidPageLimit($limit)
{
    return $limit >= 1 && $limit <= 50;
}

function isValidUnits($units)
{
    return $units >= 1 && $units <= 24;
}

function isValidRole($role)
{
    return in_array($role, array('Student', 'Faculty', 'Registrar', 'Cashier', 'Admin'), true);
}

function isWithinRequestRate($currentRequests, $maxAllowed)
{
    return $currentRequests < $maxAllowed;
}

function validatePagination($page, $limit)
{
    if (!isValidPage($page)) {
        return makeError('INVALID_PAGE', 'Page number must be 1 or greater');
    }
    if (!isValidPageLimit($limit)) {
        return makeError('LIMIT_EXCEEDED', 'Page limit must be between 1 and 50');
    }
    return null;
}
