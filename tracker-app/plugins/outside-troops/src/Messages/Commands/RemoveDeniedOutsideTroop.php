<?php

declare(strict_types=1);

namespace TroopTracker\Plugins\OutsideTroops\Messages\Commands;

use App\Enums\TroopCorrectionStatus;
use App\Models\EventTrooper;
use App\Models\TroopCorrection;
use Hyperdrive\Message;
use TroopTracker\Plugins\OutsideTroops\Support\OutsideTroops;

/**
 * After a request for troop credit is denied: an Outside Troop event nobody is left on
 * (no credited troop, no request still waiting) is deleted, so turned-down troops don't
 * stay in Completed Events. The trooper's request still names it.
 *
 * @method static bool call(TroopCorrection $troop_correction)
 */
final class RemoveDeniedOutsideTroop extends Message
{
    public function __construct(private readonly TroopCorrection $troop_correction) {}

    public function handle(): bool
    {
        $event = $this->troop_correction->event;

        if ($this->troop_correction->status !== TroopCorrectionStatus::DENIED
            || $event === null
            || $event->trashed()
            || !app(OutsideTroops::class)->isOutsideTroop($event))
        {
            return false;
        }

        $anyone_left = EventTrooper::query()
            ->whereHas('event_shift', fn ($query) => $query->where('event_id', $event->id))
            ->exists();

        if ($anyone_left)
        {
            return false;
        }

        $event->delete();

        return true;
    }
}
