<?php

declare(strict_types=1);

namespace Tests\Unit\Messages\Costumes\Queries;

use App\Messages\Costumes\Queries\GetSingleCostumeFaceCharacters;
use App\Models\Costume;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GetSingleCostumeFaceCharactersTest extends TestCase
{
    use RefreshDatabase;

    public function test_handle_lists_the_characters_only_one_costume_has_in_alphabetical_order(): void
    {
        Costume::factory()->withFaceCharacter('Darth Vader')->create();
        Costume::factory()->withFaceCharacter('Darth Vader')->create();
        Costume::factory()->withFaceCharacter('Bossk')->create();
        Costume::factory()->withFaceCharacter('Boba Fett')->create();
        Costume::factory()->create();

        $subject = new GetSingleCostumeFaceCharacters;

        $this->assertSame(['Boba Fett', 'Bossk'], $subject->handle());
    }

    public function test_handle_ignores_case_as_the_event_page_does(): void
    {
        Costume::factory()->withFaceCharacter('Boba Fett')->create();
        Costume::factory()->withFaceCharacter('boba fett')->create();

        $subject = new GetSingleCostumeFaceCharacters;

        $this->assertSame([], $subject->handle());
    }
}
