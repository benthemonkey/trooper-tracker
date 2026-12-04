<?php

declare(strict_types=1);

namespace TroopTracker\Plugins\Assistant\Http\Controllers\Commands;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use TroopTracker\Plugins\Assistant\Enums\AskOutcome;
use TroopTracker\Plugins\Assistant\Http\Requests\AskAssistantRequest;
use TroopTracker\Plugins\Assistant\Messages\Commands\AskAssistant;

/**
 * Answers one question from the Ask drawer, as JSON.
 */
class AskAssistantController extends Controller
{
    public function __invoke(AskAssistantRequest $request): JsonResponse
    {
        $reply = AskAssistant::call(
            actor: $request->user(),
            question: trim($request->validated('question')),
            history: $request->history(),
        );

        if ($reply->outcome === AskOutcome::ANSWERED)
        {
            return response()->json([
                'status' => $reply->outcome->value,
                'answer' => $reply->answer,
                'pages' => $reply->pages,
            ]);
        }

        return response()->json([
            'status' => $reply->outcome->value,
            'message' => $this->message($reply->outcome),
        ], $reply->outcome === AskOutcome::FAILED ? 502 : 200);
    }

    private function message(AskOutcome $outcome): string
    {
        return match ($outcome)
        {
            AskOutcome::TURNED_OFF => __('assistant::assistant.Ask is turned off right now. The Help page has answers to common questions.'),
            AskOutcome::PAUSED_FOR_MONTH => __('assistant::assistant.Ask is resting until the 1st of next month. The Help page has answers to common questions.'),
            AskOutcome::TOO_MANY_PER_MINUTE => __('assistant::assistant.That was a lot of questions at once. Wait a minute, then ask again.'),
            AskOutcome::TOO_MANY_TODAY => __('assistant::assistant.You have asked as many questions as Ask answers in a day. Try again tomorrow, or look on the Help page.'),
            AskOutcome::DECLINED => __('assistant::assistant.Sorry, Ask can\'t help with that. Try asking about the tracker in a different way.'),
            default => __('assistant::assistant.Ask couldn\'t answer just now. Please try again in a moment.'),
        };
    }
}
