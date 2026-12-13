<?php

declare(strict_types=1);

namespace Tests\Feature\Database\Seeders\MidwestGarrison;

use App\Models\Costume;
use Database\Seeders\MidwestGarrison\FaceCharacterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FaceCharacterSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_tags_each_listed_costume_with_its_character(): void
    {
        $anh = Costume::factory()->withName('Darth Vader: ANH')->create();
        $esb = Costume::factory()->withName('Darth Vader: ESB')->create();
        $droid = Costume::factory()->withName("Vader's Protocol Droid")->create();

        $this->seed(FaceCharacterSeeder::class);

        $this->assertSame('Darth Vader', $anh->fresh()->face_character);
        $this->assertSame('Darth Vader', $esb->fresh()->face_character);
        $this->assertNull($droid->fresh()->face_character);
    }

    public function test_lists_each_costume_under_one_character_only(): void
    {
        $names = collect(FaceCharacterSeeder::CHARACTERS)->flatten();

        $this->assertSame($names->count(), $names->unique()->count());
    }
}
