<?php

declare(strict_types=1);

namespace TroopTracker\Plugins\OutsideTroops\Tests;

use Anthropic\Client;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;
use TroopTracker\Plugins\Assistant\Support\PageCatalogue;

/**
 * guide/assistant.md: what the Ask plugin tells members about outside troops.
 */
class AssistantNotesTest extends TestCase
{
    use RefreshDatabase;
    use UsesOutsideTroopsPlugin;

    public function test_ask_offers_both_outside_troop_forms_with_this_garrisons_settings(): void
    {
        if (!class_exists(Client::class))
        {
            $this->markTestSkipped('The Ask plugin needs anthropic-ai/sdk.');
        }

        $plugins = $this->enableOutsideTroops();
        $plugins->enable('assistant');
        $plugins->load($plugins->findOrFail('assistant'));
        Route::getRoutes()->refreshNameLookups();

        $pages = PageCatalogue::for($this->trooper());

        $this->assertSame(
            route('plugins.outside-troops.form', ['ran_by' => 'garrison']),
            $pages['outside_troop_before']['url'],
        );
        $this->assertSame(route('plugins.outside-troops.form'), $pages['outside_troop_other']['url']);
        $this->assertSame('Request credit for an old troop', $pages['outside_troop_before']['label']);
        $this->assertStringContainsString('This garrison (Midwest Garrison)', $pages['outside_troop_before']['notes']);
        $this->assertStringContainsString('on 2026-03-01', $pages['outside_troop_before']['notes']);
        $this->assertStringNotContainsString('Troop Verifications', $pages['outside_troop_other']['notes']);
    }
}
