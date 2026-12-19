<?php

declare(strict_types=1);

namespace App\Support\Notifications;

use RuntimeException;

/**
 * A channel stopped on purpose part-way through (a daily cap was reached), as
 * opposed to failing. The job records the reason on that channel's row and does
 * not retry it, since another attempt meets the same cap.
 */
final class ChannelStoppedSending extends RuntimeException {}
