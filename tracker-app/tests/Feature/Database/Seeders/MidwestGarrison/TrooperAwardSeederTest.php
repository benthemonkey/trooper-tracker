<?php

declare(strict_types=1);

namespace Tests\Feature\Database\Seeders\MidwestGarrison;

use App\Models\Award;
use App\Models\AwardTrooper;
use App\Models\Organization;
use App\Models\Trooper;
use Database\Seeders\MidwestGarrison\TrooperAwardSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class TrooperAwardSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_known_winners_get_their_awards_once_and_nobody_is_notified(): void
    {
        Notification::fake();

        $garrison = Organization::factory()->create([Organization::NAME => 'Midwest Garrison']);
        $trooper_id = TrooperAwardSeeder::ANNUAL[2025][0];
        Trooper::factory()->create([Trooper::ID => $trooper_id]);

        //  every other winner is missing here, and is skipped rather than stopping the import
        $this->seed(TrooperAwardSeeder::class);
        $this->seed(TrooperAwardSeeder::class);

        $given = AwardTrooper::with('award')->orderBy(AwardTrooper::AWARD_DATE)->get();

        $this->assertSame(
            [
                ['Trooper of the Month', '2024-07-01', $trooper_id],
                ['Trooper of the Year', '2025-01-01', $trooper_id],
            ],
            $given->map(fn (AwardTrooper $row) => [
                $row->award->name,
                $row->award_date->toDateString(),
                $row->trooper_id,
            ])->all(),
        );
        $this->assertSame(2, Award::where(Award::ORGANIZATION_ID, $garrison->id)->count());
        Notification::assertNothingSent();
    }
}
