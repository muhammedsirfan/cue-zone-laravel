<?php

declare(strict_types=1);

use App\Enums\FoundationApiError;
use App\Support\Api\ApiException;

it('does not let extra override the reserved error keys', function (): void {
    $body = ApiException::of(
        FoundationApiError::Conflict,
        message: 'Real message',
        extra: ['code' => 'hijacked', 'message' => 'hijacked', 'meta' => ['x' => 1], 'data' => ['ok' => true]],
    )->render()->getData(true);

    expect($body['code'])->toBe('conflict')
        ->and($body['message'])->toBe('Real message')
        ->and($body['meta'])->toBeNull()
        ->and($body['data'])->toBe(['ok' => true]);
});
