<?php

declare(strict_types=1);

namespace TroopTracker\Plugins\Assistant\Support;

use App\Models\Trooper;
use Illuminate\Support\Facades\Route;

/**
 * The pages Ask may send a member to. Claude only ever picks a key from this list; the URL is
 * built here, for the signed-in trooper, so an answer can't link anywhere else.
 *
 * Notes (guide/pages.md) are written for Claude and go into its instructions; labels are for
 * members.
 */
final class PageCatalogue
{
    private const MEMBER = 'member';

    private const MODERATOR = 'moderator';

    private const EVENT_CREATOR = 'event_creator';

    private const ADMINISTRATOR = 'administrator';

    /**
     * Key => [route name, label, who may open it]. What each page is for and how it's used is in
     * guide/pages.md, under the same key.
     *
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    private static function entries(): array
    {
        return [
            'events' => ['events.list', 'Upcoming events', self::MEMBER],
            'events_calendar' => ['events.calendar', 'Event calendar', self::MEMBER],
            'events_map' => ['events.map', 'Event map', self::MEMBER],
            'events_closed' => ['events.closed', 'Past events', self::MEMBER],
            'events_cancelled' => ['events.cancelled', 'Cancelled events', self::MEMBER],
            'request_credit' => ['events.troop-correction-form', 'Request troop credit', self::MEMBER],
            'account' => ['account.index', 'My account', self::MEMBER],
            'notices' => ['account.notices', 'Notices', self::MEMBER],
            'push_notifications' => ['account.push-notifications', 'Phone notifications', self::MEMBER],
            'service_record' => ['service-records.trooper', 'My service record', self::MEMBER],
            'leaderboard' => ['service-records.leaderboard', 'Leaderboard', self::MEMBER],
            'achievements' => ['service-records.achievements', 'Achievements', self::MEMBER],
            'awards' => ['service-records.awards', 'Awards', self::MEMBER],
            'command_staff' => ['service-records.command-staff', 'Command staff members', self::MEMBER],
            'photo_gallery' => ['service-records.photo-gallery', 'Photo gallery', self::MEMBER],
            'faq' => ['faq', 'Help (FAQ)', self::MEMBER],
            'holonet' => ['plugins.holonet.index', 'HoloNet links', self::MEMBER],
            'admin_dashboard' => ['admin.dashboard', 'Command Staff', self::MODERATOR],
            'admin_create_event' => ['admin.events.create', 'Create an event', self::EVENT_CREATOR],
            'admin_events' => ['admin.events.index', 'Manage events', self::EVENT_CREATOR],
            'admin_approvals' => ['admin.troopers.approvals.index', 'Trooper approvals', self::MODERATOR],
            'admin_costume_approvals' => ['admin.troopers.costume-approvals.index', 'Costume approvals', self::MODERATOR],
            'admin_troop_verifications' => ['admin.troopers.troop-verifications.index', 'Troop verifications', self::MODERATOR],
            'admin_troopers' => ['admin.troopers.index', 'Troopers', self::MODERATOR],
            'admin_missing_credit' => ['admin.service-records.missing-credits.index', 'Missing credit', self::MODERATOR],
            'admin_request_permissions' => ['admin.troopers.permissions.create', 'Request permissions', self::MODERATOR],
            'admin_notices' => ['admin.notices.index', 'Manage notices', self::MODERATOR],
            'admin_awards' => ['admin.awards.index', 'Manage awards', self::MODERATOR],
            'admin_reports' => ['admin.reports.index', 'Reports', self::MODERATOR],
            'admin_permission_approvals' => ['admin.troopers.permissions.approvals.index', 'Permission approvals', self::ADMINISTRATOR],
            'admin_faq' => ['admin.faq.index', 'Edit the FAQ', self::ADMINISTRATOR],
            'admin_event_types' => ['admin.event-types.index', 'Event types', self::ADMINISTRATOR],
        ];
    }

    /**
     * Pages this trooper may open, keyed by page key, with the notes on each that their access
     * lets them see.
     *
     * @return array<string, array{label: string, notes: string, url: string}>
     */
    public static function for(Trooper $trooper): array
    {
        $notes = self::notes();
        $pages = [];

        foreach (self::entries() as $key => [$route, $label, $who])
        {
            if (!Route::has($route) || !self::allows($trooper, $who))
            {
                continue;
            }

            $sections = array_filter(
                $notes[$key] ?? [],
                fn (string $role): bool => self::allows($trooper, $role),
                ARRAY_FILTER_USE_KEY,
            );

            $pages[$key] = [
                'label' => __('assistant::pages.'.$label),
                'notes' => implode("\n\n", $sections),
                'url' => self::url($route, $trooper),
            ];
        }

        return $pages;
    }

    /**
     * guide/pages.md as page key => role => text. Text before a page's first "### role" heading
     * is for everyone who can open the page.
     *
     * @return array<string, array<string, string>>
     */
    private static function notes(): array
    {
        $markdown = (string) file_get_contents(dirname(__DIR__, 2).'/guide/pages.md');
        $markdown = (string) preg_replace('/<!--.*?-->/s', '', $markdown);
        $pages = [];

        foreach (preg_split('/^## /m', $markdown) ?: [] as $page)
        {
            $parts = preg_split('/^### (\w+)\s*$/m', $page, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
            [$key, $text] = array_pad(explode("\n", array_shift($parts) ?? '', 2), 2, '');
            $sections = [self::MEMBER => trim($text)];

            foreach (array_chunk($parts, 2) as [$role, $role_text])
            {
                $sections[$role] = trim($role_text);
            }

            $pages[trim($key)] = array_filter($sections);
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
