<?php

declare(strict_types=1);

namespace TroopTracker\Plugins\OutsideTroops\Tests;

use App\Models\Organization;
use App\Models\Trooper;
use App\Plugins\PluginManager;
use Illuminate\Support\Facades\Route;

trait UsesOutsideTroopsPlugin
{
    protected Organization $legion;

    protected Organization $garrison;

    /**
     * Turns the plugin on with its default settings: Midwest Garrison, on the tracker
     * since 2026-03-01.
     */
    protected function enableOutsideTroops(): PluginManager
    {
        $this->legion = Organization::factory()->asOrganization()->withName('501st Legion')->create();
        $this->garrison = Organization::factory()->asRegion()->withParent($this->legion)
            ->withName('Midwest Garrison')->create();

        $plugins = $this->app->make(PluginManager::class);
        $plugins->enable('outside-troops');
        $plugins->load($plugins->findOrFail('outside-troops'));
        Route::getRoutes()->refreshNameLookups();

        return $plugins;
    }

    protected function trooper(): Trooper
    {
        return Trooper::factory()->asMember()->withVerifiedEmail()->create();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function otherGarrisonTroop(array $overrides = []): array
    {
        return $overrides + [
            'ran_by' => 'other',
            'hosted_by' => 'Southern California Garrison',
            'name' => 'Star Wars Celebration',
            'troop_date' => '2026-04-18',
            'hours' => 6,
            'venue' => 'Anaheim Convention Center, Anaheim, CA',
            'details' => 'Trooped the 501st booth with the SoCal TKs. Photos: https://example.com/celebration',
        ];
    }
}
