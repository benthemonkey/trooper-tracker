<?php

declare(strict_types=1);

namespace Database\Seeders\MidwestGarrison;

use App\Plugins\PluginManager;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * STAGING ONLY (mwg/staging; never upstream). Settings for the Wrapped plugin on the test site,
 * which the weekly refresh turns on: no "your Wrapped is ready" notices (the test site's
 * scheduler would send one to every member with troops), and the music from WRAPPED_MUSIC_URL
 * in .env when it is set, since the refresh rebuilds the settings every week.
 */
class StagingWrappedSeeder extends Seeder
{
    public function run(PluginManager $plugins): void
    {
        if (config('app.env') !== 'staging' || config('mail.default') !== 'log')
        {
            throw new RuntimeException('Wrapped test-site settings are for the test site only (APP_ENV=staging, MAIL_MAILER=log).');
        }

        $settings = $plugins->settings('wrapped');
        $settings['notify'] = false;

        //  config isn't cached on staging, so .env is read directly
        $music_url = trim((string) env('WRAPPED_MUSIC_URL', ''));

        if ($music_url !== '')
        {
            $settings['music_url'] = $music_url;
        }

        $plugins->updateSettings('wrapped', $settings);

        $this->command?->info('Wrapped: notices off, music '.($music_url !== '' ? $music_url : 'none').'.');
    }
}
