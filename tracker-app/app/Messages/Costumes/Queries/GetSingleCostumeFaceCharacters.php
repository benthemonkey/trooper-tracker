<?php

declare(strict_types=1);

namespace App\Messages\Costumes\Queries;

use App\Models\Costume;
use Hyperdrive\Message;

/**
 * The face characters only one costume is tagged with, in alphabetical order: on the costume pages
 * these get a note that the warning still works for two people in that same costume, and that the
 * character's other versions need the same name to count. Case is ignored, as on the event page.
 *
 * @method static list<string> call()
 */
final class GetSingleCostumeFaceCharacters extends Message
{
    /**
     * @return list<string>
     */
    public function handle(): array
    {
        return Costume::query()
            ->whereNotNull(Costume::FACE_CHARACTER)
            ->pluck(Costume::FACE_CHARACTER)
            ->groupBy(fn (string $character) => mb_strtolower(trim($character)))
            ->filter(fn ($characters) => $characters->count() === 1)
            ->map(fn ($characters) => $characters->first())
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }
}
