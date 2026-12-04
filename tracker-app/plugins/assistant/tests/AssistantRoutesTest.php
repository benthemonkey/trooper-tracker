<?php

declare(strict_types=1);

namespace TroopTracker\Plugins\Assistant\Tests;

use App\Models\Trooper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;
use TroopTracker\Plugins\Assistant\Models\AssistantFeedback;
use TroopTracker\Plugins\Assistant\Models\AssistantUsage;

class AssistantRoutesTest extends TestCase
{
    use RefreshDatabase;
    use UsesAssistantPlugin;

    private Trooper $trooper;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableAssistant();
        $this->trooper = Trooper::factory()->asMember()->withVerifiedEmail()->create();
        RateLimiter::clear('assistant:minute:'.$this->trooper->id);
    }

    public function test_answers_a_question_as_json(): void
    {
        $this->claude->queue(FakeClaudeClient::answer('Open My account, Costumes tab.', ['account']));

        $this->actingAs($this->trooper)
            ->postJson(route('plugins.assistant.ask'), ['question' => 'How do I change my costume?'])
            ->assertOk()
            ->assertJson([
                'status' => 'answered',
                'answer' => 'Open My account, Costumes tab.',
                'pages' => [['key' => 'account', 'label' => 'My account', 'url' => route('account.index')]],
            ]);
    }

    public function test_says_when_ask_is_resting_for_the_month(): void
    {
        $this->enableAssistant(['monthly_cap' => 1]);
        AssistantUsage::create([
            AssistantUsage::TROOPER_ID => $this->trooper->id,
            AssistantUsage::USAGE_DATE => now()->startOfDay(),
            AssistantUsage::COST => 2.0,
        ]);

        $this->actingAs($this->trooper)
            ->postJson(route('plugins.assistant.ask'), ['question' => 'Hi?'])
            ->assertOk()
            ->assertJson(['status' => 'paused_for_month'])
            ->assertJsonPath('message', fn (string $message): bool => str_contains($message, '1st of next month'));
    }

    public function test_rejects_long_questions(): void
    {
        $this->actingAs($this->trooper)
            ->postJson(route('plugins.assistant.ask'), ['question' => str_repeat('a', 501)])
            ->assertUnprocessable();

        $this->assertSame([], $this->claude->requests);
    }

    public function test_guests_and_pending_troopers_cannot_ask(): void
    {
        $this->postJson(route('plugins.assistant.ask'), ['question' => 'Hi?'])->assertUnauthorized();

        $pending = Trooper::factory()->asPending()->withVerifiedEmail()->create();
        $response = $this->actingAs($pending)
            ->postJson(route('plugins.assistant.ask'), ['question' => 'Hi?']);

        $this->assertGreaterThanOrEqual(300, $response->status());

        $this->assertSame([], $this->claude->requests);
    }

    public function test_keeps_feedback_without_the_trooper(): void
    {
        $this->actingAs($this->trooper)
            ->postJson(route('plugins.assistant.feedback'), [
                'is_helpful' => false,
                'question' => 'How do I change my costume?',
                'answer' => 'Open My account.',
            ])
            ->assertNoContent();

        $feedback = AssistantFeedback::sole();
        $this->assertFalse($feedback->is_helpful);
        $this->assertSame('claude-sonnet-5-5', $feedback->model);
        $this->assertArrayNotHasKey('trooper_id', $feedback->getAttributes());
    }

    public function test_the_navbar_offers_ask_to_active_members(): void
    {
        $this->actingAs($this->trooper)
            ->get(route('faq'))
            ->assertOk()
            ->assertSee('data-assistant-open', false)
            ->assertSee('assistant-drawer-root', false);
    }

    public function test_the_usage_page_is_for_administrators(): void
    {
        $this->actingAs($this->trooper)->get(route('plugins.assistant.admin.index'))->assertForbidden();

        $admin = Trooper::factory()->asSystemOwner()->withVerifiedEmail()->create();
        $this->actingAs($admin)
            ->get(route('plugins.assistant.admin.index'))
            ->assertOk()
            ->assertSee('Member feedback');
    }
}
