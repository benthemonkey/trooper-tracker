<?php

declare(strict_types=1);

namespace Database\Seeders\MidwestGarrison;

use App\Enums\AwardFrequency;
use App\Models\Award;
use App\Models\AwardTrooper;
use App\Models\Organization;
use App\Models\Trooper;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * The garrison's past Trooper of the Month and Trooper of the Year winners. TT1.0 never held
 * them, so they come from the garrison's own list, by trooper id. Winners without a tracker
 * account are left out, as an award has to belong to a trooper. Writes the rows directly rather
 * than through GrantTrooperAward, so nobody is notified about an old award.
 */
class TrooperAwardSeeder extends Seeder
{
    /** @var array<string, list<int>> month => trooper ids */
    public const MONTHLY = [
        '2005-04' => [226],
        '2005-06' => [34],
        '2005-08' => [193],
        '2005-12' => [104],

        '2006-03' => [246],
        '2006-06' => [34],
        '2006-07' => [233],

        '2007-02' => [233],
        '2007-03' => [193],
        '2007-06' => [246],
        '2007-09' => [233],
        '2007-10' => [246],

        '2008-01' => [54],
        '2008-08' => [246],

        '2009-02' => [26],
        '2009-03' => [54],
        '2009-06' => [114],
        '2009-10' => [104],
        '2009-11' => [246],

        '2010-01' => [54],
        '2010-03' => [118],
        '2010-05' => [54],
        '2010-07' => [233],
        '2010-10' => [246],
        '2010-12' => [103],

        '2011-01' => [176],
        '2011-02' => [233],
        '2011-05' => [225],
        '2011-08' => [155],
        '2011-10' => [155],
        '2011-11' => [7],
        '2011-12' => [54],

        '2012-02' => [176],
        '2012-05' => [19],
        '2012-07' => [123],
        '2012-11' => [49],
        '2012-12' => [200],

        '2013-02' => [209],
        '2013-03' => [140],
        '2013-05' => [52],
        '2013-07' => [223],
        '2013-09' => [155],
        '2013-10' => [142, 215],
        '2013-12' => [194],

        '2014-02' => [74],
        '2014-03' => [176],
        '2014-04' => [33],
        '2014-05' => [198],
        '2014-06' => [34],
        '2014-07' => [95],
        '2014-09' => [15],
        '2014-10' => [223],
        '2014-11' => [86],
        '2014-12' => [86],

        '2015-01' => [30],
        '2015-02' => [223],
        '2015-04' => [86],
        '2015-06' => [133],
        '2015-07' => [190],
        '2015-09' => [163],
        '2015-10' => [223],
        '2015-12' => [194],

        '2016-01' => [176],
        '2016-02' => [223],
        '2016-03' => [86],
        '2016-04' => [63],
        '2016-05' => [87],
        '2016-06' => [114],
        '2016-07' => [191],
        '2016-08' => [59],
        '2016-09' => [86],
        '2016-10' => [190],
        '2016-11' => [223],
        '2016-12' => [186],

        '2017-01' => [86],
        '2017-04' => [53],
        '2017-05' => [198],
        '2017-06' => [230],
        '2017-08' => [163],
        '2017-09' => [190],
        '2017-11' => [117],
        '2017-12' => [200],

        '2018-01' => [46],
        '2018-02' => [227],
        '2018-03' => [53],
        '2018-04' => [215],
        '2018-05' => [223],
        '2018-06' => [230],
        '2018-07' => [223],
        '2018-11' => [13],
        '2018-12' => [213],

        '2019-04' => [190],
        '2019-06' => [125],
        '2019-07' => [206],
        '2019-08' => [230],
        '2019-09' => [118],

        '2020-01' => [87],
        '2020-03' => [38],
        '2020-05' => [180, 113],
        '2020-06' => [149],
        '2020-08' => [118],
        '2020-10' => [108, 74],
        '2020-11' => [118],

        '2021-01' => [59],
        '2021-02' => [125],
        '2021-03' => [170],
        '2021-04' => [46],
        '2021-07' => [34],
        '2021-08' => [71, 213],
        '2021-09' => [90],
        '2021-10' => [63],
        '2021-11' => [117],
        '2021-12' => [13],

        '2023-01' => [11],
        '2023-02' => [163],
        '2023-03' => [238],
        '2023-04' => [86],
        '2023-05' => [85],
        '2023-06' => [10],
        '2023-07' => [198],
        '2023-08' => [155],
        '2023-09' => [9],
        '2023-10' => [160],
        '2023-11' => [3],
        '2023-12' => [2],

        '2024-01' => [191],
        '2024-02' => [220],
        '2024-03' => [87],
        '2024-04' => [34],
        '2024-05' => [8, 3],
        '2024-06' => [85],
        '2024-07' => [6],
        '2024-08' => [9],
        '2024-09' => [7],
        '2024-10' => [202],
        '2024-11' => [68],
        '2024-12' => [234],

        '2025-01' => [238],
        '2025-02' => [124],
        '2025-03' => [237],
        '2025-04' => [173],
        '2025-05' => [236],
        '2025-06' => [184],
        '2025-07' => [10],
        '2025-08' => [131],
        '2025-09' => [4],
        '2025-10' => [40],
        '2025-11' => [9],
        '2025-12' => [87],

        '2026-01' => [10],
        '2026-02' => [1],
        '2026-03' => [13],
        '2026-04' => [9],
        '2026-05' => [178, 7],
        '2026-06' => [10, 88],
        '2026-07' => [146, 198],
        '2026-08' => [252],
        '2026-09' => [190],
        '2026-10' => [295],
        '2026-11' => [90],
    ];

    /** @var array<int, list<int>> year => trooper ids */
    public const ANNUAL = [
        2011 => [7],
        2012 => [54],
        2014 => [223],
        2015 => [86],
        2016 => [190],
        2017 => [223],
        2018 => [227],
        2020 => [230],
        2021 => [13],
        2022 => [92],
        2023 => [117],
        2024 => [9],
        2025 => [6],
    ];

    public function run(): void
    {
        $organization_id = Organization::where(Organization::NAME, 'Midwest Garrison')
            ->firstOrFail()
            ->id;

        $this->seedAward($organization_id, 'Trooper of the Month', AwardFrequency::MONTHLY, self::MONTHLY);
        $this->seedAward($organization_id, 'Trooper of the Year', AwardFrequency::ANNUALLY, self::ANNUAL);
    }

    /**
     * @param  array<int|string, list<int>>  $winners  month (2026-01) or year (2026) => trooper ids
     */
    private function seedAward(int $organization_id, string $name, AwardFrequency $frequency, array $winners): void
    {
        $award = Award::firstOrNew([Award::NAME => $name]);

        if (!$award->exists)
        {
            $award->organization_id = $organization_id;
            $award->frequency = $frequency;
            $award->has_multiple_recipients = true;
            $award->save();
        }

        $known_ids = Trooper::whereIn(Trooper::ID, array_merge(...array_values($winners)))
            ->pluck(Trooper::ID)
            ->all();

        foreach ($winners as $period => $trooper_ids)
        {
            $award_date = Carbon::createFromFormat('!Y-m', strlen((string) $period) === 4 ? "{$period}-01" : $period);

            foreach ($trooper_ids as $trooper_id)
            {
                if (!in_array($trooper_id, $known_ids, true))
                {
                    $this->command?->warn("{$name} {$period}: no trooper {$trooper_id}");

                    continue;
                }

                $already_given = AwardTrooper::where(AwardTrooper::AWARD_ID, $award->id)
                    ->where(AwardTrooper::TROOPER_ID, $trooper_id)
                    ->whereDate(AwardTrooper::AWARD_DATE, $award_date)
                    ->exists();

                if ($already_given)
                {
                    continue;
                }

                $award_trooper = new AwardTrooper();

                $award_trooper->award_id = $award->id;
                $award_trooper->trooper_id = $trooper_id;
                $award_trooper->award_date = $award_date;
                $award_trooper->created_at = $award_date;
                $award_trooper->updated_at = $award_date;

                $award_trooper->save();
            }
        }
    }
}
