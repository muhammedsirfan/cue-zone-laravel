<?php

declare(strict_types=1);

namespace App\Enums;

use App\Contracts\ApiErrorCode;
use Symfony\Component\HttpFoundation\Response;

/**
 * The generic `api/*` error codes, and the ones foundation code throws. A
 * project adds its own to {@see ProjectApiError}.
 */
enum FoundationApiError: string implements ApiErrorCode
{
    case ValidationFailed = 'validation_failed';
    case Unauthenticated = 'unauthenticated';
    case Forbidden = 'forbidden';
    case NotFound = 'not_found';
    case MethodNotAllowed = 'method_not_allowed';
    case Conflict = 'conflict';
    case TooManyRequests = 'too_many_requests';
    case ServerError = 'server_error';
    case HttpError = 'http_error';
    case IdempotencyConflict = 'idempotency_conflict';
    case IdempotencyInProgress = 'idempotency_in_progress';
    case IdempotencyKeyRequired = 'idempotency_key_required';
    case MethodOverrideNotAllowed = 'method_override_not_allowed';
    case OtpInvalid = 'otp_invalid';
    case OtpExpired = 'otp_expired';
    case OtpLocked = 'otp_locked';
    case OtpResendTooSoon = 'otp_resend_too_soon';
    case OtpSendLimit = 'otp_send_limit';
    case OtpDestinationNotAllowed = 'otp_destination_not_allowed';
    case CaptchaRequired = 'captcha_required';
    case DeletionBlocked = 'deletion_blocked';
    case Maintenance = 'maintenance';

    /** The code for a framework error that carries none of its own. */
    public static function forStatus(int $status): self
    {
        return match (true) {
            $status === Response::HTTP_UNAUTHORIZED => self::Unauthenticated,
            $status === Response::HTTP_FORBIDDEN => self::Forbidden,
            $status === Response::HTTP_NOT_FOUND => self::NotFound,
            $status === Response::HTTP_METHOD_NOT_ALLOWED => self::MethodNotAllowed,
            $status === Response::HTTP_CONFLICT => self::Conflict,
            $status === Response::HTTP_UNPROCESSABLE_ENTITY => self::ValidationFailed,
            $status === Response::HTTP_TOO_MANY_REQUESTS => self::TooManyRequests,
            $status >= Response::HTTP_INTERNAL_SERVER_ERROR => self::ServerError,
            default => self::HttpError,
        };
    }

    public function status(): int
    {
        return match ($this) {
            self::ValidationFailed, self::OtpInvalid, self::OtpExpired, self::OtpDestinationNotAllowed, self::CaptchaRequired => Response::HTTP_UNPROCESSABLE_ENTITY,
            self::Unauthenticated => Response::HTTP_UNAUTHORIZED,
            self::Forbidden => Response::HTTP_FORBIDDEN,
            self::NotFound => Response::HTTP_NOT_FOUND,
            self::MethodNotAllowed => Response::HTTP_METHOD_NOT_ALLOWED,
            self::Conflict, self::DeletionBlocked, self::IdempotencyConflict, self::IdempotencyInProgress => Response::HTTP_CONFLICT,
            self::TooManyRequests, self::OtpLocked, self::OtpResendTooSoon, self::OtpSendLimit => Response::HTTP_TOO_MANY_REQUESTS,
            self::ServerError => Response::HTTP_INTERNAL_SERVER_ERROR,
            self::Maintenance => Response::HTTP_SERVICE_UNAVAILABLE,
            self::IdempotencyKeyRequired => Response::HTTP_PRECONDITION_REQUIRED,
            self::HttpError, self::MethodOverrideNotAllowed => Response::HTTP_BAD_REQUEST,
        };
    }
}
