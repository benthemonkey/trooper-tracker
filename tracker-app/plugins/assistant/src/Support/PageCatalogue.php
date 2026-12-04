<?php

declare(strict_types=1);

namespace TroopTracker\Plugins\Assistant\Support;

use App\Models\Trooper;
use Illuminate\Support\Facades\Route;

/**
 * The pages Ask may send a member to. Claude only ever picks a key from this list; the URL is
 * built here, for the signed-in trooper, so an answer can't link anywhere else.
 *
 * Descriptions are written for Claude (they go into its instructions), labels for members.
 */
final class PageCatalogue
{
    private const MEMBER = 'member';

    private const MODERATOR = 'moderator';

    private const EVENT_CREATOR = 'event_creator';

    private const ADMINISTRATOR = 'administrator';

    /**
     * Key => [route name, label, description, who may open it].
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
     */
    private static function entries(): array
    {
        return [
            'home' => ['home', 'Home', 'Home page: the events the member is signed up for and notices from command staff.', self::MEMBER],
            'events' => ['events.list', 'Upcoming events', 'List of upcoming events. Open an event to see its shifts and sign up, cancel or change costume.', self::MEMBER],
            'events_calendar' => ['events.calendar', 'Event calendar', 'Upcoming events on a month calendar.', self::MEMBER],
            'events_map' => ['events.map', 'Event map', 'Upcoming events on a map.', self::MEMBER],
            'events_closed' => ['events.closed', 'Past events', 'Events that have already happened (closed events).', self::MEMBER],
            'request_credit' => ['events.troop-correction-form', 'Request troop credit', 'Form to ask command staff for credit for a troop that is missing or wrong on the service record.', self::MEMBER],
            'account' => ['account.index', 'My account', 'Account page with tabs: Profile (name, email, phone, theme, language), Notifications (which emails and alerts to get), Costumes (add or remove costumes), Memberships (clubs and join requests), Credit Requests, Friends, Cadets and Delete Account. Name the tab in the answer.', self::MEMBER],
            'notices' => ['account.notices', 'Notices', 'Unread notices from command staff.', self::MEMBER],
            'push_notifications' => ['account.push-notifications', 'Phone notifications', 'Notifications sent to the mobile app.', self::MEMBER],
            'service_record' => ['service-records.trooper', 'My service record', 'The member\'s own service record: troop count, hours, charity, rank, milestones, awards, troops waiting to be confirmed and troop history.', self::MEMBER],
            'leaderboard' => ['service-records.leaderboard', 'Leaderboard', 'Troopers ranked by number of troops.', self::MEMBER],
            'achievements' => ['service-records.achievements', 'Achievements', 'The milestones and achievements troopers can earn.', self::MEMBER],
            'awards' => ['service-records.awards', 'Awards', 'Awards given out by the garrison and who has them.', self::MEMBER],
            'command_staff' => ['service-records.command-staff', 'Command staff members', 'Who is on command staff, to contact them.', self::MEMBER],
            'photo_gallery' => ['service-records.photo-gallery', 'Photo gallery', 'Photos from past troops.', self::MEMBER],
            'faq' => ['faq', 'Help (FAQ)', 'The full FAQ (Help) page.', self::MEMBER],
            'holonet' => ['plugins.holonet.index', 'HoloNet links', 'Link accounts on other garrisons\' trackers so their troops show on the service record here.', self::MEMBER],
            'admin_dashboard' => ['admin.dashboard', 'Command Staff', 'Command staff dashboard.', self::MODERATOR],
            'admin_create_event' => ['admin.events.create', 'Create an event', 'Form to create a new event.', self::EVENT_CREATOR],
            'admin_events' => ['admin.events.index', 'Manage events', 'Command staff list of events to edit, open, close or cancel.', self::MODERATOR],
            'admin_approvals' => ['admin.troopers.approvals.index', 'Trooper approvals', 'New troopers waiting for approval.', self::MODERATOR],
            'admin_costume_approvals' => ['admin.troopers.costume-approvals.index', 'Costume approvals', 'Costumes waiting for approval.', self::MODERATOR],
            'admin_troop_verifications' => ['admin.troopers.troop-verifications.index', 'Troop verifications', 'Troops and credit requests waiting for command staff to verify.', self::MODERATOR],
            'admin_reports' => ['admin.reports.index', 'Reports', 'Command staff reports.', self::MODERATOR],
            'admin_faq' => ['admin.faq.index', 'Edit the FAQ', 'Where command staff edit the FAQ.', self::ADMINISTRATOR],
            'admin_event_types' => ['admin.event-types.index', 'Event types', 'Where command staff set which event types count toward troop totals.', self::ADMINISTRATOR],
        ];
    }

    /**
     * Pages this trooper may open, keyed by page key.
     *
     * @return array<string, array{label: string, description: string, url: string}>
     */
    public static function for(Trooper $trooper): array
    {
        $pages = [];

        foreach (self::entries() as $key => [$route, $label, $description, $who])
        {
            if (!Route::has($route) || !self::allows($trooper, $who))
            {
                continue;
            }

            $pages[$key] = [
                'label' => __('assistant::pages.'.$label),
                'description' => $description,
                'url' => self::url($route, $trooper),
            ];
        }

        return $pages;
    }

    private static function allows(Trooper $trooper, string $who): bool
    {
        return match ($who)
        {
            self::MEMBER => true,
            self::MODERATOR => $trooper->is_administrator || $trooper->is_moderator,
            self::EVENT_CREATOR => $trooper->is_administrator || $trooper->is_moderator
                || $trooper->is_event_coordinator,
            self::ADMINISTRATOR => $trooper->is_administrator,
        };
    }

    private static function url(string $route, Trooper $trooper): string
    {
        return $route === 'service-records.trooper'
            ? route($route, ['trooper' => $trooper->id])
            : route($route);
    }
}
