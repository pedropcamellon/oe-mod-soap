<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Soap\AI;

enum ErrorCode: string
{
    case NOT_CONFIGURED = 'not_configured';
    case INVALID_SETTINGS = 'invalid_settings';
    case REMOTE_NOT_ALLOWED = 'remote_not_allowed';
    case UNREACHABLE = 'unreachable';
    case TIMEOUT = 'timeout';
    case AUTH_FAILED = 'auth_failed';
    case MODEL_NOT_FOUND = 'model_not_found';
    case BAD_RESPONSE = 'bad_response';
    case INTERNAL = 'internal';
}
