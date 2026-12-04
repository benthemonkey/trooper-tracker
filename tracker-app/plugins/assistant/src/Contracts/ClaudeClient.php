<?php

declare(strict_types=1);

namespace TroopTracker\Plugins\Assistant\Contracts;

/**
 * One request to the Claude Messages API. Requests and responses are the API's own JSON shapes
 * (snake_case arrays), so the tool loop can be tested without the SDK installed.
 */
interface ClaudeClient
{
    /**
     * @param  array{model: string, max_tokens: int, system: array, messages: array,
     *     tools: array, output_config: array, tool_choice?: array, cache_control?: array}  $request
     * @return array{content: array<int, array<string, mixed>>, stop_reason: ?string,
     *     model: string, usage: array<string, mixed>}
     */
    public function send(array $request): array;
}
