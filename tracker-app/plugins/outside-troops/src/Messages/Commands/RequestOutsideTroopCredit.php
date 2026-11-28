<?php

declare(strict_types=1);

namespace TroopTracker\Plugins\OutsideTroops\Messages\Commands;

use App\Enums\EventStatus;
use App\Messages\Events\Commands\Corrections\RequestTroopCorrection;
use App\Messages\Events\Commands\CreateEvent;
use App\Models\Event;
use App\Models\EventOrganization;
use App\Models\Organization;
use App\Models\TroopCorrection;
use App\Models\Trooper;
use Carbon\CarbonImmutable;
use Hyperdrive\Concerns\ShouldBeTransactional;
use Hyperdrive\Message;
use TroopTracker\Plugins\OutsideTroops\Support\OutsideTroops;

/**
 * A trooper asks for credit for a troop the tracker doesn't have. The troop becomes a
 * completed Outside Troop event, then the core request for troop credit takes over.
 *
 * Created completed, the event posts no forum thread, Discord message or notifications.
 * It has no creator, so it has no event coordinator either: every request for it, this
 * one and any later trooper's, goes to moderators.
 *
 * @method static TroopCorrection call(Trooper $trooper, Organization $host, string $name, string $troop_date, int $hours, string $venue, string $details, ?string $hosted_by = null, ?int $costume_id = null)
 */
final class RequestOutsideTroopCredit extends Message
{
    use ShouldBeTransactional;

    /** Troops get noon as a start time; nobody is asked for one. */
    private const STARTS_AT = '12:00';

    /**
     * @param  string  $troop_date  Y-m-d
     * @param  string|null  $hosted_by  The other garrison or group that ran it; null for this garrison's own
     */
    public function __construct(
        private readonly Trooper $trooper,
        private readonly Organization $host,
        private readonly string $name,
        private readonly string $troop_date,
        private readonly int $hours,
        private readonly string $venue,
        private readonly string $details,
        private readonly ?string $hosted_by = null,
        private readonly ?int $costume_id = null,
    ) {}

    public function handle(): TroopCorrection
    {
        $event = $this->createEvent();

        return RequestTroopCorrection::call(
            trooper: $this->trooper,
            event: $event,
            details: $this->details,
            costume_id: $this->costume_id,
        );
    }

    private function createEvent(): Event
    {
        $starts_at = CarbonImmutable::parse("{$this->troop_date} ".self::STARTS_AT, config('app.timezone'));
        $hosted_by = $this->hosted_by !== null ? trim($this->hosted_by) : '';

        $event = CreateEvent::call(data: [
            'organization_id' => $this->host->id,
            Event::NAME => $hosted_by === '' ? trim($this->name) : trim($this->name)." ({$hosted_by})",
            Event::STATUS => EventStatus::CLOSED,
            Event::EVENT_TYPE_ID => app(OutsideTroops::class)->eventType()->id,
            Event::VENUE => trim($this->venue),
            Event::EVENT_START => $starts_at,
            Event::EVENT_END => $starts_at->addHours($this->hours),
            Event::COMMENTS => $hosted_by === ''
                ? 'Added from a request for troop credit, for a troop from before the tracker.'
                : "Added from a request for troop credit. Run by {$hosted_by}.",
            'organizations' => $this->everyClub(),
        ]);

        // Nobody here ran it, so nobody is asked to confirm troops at it.
        Event::whereKey($event->id)->toBase()->update([Event::CREATED_ID => null]);
        $event->created_id = null;
        $event->syncOriginalAttribute(Event::CREATED_ID);
        $event->unsetRelation('created_by');

        return $event;
    }

    /**
     * Any club's troopers can attach to the troop later, so each can pick their costumes.
     *
     * @return array<int, array<string, mixed>>
     */
    private function everyClub(): array
    {
        return Organization::whereNull(Organization::PARENT_ID)
            ->pluck(Organization::ID)
            ->mapWithKeys(fn (int $id): array => [$id => [
                EventOrganization::CAN_ATTEND => true,
                EventOrganization::TROOPERS_ALLOWED => null,
                EventOrganization::HANDLERS_ALLOWED => null,
            ]])
            ->all();
    }
}
