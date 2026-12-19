<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Support\Voice\VoiceEvent;
use App\Support\Voice\VoiceResult;

/**
 * The seam between QUE ZONE and a managed voice-agent platform (SRS FR-AI-10).
 *
 * Ticketing, plans and the status page only ever talk to this contract. A
 * platform is one class registered in `config/project/voice.php` and chosen
 * with VOICE_DRIVER; `off`, `log` and `fake` ship. Line references (`$lineRef`)
 * and agent references are the platform's own identifiers, stored by QUE ZONE.
 */
interface VoiceAgentDriver
{
    /** Short machine name, e.g. `off`, `log`, `fake`. */
    public function name(): string;

    /** Whether this driver can place and answer real calls. */
    public function isAvailable(): bool;

    /**
     * Create or update the ready-made agent for one vendor (FR-AI-5).
     *
     * @param  array{vendor_id: int, greeting: string, languages: list<string>, working_hours: array<string, mixed>, faq: list<array{question: string, answer: string}>, handover_number: ?string, outbound_enabled: bool, agent_ref?: ?string}  $settings
     */
    public function setupAgent(array $settings): VoiceResult;

    /**
     * Connect a vendor's business number (FR-AI-2).
     *
     * @param  array{method: string, business_number: string, sip?: array<string, string>}  $line
     */
    public function connectNumber(array $line): VoiceResult;

    /** Send the one-time ownership code to the business number (FR-AI-3 step 1). */
    public function sendOwnershipCode(string $businessNumberE164, string $code): VoiceResult;

    /** Place the incoming-path test (FR-AI-3 step 2). */
    public function testIncoming(string $lineRef): VoiceResult;

    /** Call the given phone from the business number (FR-AI-3 step 3). */
    public function testOutgoing(string $lineRef, string $toE164): VoiceResult;

    /** Automatic health check after go-live (FR-AI-3). */
    public function checkLineHealth(string $lineRef): VoiceResult;

    /**
     * Start an AI call to inform a customer (FR-AI-6, later phase).
     *
     * @param  array<string, mixed>  $context
     */
    public function startOutgoingCall(string $lineRef, string $toE164, array $context): VoiceResult;

    /** Hand a live call to staff (FR-AI-7). */
    public function transferCall(string $callRef, string $toE164): VoiceResult;

    /**
     * Turn a platform webhook into a QUE ZONE event, or null when it is not one
     * this driver recognises or its signature is invalid.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $headers
     */
    public function parseEvent(array $payload, array $headers): ?VoiceEvent;
}
