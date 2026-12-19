<?php

declare(strict_types=1);

namespace App\Support\Notifications\Contracts;

/**
 * A channel whose recipients are delivered by queued jobs after the campaign job
 * returns. It owns its delivery row's counters through
 * {@see \App\Support\Notifications\CampaignDeliveryLedger}, so the campaign job
 * must not overwrite them with the totals it saw at dispatch time.
 */
interface SettlesDeliveryLater {}
