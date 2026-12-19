<?php

declare(strict_types=1);

namespace Tests\Fixtures\Notifications;

use Illuminate\Notifications\Notification;

/**
 * A notification that skips the queue, so the arch rule has something to reject.
 */
final class UnqueuedNotification extends Notification {}
