<?php

declare(strict_types=1);

namespace TroopTracker\Plugins\OutsideTroops\Tests;

use App\Enums\EventStatus;
use App\Enums\EventTrooperStatus;
use App\Enums\TroopCorrectionStatus;
use App\Jobs\SendEventCreatedNotificationsJob;
use App\Jobs\SendTroopVerificationNotificationsJob;
use App\Messages\Events\Commands\Corrections\RequestTroopCorrection;
use App\Messages\Events\Commands\Verification\ApproveTroopCredit;
use App\Messages\Events\Commands\Verification\RejectTroopCredit;
use App\Messages\Events\Queries\Corrections\GetTroopCorrectionsForTrooper;
use App\Models\Costume;
use App\Models\Event;
use App\Models\EventShift;
use App\Models\EventType;
use App\Models\OrganizationCostume;
use App\Models\TroopCorrection;
use App\Models\TrooperCostume;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;
use TroopTracker\Plugins\OutsideTroops\Support\OutsideTroops;

class OutsideTroopsTest extends TestCase
{
    use RefreshDatabase;
    use UsesOutsideTroopsPlugin;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Queue::fake();
        $this->enableOutsideTroops();
    }

    public function test_the_request_page_points_to_the_form_when_the_troop_is_not_listed(): void
    {
        $response = $this->actingAs($this->trooper())
            ->get(route('events.troop-correction-form', ['date' => '2025-06-14', 'search' => 'Pride Parade']));

        $html = $response->viewData('page')['props']['no_match_html'];
        $this->assertStringContainsString('It was with Midwest Garrison before Mar 1, 2026', $html);
        $this->assertStringContainsString('It was with another garrison or group', $html);
        $this->assertStringContainsString(e(route('plugins.outside-troops.form', [
            'date' => '2025-06-14', 'search' => 'Pride Parade', 'ran_by' => 'garrison',
        ])), $html);
    }

    public function test_the_form_keeps_what_the_trooper_searched_for(): void
    {
        $this->actingAs($this->trooper())
            ->get(route('plugins.outside-troops.form', ['date' => '2025-06-14', 'search' => 'Pride Parade', 'ran_by' => 'garrison']))
            ->assertOk()
            ->assertSee('A Midwest Garrison troop from before Mar 1, 2026.')
            ->assertSee('value="2025-06-14"', false)
            ->assertSee('value="Pride Parade"', false)
            ->assertSee('max="2026-02-28"', false)
            ->assertDontSee('Which garrison or group ran it?');
    }

    public function test_another_garrisons_troop_becomes_a_completed_outside_troop_for_moderators(): void
    {
        $trooper = $this->trooper();

        $response = $this->actingAs($trooper)->post(route('plugins.outside-troops.request'), $this->otherGarrisonTroop());

        $correction = TroopCorrection::sole();
        $event = $correction->event;
        $response->assertRedirect(route('events.display', $event));

        $this->assertSame('Star Wars Celebration (Southern California Garrison)', $event->name);
        $this->assertSame(EventStatus::CLOSED, $event->status);
        $this->assertSame(OutsideTroops::EVENT_TYPE, EventType::find($event->event_type_id)->name);
        $this->assertSame($this->garrison->id, $event->organization_id);
        $this->assertNull($event->created_id);
        $this->assertNull($event->eventCoordinator());

        $shift = $event->event_shifts()->sole();
        $this->assertSame('2026-04-18 12:00', $shift->shift_starts_at->copy()->setTimezone(config('app.timezone'))->format('Y-m-d H:i'));
        $this->assertSame(6, (int) $shift->shift_starts_at->diffInHours($shift->shift_ends_at));

        $this->assertSame(TroopCorrectionStatus::AWAITING_MODERATOR, $correction->status);
        $this->assertSame(EventTrooperStatus::AWAITING_VERIFICATION, $correction->event_trooper->status);
        Queue::assertPushed(SendTroopVerificationNotificationsJob::class);
        Queue::assertNotPushed(SendEventCreatedNotificationsJob::class);
    }

    public function test_this_garrisons_troop_is_taken_only_from_before_the_tracker(): void
    {
        $trooper = $this->trooper();
        $troop = ['ran_by' => 'garrison', 'hosted_by' => null] + $this->otherGarrisonTroop(['name' => 'Pride Parade']);

        $this->actingAs($trooper)->post(route('plugins.outside-troops.request'), ['troop_date' => '2026-03-01'] + $troop)
            ->assertSessionHasErrors(['troop_date' => 'Troops from Mar 1, 2026 on are in the tracker already. Go back and search for it by its name.']);
        $this->assertSame(0, Event::count());

        $this->actingAs($trooper)->post(route('plugins.outside-troops.request'), ['troop_date' => '2019-06-30'] + $troop)
            ->assertSessionHasNoErrors();
        $this->assertSame('Pride Parade', TroopCorrection::sole()->event->name);
    }

    public function test_another_garrisons_troop_needs_its_name_and_a_past_date(): void
    {
        $this->actingAs($this->trooper())->post(route('plugins.outside-troops.request'), $this->otherGarrisonTroop([
            'hosted_by' => '',
            'troop_date' => now()->addDay()->format('Y-m-d'),
        ]))->assertSessionHasErrors(['hosted_by', 'troop_date']);

        $this->assertSame(0, Event::count());
    }

    public function test_the_costume_must_be_the_troopers_own(): void
    {
        $trooper = $this->trooper();
        $costume = Costume::factory()->withName('Stormtrooper')->create();
        $mine = OrganizationCostume::factory()->forOrganization($this->legion)->forCostume($costume)->create();
        TrooperCostume::factory()->forTrooper($trooper)->forOrganizationCostume($mine)->create();
        $someone_elses = Costume::factory()->withName('Boba Fett')->create();

        $this->actingAs($trooper)->post(route('plugins.outside-troops.request'), $this->otherGarrisonTroop())
            ->assertSessionHasErrors('costume_id');
        $this->actingAs($trooper)->post(route('plugins.outside-troops.request'), $this->otherGarrisonTroop(['costume_id' => $someone_elses->id]))
            ->assertSessionHasErrors('costume_id');

        $this->actingAs($trooper)->post(route('plugins.outside-troops.request'), $this->otherGarrisonTroop(['costume_id' => $costume->id]))
            ->assertSessionHasNoErrors();
        $this->assertSame($costume->id, TroopCorrection::sole()->event_trooper->costume_id);
    }

    public function test_a_later_trooper_on_the_same_troop_goes_to_moderators_too(): void
    {
        $first = $this->trooper();
        $this->actingAs($first)->post(route('plugins.outside-troops.request'), $this->otherGarrisonTroop());
        $event = TroopCorrection::sole()->event;

        $second = RequestTroopCorrection::call(trooper: $this->trooper(), event: $event, details: 'I was the Vader next to them.');

        $this->assertSame(TroopCorrectionStatus::AWAITING_MODERATOR, $second->status);
        $this->assertNull($second->coordinator_trooper_id);
    }

    public function test_a_denied_outside_troop_is_removed_but_the_request_still_names_it(): void
    {
        $trooper = $this->trooper();
        $this->actingAs($trooper)->post(route('plugins.outside-troops.request'), $this->otherGarrisonTroop());
        $correction = TroopCorrection::sole();

        RejectTroopCredit::call(event_trooper: $correction->event_trooper, organization_id: $this->garrison->id);

        $this->assertSoftDeleted($correction->event);
        $this->assertSame(TroopCorrectionStatus::DENIED, $correction->fresh()->status);
        $this->assertSame(
            'Star Wars Celebration (Southern California Garrison)',
            GetTroopCorrectionsForTrooper::call(trooper_id: $trooper->id)->sole()->event->name,
        );
    }

    public function test_a_denied_outside_troop_stays_while_someone_else_is_on_it(): void
    {
        $this->actingAs($this->trooper())->post(route('plugins.outside-troops.request'), $this->otherGarrisonTroop());
        $first = TroopCorrection::sole();
        RequestTroopCorrection::call(trooper: $this->trooper(), event: $first->event, details: 'I was the Vader next to them.');

        RejectTroopCredit::call(event_trooper: $first->event_trooper, organization_id: $this->garrison->id);

        $this->assertNotSoftDeleted($first->event);
    }

    public function test_an_approved_outside_troop_stays_and_counts(): void
    {
        $this->actingAs($this->trooper())->post(route('plugins.outside-troops.request'), $this->otherGarrisonTroop());
        $correction = TroopCorrection::sole();

        ApproveTroopCredit::call(event_trooper: $correction->event_trooper, organization_id: $this->garrison->id);

        $this->assertNotSoftDeleted($correction->event);
        $this->assertSame(TroopCorrectionStatus::APPROVED, $correction->fresh()->status);
        $this->assertSame(EventTrooperStatus::ATTENDED, $correction->event_trooper->fresh()->status);
    }

    public function test_a_denial_on_an_ordinary_event_leaves_the_event_alone(): void
    {
        $event = Event::factory()->asClosed()->create();
        EventShift::factory()->forEvent($event)->asClosed()->create();
        $correction = RequestTroopCorrection::call(trooper: $this->trooper(), event: $event, details: 'I was at the hospital visit.');

        RejectTroopCredit::call(event_trooper: $correction->event_trooper, organization_id: $event->organization_id);

        $this->assertNotSoftDeleted($event);
    }

    public function test_nothing_is_offered_until_the_organization_setting_names_one(): void
    {
        $this->app->make(PluginManager::class)->updateSettings('outside-troops', ['host_organization' => 'Nowhere Garrison']);
        $trooper = $this->trooper();

        $this->actingAs($trooper)->get(route('plugins.outside-troops.form'))->assertNotFound();
        $this->actingAs($trooper)->post(route('plugins.outside-troops.request'), $this->otherGarrisonTroop())->assertForbidden();
        $html = $this->actingAs($trooper)->get(route('events.troop-correction-form', ['search' => 'Celebration']))
            ->viewData('page')['props']['no_match_html'];
        $this->assertStringNotContainsString('another garrison', $html);
    }

    public function test_with_a_start_date_that_is_not_a_date_only_other_garrisons_troops_are_taken(): void
    {
        $this->app->make(PluginManager::class)->updateSettings('outside-troops', ['tracker_start_date' => 'March 2026']);
        $trooper = $this->trooper();

        $html = $this->actingAs($trooper)->get(route('events.troop-correction-form', ['search' => 'Pride']))
            ->viewData('page')['props']['no_match_html'];
        $this->assertStringNotContainsString('It was with Midwest Garrison', $html);
        $this->assertStringContainsString('It was with another garrison or group', $html);

        $this->actingAs($trooper)->post(route('plugins.outside-troops.request'), ['ran_by' => 'garrison'] + $this->otherGarrisonTroop())
            ->assertSessionHasErrors('ran_by');
    }
}
