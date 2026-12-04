<?php

declare(strict_types=1);

namespace TroopTracker\Plugins\Assistant\Support;

use Anthropic\Client;
use SensitiveParameter;
use TroopTracker\Plugins\Assistant\Contracts\ClaudeClient;

/**
 * Sends requests through the official Anthropic PHP SDK (anthropic-ai/sdk).
 *
 * Uses the beta Messages endpoint only to opt in to server-side refusal fallbacks: if the chosen
 * model declines a question for policy reasons, the API retries it on its default fallback model.
 * On models without fallbacks the request simply runs on the chosen model.
 */
final class AnthropicClaudeClient implements ClaudeClient
{
    private const FALLBACK_BETA = 'server-side-fallback-2026-07-01';

    public function __construct(
        #[SensitiveParameter]
        private readonly string $api_key,
        private readonly float $timeout,
    ) {}

    public function send(array $request): array
    {
        $client = new Client(
            apiKey: $this->api_key,
            requestOptions: ['timeout' => $this->timeout, 'maxRetries' => 1],
        );

        $message = $client->beta->messages->create(
            maxTokens: $request['max_tokens'],
            messages: $request['messages'],
            model: $request['model'],
            system: $request['system'],
            tools: $request['tools'],
            outputConfig: $request['output_config'],
            toolChoice: $request['tool_choice'] ?? null,
            cacheControl: $request['cache_control'] ?? null,
            fallbacks: 'default',
            betas: [self::FALLBACK_BETA],
        );

        return json_decode((string) json_encode($message), true, flags: JSON_THROW_ON_ERROR);
    }
}
