<?php

declare(strict_types=1);

namespace Database\Seeders\MidwestGarrison;

use App\Enums\EventStatus;
use App\Enums\EventTrooperStatus;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Enums\OrganizationType;
use App\Jobs\SendTrooperRequestNotificationsJob;
use App\Messages\Events\Commands\Corrections\RequestTroopCorrection;
use App\Messages\Events\Commands\CreateEvent;
use App\Messages\Troopers\Commands\CreateTrooper;
use App\Messages\Troopers\Commands\Membership\CreateOrUpdateOrganizationMembership;
use App\Messages\Troopers\Commands\Membership\CreateTrooperRequest;
use App\Models\Event;
use App\Models\EventOrganization;
use App\Models\EventShift;
use App\Models\EventTrooper;
use App\Models\EventType;
use App\Models\Organization;
use App\Models\TroopCorrection;
use App\Models\Trooper;
use App\Notifications\Events\TroopCorrectionRequestedNotification;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;
use RuntimeException;

/**
 * STAGING ONLY (mwg/staging; never upstream). Practice items so each command staff tester meets
 * the situations in the test walkthrough without a second person: a "Did you make it?" troop, a
 * credit request to answer, an access request to approve, an event inside 7 days, a full event
 * and a coordinator who is only in the Rebel Legion. Everything is named "Practice", uses
 * made-up people at practice.example.test, and goes through the app's own code, so answering
 * works as it will for real but only touches made-up people. The weekly refresh rebuilds it.
 * Safe to run again: it only adds what is missing (new testers get their items).
 *
 * The only notifications are each tester's credit request in their bell. No email, push,
 * "new event" notice or forum thread comes from this seeder.
 */
class StagingPracticeSeeder extends Seeder
{
    public const PREFIX = 'Practice: ';

    private const DOMAIN = 'practice.example.test';

    private const STAFF_ROLES = [
        MembershipRole::MODERATOR,
        MembershipRole::STAFF_OFFICER,
        MembershipRole::SYSTEM_OWNER,
    ];

    private Organization $midwest;

    private CarbonImmutable $today;

    public function run(): void
    {
        if (config('app.env') !== 'staging' || config('mail.default') !== 'log')
        {
            throw new RuntimeException('Practice items are for the test site only (APP_ENV=staging, MAIL_MAILER=log).');
        }

        //  db:seed turns mass-assignment protection off; the app's own messages expect it on
        Model::reguard();

        $this->midwest = Organization::where(Organization::NAME, 'Midwest Garrison')->firstOrFail();
        $this->today = CarbonImmutable::today();

        $testers = $this->testers();
        $requests = $this->withoutAnnouncements(fn (): array => $this->seed($testers));

        foreach ($requests as $request)
        {
            Notification::sendNow($request->coordinator_trooper, new TroopCorrectionRequestedNotification($request), ['database']);
        }

        $this->command?->info(count($testers).' testers; '.count($requests).' new practice credit requests.');
    }

    /**
     * @param  Collection<int, Trooper>  $testers
     * @return array<int, TroopCorrection>
     */
    private function seed(Collection $testers): array
    {
        $this->seedSharedEvents();

        $closed = $this->closedEvent();
        $requests = [];

        foreach ($testers->values() as $index => $tester)
        {
            $this->signUp($closed->event_shifts->first(), $tester);

            $requests[] = $this->creditRequest($closed, $tester, $index + 1);

            if (in_array($tester->membership_role, self::STAFF_ROLES, true))
            {
                $this->accessRequest($tester, $index + 1);
            }
        }

        $closed->coordinator_trooper_id = null;
        $closed->save();

        return array_values(array_filter($requests));
    }

    /**
     * Active event coordinators and command staff: everyone the walkthrough's later steps are for.
     *
     * @return Collection<int, Trooper>
     */
    private function testers(): Collection
    {
        return Trooper::where(Trooper::MEMBERSHIP_STATUS, MembershipStatus::ACTIVE)
            ->whereIn(Trooper::MEMBERSHIP_ROLE, [MembershipRole::EVENT_COORDINATOR, ...self::STAFF_ROLES])
            ->where(Trooper::EMAIL, 'not like', '%@'.self::DOMAIN)
            ->orderBy(Trooper::ID)
            ->get();
    }

    /**
     * Run the seed with notifications and "new access request" notices held back (the requests
     * themselves still go through the app's code); returns what the seed returns.
     */
    private function withoutAnnouncements(callable $seed): array
    {
        $channels = app(ChannelManager::class);
        $bus = app(Dispatcher::class);
        Notification::fake();
        Bus::fake([SendTrooperRequestNotificationsJob::class]);

        try
        {
            return $seed();
        }
        finally
        {
            Notification::swap($channels);
            Bus::swap($bus);
        }
    }

    private function seedSharedEvents(): void
    {
        //  inside 7 days, so tentative isn't offered (the refresh runs Monday; this is Saturday)
        $saturday = $this->today->next(CarbonImmutable::SATURDAY);
        $this->event('Food Drive This Saturday', $saturday->setTime(10, 0), EventStatus::OPEN);

        $full = $this->event('Full Event', $this->today->addDays(12)->setTime(11, 0), EventStatus::OPEN, troopers_allowed: 1);
        $filler = $this->practiceTrooper('full', 'Practice Trooper (Full Event)');
        $this->signUp($full->event_shifts->first(), $filler);

        $pick = $this->event('Pick a Coordinator', $this->today->addDays(16)->setTime(13, 0), EventStatus::OPEN);
        $rebel = $this->rebelCoordinator();
        $this->signUp($pick->event_shifts->first(), $rebel);
    }

    private function closedEvent(): Event
    {
        $social = EventType::where(EventType::NAME, 'Social Event')->firstOrFail();

        return $this->event('Holiday Social', $this->today->subDay()->setTime(12, 0), EventStatus::CLOSED, event_type_id: $social->id);
    }

    private function event(
        string $name,
        CarbonImmutable $starts,
        EventStatus $status,
        ?int $troopers_allowed = null,
        ?int $event_type_id = null,
    ): Event {
        $existing = Event::where(Event::NAME, self::PREFIX.$name)->first();

        if ($existing !== null)
        {
            return $existing;
        }

        //  created as a draft so CreateEvent queues no "new event" notice, then opened or closed
        $event = CreateEvent::call(data: [
            Event::ORGANIZATION_ID => $this->midwest->id,
            Event::NAME => self::PREFIX.$name,
            Event::EVENT_TYPE_ID => $event_type_id,
            Event::STATUS => EventStatus::DRAFT,
            Event::EVENT_START => $starts,
            Event::EVENT_END => $starts->addHours(3),
            Event::TROOPERS_ALLOWED => $troopers_allowed,
            Event::VENUE => 'Practice Hall',
            Event::VENUE_ADDRESS => '50 W Washington St, Chicago, IL 60602',
            Event::LATITUDE => 41.8841,
            Event::LONGITUDE => -87.6302,
            Event::COMMENTS => 'A practice event on the test site. Try anything here; it isn\'t real.',
            'organizations' => $this->clubsThatCanAttend(),
        ]);

        return $this->setStatus($event, $status);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function clubsThatCanAttend(): array
    {
        return Organization::where(Organization::TYPE, OrganizationType::ORGANIZATION)
            ->pluck(Organization::ID)
            ->mapWithKeys(fn (int $id): array => [$id => [EventOrganization::CAN_ATTEND => true]])
            ->all();
    }

    private function setStatus(Event $event, EventStatus $status): Event
    {
        $event->status = $status;
        $event->create_notifications_sent_at = now();
        $event->save();

        foreach ($event->event_shifts as $shift)
        {
            $shift->status = $status;
            $shift->save();
        }

        return $event->refresh();
    }

    private function signUp(EventShift $shift, Trooper $trooper): void
    {
        $exists = EventTrooper::withTrashed()
            ->where(EventTrooper::EVENT_SHIFT_ID, $shift->id)
            ->where(EventTrooper::TROOPER_ID, $trooper->id)
            ->exists();

        if ($exists)
        {
            return;
        }

        EventTrooper::create([
            EventTrooper::EVENT_SHIFT_ID => $shift->id,
            EventTrooper::TROOPER_ID => $trooper->id,
            EventTrooper::STATUS => EventTrooperStatus::GOING,
            EventTrooper::IS_ATTENDING_WITHOUT_COSTUME => true,
            EventTrooper::SIGNED_UP_AT => now(),
        ]);
    }

    /**
     * A made-up member asks for credit on the closed practice event, with this tester as the
     * coordinator who answers. One requester per tester: a shift takes one request per person.
     */
    private function creditRequest(Event $closed, Trooper $tester, int $number): ?TroopCorrection
    {
        $email = "credit-{$tester->id}";

        if (Trooper::where(Trooper::EMAIL, $email.'@'.self::DOMAIN)->exists())
        {
            return null;
        }

        $requester = $this->practiceTrooper($email, sprintf('Practice Trooper %02d', $number));

        $closed->coordinator_trooper_id = $tester->id;
        $closed->save();
        $closed->setRelation('coordinator_trooper', $tester);

        return RequestTroopCorrection::call(
            trooper: $requester,
            event: $closed,
            details: 'I was at the welcome table all afternoon. (Practice request: confirm or deny it. It only changes this made-up member\'s record.)',
        );
    }

    private function accessRequest(Trooper $tester, int $number): void
    {
        $email = "recruit-{$tester->id}";

        if (Trooper::where(Trooper::EMAIL, $email.'@'.self::DOMAIN)->exists())
        {
            return;
        }

        $recruit = $this->createTrooper($email, sprintf('Practice Recruit %02d', $number), MembershipRole::MEMBER);
        $recruit->membership_status = MembershipStatus::PENDING;
        $recruit->save();

        CreateTrooperRequest::call(trooper: $recruit, organization: $this->midwest);
    }

    private function rebelCoordinator(): Trooper
    {
        $existing = Trooper::where(Trooper::EMAIL, 'rebel-coordinator@'.self::DOMAIN)->first();

        if ($existing !== null)
        {
            return $existing;
        }

        $rebel = Organization::where(Organization::NAME, 'Rebel Legion (Midwest)')->firstOrFail();
        $trooper = $this->createTrooper('rebel-coordinator', 'Practice Rebel Coordinator', MembershipRole::EVENT_COORDINATOR);
        $this->activate($trooper, $rebel);

        return $trooper;
    }

    private function practiceTrooper(string $email, string $name): Trooper
    {
        $existing = Trooper::where(Trooper::EMAIL, $email.'@'.self::DOMAIN)->first();

        if ($existing !== null)
        {
            return $existing;
        }

        $trooper = $this->createTrooper($email, $name, MembershipRole::MEMBER);
        $this->activate($trooper, $this->midwest);

        return $trooper;
    }

    private function createTrooper(string $email, string $name, MembershipRole $role): Trooper
    {
        return CreateTrooper::call(
            legal_name: $name,
            display_name: $name,
            email: $email.'@'.self::DOMAIN,
            membership_role: $role,
        );
    }

    private function activate(Trooper $trooper, Organization $organization): void
    {
        $trooper->membership_status = MembershipStatus::ACTIVE;
        $trooper->save();

        CreateOrUpdateOrganizationMembership::call(
            trooper_id: $trooper->id,
            primary_organization_id: $organization->getPrimaryClub()->id,
            organization_id: $organization->id,
            identifier: null,
        );
    }
}
