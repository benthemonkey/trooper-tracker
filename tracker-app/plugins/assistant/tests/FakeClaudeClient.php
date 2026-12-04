<?php

declare(strict_types=1);

namespace TroopTracker\Plugins\Assistant\Tests;

use RuntimeException;
use TroopTracker\Plugins\Assistant\Contracts\ClaudeClient;

/**
 * Plays back queued Messages API responses and keeps every request it was sent.
 */
final class FakeClaudeClient implements ClaudeClient
{
    /** @var list<array<string, mixed>> */
    public array $requests = [];

    /** @var list<array<string, mixed>|RuntimeException> */
    private array $responses = [];

    public function queue(array|RuntimeException ...$responses): self
    {
        array_push($this->responses, ...$responses);

        return $this;
    }

    public function send(array $request): array
    {
        $this->requests[] = $request;
        $response = array_shift($this->responses) ?? throw new RuntimeException('No response queued');

        if ($response instanceof RuntimeException)
        {
            throw $response;
        }

        return $response;
    }

    /**
     * @param  list<string>  $pages
     * @return array<string, mixed>
     */
    public static function answer(string $answer, array $pages = [], int $input = 1000, int $output = 100): array
    {
        return [
            'model' => 'claude-sonnet-5-5',
            'stop_reason' => 'end_turn',
            'content' => [['type' => 'text', 'text' => json_encode(['answer' => $answer, 'pages' => $pages])]],
            'usage' => ['input_tokens' => $input, 'output_tokens' => $output],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function toolCall(string $name, array $input, string $id = 'toolu_1'): array
    {
        return [
            'model' => 'claude-sonnet-5-5',
            'stop_reason' => 'tool_use',
            'content' => [['type' => 'tool_use', 'id' => $id, 'name' => $name, 'input' => $input]],
            'usage' => ['input_tokens' => 800, 'output_tokens' => 40],
        ];
    }
}
