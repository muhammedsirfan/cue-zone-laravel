<?php

declare(strict_types=1);

namespace App\Support\Voice;

enum VoiceEventType: string
{
    case CallStarted = 'call_started';
    case CallEnded = 'call_ended';
    case ToolCalled = 'tool_called';
    case TranscriptReady = 'transcript_ready';
    case RecordingReady = 'recording_ready';
    case LineFailed = 'line_failed';
}
