<?php

function isApiKeyConfigured($expected)
{
    return strlen($expected) >= 16;   
}

function validateApiKey($provided, $expected)
{
    if (!isApiKeyConfigured($expected)) {
        return makeError('SERVER_MISCONFIGURED', 'API key is not configured on the server');
    }
    if ($provided === '') {
        return makeError('API_KEY_MISSING', 'X-API-Key header is required');
    }
    if (!hash_equals($expected, $provided)) {   
        return makeError('API_KEY_INVALID', 'API key is invalid');
    }
    return null;
}

function requireApiKey()
{
    $provided = isset($_SERVER['HTTP_X_API_KEY']) ? $_SERVER['HTTP_X_API_KEY'] : '';
    $error = validateApiKey($provided, env('SMS_API_KEY'));
    if ($error !== null) {
        sendError($error);
    }
}
