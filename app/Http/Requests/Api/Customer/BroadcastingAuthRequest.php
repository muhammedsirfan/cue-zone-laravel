<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Customer;

use App\Http\Requests\BaseFormRequest;

/** The Pusher-protocol handshake the WebSocket client posts for a private channel. */
final class BroadcastingAuthRequest extends BaseFormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'socket_id' => ['required', 'string', 'max:64', 'regex:/\A\d+\.\d+\z/'],
            'channel_name' => ['required', 'string', 'max:255', 'regex:/\Aprivate-customer\.[0-9a-f-]{36}\z/'],
        ];
    }
}
