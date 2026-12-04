<?php

declare(strict_types=1);

namespace TroopTracker\Plugins\Assistant\Tests;

use App\Models\Trooper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionMethod;
use Tests\TestCase;
use TroopTracker\Plugins\Assistant\Messages\Commands\AskAssistant;
use TroopTracker\Plugins\Assistant\Support\PageCatalogue;

class PageCatalogueTest extends TestCase
{
    use RefreshDatabase;
    use UsesAssistantPlugin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableAssistant();
    }

    public function test_every_page_has_notes_and_every_note_is_for_a_page(): void
    {
        $entries = (new ReflectionMethod(PageCatalogue::class, 'entries'))->invoke(null);
        $notes = (new ReflectionMethod(PageCatalogue::class, 'notes'))->invoke(null);
        unset($notes['']);

        $this->assertEqualsCanonicalizing(array_keys($entries), array_keys($notes));

        foreach ($notes as $key => $sections)
        {
            $this->assertNotEmpty($sections['member'] ?? null, "{$key} has notes for everyone");
            $this->assertEmpty(
                array_diff(array_keys($sections), ['member', 'event_creator', 'moderator', 'administrator']),
                "{$key} only has notes for known roles",
            );
        }
    }

    public function test_notes_for_staff_reach_only_staff(): void
    {
        $member = Trooper::factory()->asMember()->withVerifiedEmail()->create();
        $coordinator = Trooper::factory()->asEventCoordinator()->withVerifiedEmail()->create();

        $member_pages = PageCatalogue::for($member);
        $coordinator_pages = PageCatalogue::for($coordinator);

        $this->assertStringContainsString('Sign Up', $member_pages['events']['notes']);
        $this->assertStringNotContainsString('Broadcast an Instant Message', $member_pages['events']['notes']);
        $this->assertStringContainsString('Broadcast an Instant Message', $coordinator_pages['events']['notes']);
        $this->assertArrayNotHasKey('admin_create_event', $member_pages);
        $this->assertStringContainsString('Parse Message', $coordinator_pages['admin_create_event']['notes']);
        $this->assertArrayNotHasKey('admin_dashboard', $coordinator_pages);
    }

    public function test_the_notes_go_into_the_cached_instructions(): void
    {
        $coordinator = Trooper::factory()->asEventCoordinator()->withVerifiedEmail()->create();
        $this->claude->queue(FakeClaudeClient::answer('Paste it in.', ['admin_create_event']));

        AskAssistant::call(actor: $coordinator, question: 'How do I paste a forum event request?');

        $context = $this->claude->requests[0]['system'][1];
        $this->assertSame(['type' => 'ephemeral'], $context['cache_control']);
        $this->assertStringContainsString("## admin_create_event: Create an event\n", $context['text']);
        $this->assertStringContainsString('paste the request for appearance', $context['text']);
    }
}
