<?php

declare(strict_types=1);

namespace TroopTracker\Plugins\OutsideTroops\Support;

use App\Models\Event;
use App\Models\EventType;
use App\Models\Organization;
use App\Plugins\PluginManager;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * The plugin's settings and the Outside Troop event type its events use.
 */
class OutsideTroops
{
    public const SLUG = 'outside-troops';

    public const EVENT_TYPE = 'Outside Troop';

    /** Troops before the 501st Legion was founded can't be real. */
    public const EARLIEST_DATE = '1997-01-01';

    public function __construct(private readonly PluginManager $plugins) {}

    /**
     * The organization outside troops are filed under, or null while the setting doesn't
     * name one.
     */
    public function hostOrganization(): ?Organization
    {
        $name = trim((string) $this->plugins->setting(self::SLUG, 'host_organization'));

        return $name === '' ? null : Organization::where(Organization::NAME, $name)->first();
    }

    /**
     * The day this garrison started using the tracker. Its own troops before then may be
     * missing; later ones are in the tracker already. Null when not set or not a date.
     */
    public function trackerStartDate(): ?CarbonImmutable
    {
        $value = trim((string) $this->plugins->setting(self::SLUG, 'tracker_start_date'));

        if ($value === '')
        {
            return null;
        }

        try
        {
            return CarbonImmutable::createFromFormat('!Y-m-d', $value, config('app.timezone')) ?: null;
        }
        catch (Throwable)
        {
            return null;
        }
    }

    /**
     * Not offered on the event form (inactive) and counted like any troop. Costumed, so the
     * event page shows the costume the trooper picked.
     */
    public function eventType(): EventType
    {
        return EventType::firstOrCreate(
            [EventType::NAME => self::EVENT_TYPE],
            [
                EventType::DESCRIPTION => 'A troop added from a troop credit request: this garrison\'s from before the tracker, or another garrison\'s or group\'s.',
                EventType::SORT_ORDER => ((int) EventType::max(EventType::SORT_ORDER)) + 1,
                EventType::IS_COUNTED => true,
                EventType::IS_COSTUME_REQUIRED => true,
                EventType::IS_ACTIVE => false,
            ],
        );
    }

    public function isOutsideTroop(Event $event): bool
    {
        return $event->event_type_id !== null
            && EventType::whereKey($event->event_type_id)->where(EventType::NAME, self::EVENT_TYPE)->exists();
    }
}
