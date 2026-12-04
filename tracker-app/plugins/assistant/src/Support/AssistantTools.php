<?php

declare(strict_types=1);

namespace TroopTracker\Plugins\Assistant\Support;

use Throwable;
use TroopTracker\Plugins\Assistant\Messages\Queries\GetTrackerRules;
use TroopTracker\Plugins\Assistant\Messages\Queries\SearchFaqs;

/**
 * The read-only tools Claude may call, and running them. Neither reads anything about the
 * member: the FAQ and the tracker's settings are the same for everyone.
 */
final class AssistantTools
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function definitions(): array
    {
        return [
            [
                'name' => 'search_faq',
                'description' => 'Search this garrison\'s FAQ (the Help page). Use it for any how-to, '
                    .'where-is or policy question before answering. Returns up to 5 entries, best first. '
                    .'Search with a few plain keywords, for example "change costume".',
                'strict' => true,
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'query' => ['type' => 'string', 'description' => 'A few keywords.'],
                    ],
                    'required' => ['query'],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'get_tracker_rules',
                'description' => 'How this tracker is set up, from its live settings: how troops are '
                    .'counted and credited to clubs (troop_counting), which event types exist and '
                    .'which count (event_types), milestones and rank (milestones_and_rank), volunteer '
                    .'hours and charity (hours_and_charity), and sign-up statuses and limits '
                    .'(sign_ups). Use it for any question about how the tracker counts or decides '
                    .'something; the FAQ may not cover it, and these rules win over the FAQ.',
                'strict' => true,
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'topic' => ['type' => 'string', 'enum' => GetTrackerRules::TOPICS],
                    ],
                    'required' => ['topic'],
                    'additionalProperties' => false,
                ],
            ],
        ];
    }

    /**
     * Runs every tool call in one response; all results go back in a single user turn.
     *
     * @param  array<int, array<string, mixed>>  $content  The assistant response's content blocks.
     * @return list<array<string, mixed>>
     */
    public static function run(array $content): array
    {
        $results = [];

        foreach ($content as $block)
        {
            if (($block['type'] ?? null) !== 'tool_use')
            {
                continue;
            }

            $results[] = self::result($block);
        }

        return $results;
    }

    /**
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>
     */
    private static function result(array $block): array
    {
        $input = is_array($block['input'] ?? null) ? $block['input'] : [];

        try
        {
            $text = match ($block['name'] ?? null)
            {
                'search_faq' => self::faq((string) ($input['query'] ?? '')),
                'get_tracker_rules' => GetTrackerRules::call(topic: (string) ($input['topic'] ?? '')),
                default => null,
            };
        }
        catch (Throwable $e)
        {
            report($e);
            $text = null;
        }

        return [
            'type' => 'tool_result',
            'tool_use_id' => $block['id'],
            'content' => $text ?? 'This tool is not available.',
            'is_error' => $text === null,
        ];
    }

    private static function faq(string $query): string
    {
        $hits = SearchFaqs::call(query: $query);

        if ($hits === [])
        {
            return 'No FAQ entry matches. Try other keywords, or say the FAQ does not cover it.';
        }

        return implode("\n\n", array_map(
            fn (array $hit): string => "## {$hit['title']} ({$hit['section']})\n{$hit['answer']}",
            $hits,
        ));
    }
}
