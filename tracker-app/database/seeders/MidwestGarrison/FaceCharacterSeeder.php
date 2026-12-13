<?php

declare(strict_types=1);

namespace Database\Seeders\MidwestGarrison;

use App\Models\Costume;
use Illuminate\Database\Seeder;

/**
 * Midwest's face characters: which costumes portray one named character, so the event page can
 * warn when someone else is already that character on a shift. Each character lists its costumes
 * by their exact name. The list is a draft for command staff to correct; after the move,
 * admins keep it on the costume pages. A name that matches no costume is reported, so a renamed
 * costume shows up.
 */
class FaceCharacterSeeder extends Seeder
{
    /** @var array<string, list<string>> character => costume names */
    public const CHARACTERS = [
        'Ahsoka Tano' => ['Mortis Ahsoka'],
        'Anakin Skywalker' => ['Anakin Skywalker (Episode III)'],
        'Arihnda Pryce' => ['Officer: Governor Arihnda Pryce'],
        'Axe Woves' => ['Axe Woves - The Mandalorian (Season 2)'],
        'Baron Fel' => ['TIE Pilot: Baron Fel'],
        'Black Krrsantan' => ['Black Krrsantan'],
        'Bo-Katan Kryze' => [
            "Bo Katan: Mand'alore",
            'Bo-Katan: The Madalorian (Season 2)',
            'Bo-Katan: The Mandalorian (Season 2)',
        ],
        'Boba Fett' => [
            'Boba Fett: ROTJ Hero',
            'Boba Fett: ROTJ Special Edition',
            'Boba Fett: The Empire Strikes Back',
        ],
        'Boushh' => ['Boushh'],
        'Captain Rex' => [
            'Captain Rex (realistic)',
            'Clone Captain (TCW) (Phase 2): Rex',
            'Clone Commander (EU) (Phase 2): Rex',
        ],
        'Chewbacca' => ['Chewbacca (Classic Trilogy)'],
        'Commander Cody' => ['Clone Commander (TCW) (Phase 1): Cody'],
        'Corran Horn' => ['Corran Horn, Jedi Knight'],
        'Count Dooku' => ['Darth Tyranus: AOTC'],
        'Dark Rey' => ['Dark Rey'],
        'Darth Maul' => ['Darth Maul', 'Darth Maul: Black Sun'],
        'Darth Nihilus' => ['Darth Nihilus: COTF'],
        'Darth Revan' => ['Darth Revan'],
        'Darth Traya' => ['Darth Traya'],
        'Darth Vader' => [
            'Darth Vader: ANH',
            'Darth Vader: ESB',
            'Darth Vader: Pre-Armor',
            'Darth Vader: Rogue One',
            'Darth Vader: ROTJ',
            'Darth Vader: ROTS',
        ],
        'Dedra Meero' => ['Dedra Meero'],
        'Dengar' => ['Dengar'],
        'Din Djarin' => ['Din Djarin (BOBF)', 'Din Djarin: Beskar (Season 1)', 'Din Djarin: Pre-Beskar'],
        'Director Krennic' => ['Officer: Director Krennic'],
        'Emperor Palpatine' => ['Emperor Palpatine: ROTS/ESB/ROTJ (Black Sith Robe)'],
        'Ezra Bridger' => ['Ezra Bridger (Season 3)'],
        'Grand Admiral Thrawn' => ['Officer: Grand Admiral Thrawn - Rebels'],
        'Grand Inquisitor' => ['Grand Inquisitor'],
        'Greedo' => ['Greedo'],
        'Iden Versio' => ['Iden Versio', 'Inferno Squad-Commander Iden Versio'],
        'Juno Eclipse' => ['Juno Eclipse (Rebel Supporter)', 'Officer: Juno Eclipse - Rogue Shadow'],
        'Kit Fisto' => ['Kit Fisto (Episode II/III)'],
        'Kylo Ren' => [
            'Kylo Ren TFA',
            'Kylo Ren: Starkiller Base',
            'Kylo Ren: The Force Awakens',
            'Kylo Ren: The Rise of Skywalker',
        ],
        'Leia Organa' => [
            'Leia Organa (Cloud City)',
            'Leia Organa (Senatorial gown)',
            'Princess Leia (Jedi Leia, comic #12)',
        ],
        'Lobot' => ['Lobot'],
        'Luke Skywalker' => ['Luke Skywalker (Bespin Fatigues)', 'Luke Skywalker (TFA)'],
        'Mara Jade' => [
            'Mara Jade (Black Bodysuit)',
            'Mara Jade (Black Jumpsuit)',
            'Mara Jade: Black Bodysuit',
            'Mara Jade: Nezmi Base',
        ],
        'Padmé Amidala' => ['Padme Amidala (Picnic Gown)', 'Padme Amidala (Refugee Gown)'],
        'Paz Vizsla' => ['Paz Vizsla'],
        'Rey' => ['Rey (Resistance Outfit)', 'Rey (Training Outfit)', 'Rey (TROS)', 'Rey-Jakku-scavenger'],
        'Sabine Wren' => ['Sabine Wren'],
        'Second Sister' => ['Second Sister'],
        'Tech' => ['Tech (Season 1)'],
        'Visas Marr' => ['Visas Marr: KOTOR II'],
    ];

    public function run(): void
    {
        $missing = [];

        foreach (self::CHARACTERS as $character => $costume_names)
        {
            $found = Costume::query()->whereIn(Costume::NAME, $costume_names)->pluck(Costume::NAME)->all();

            Costume::query()->whereIn(Costume::NAME, $found)->update([Costume::FACE_CHARACTER => $character]);

            array_push($missing, ...array_diff($costume_names, $found));
        }

        if ($missing !== [])
        {
            $this->command?->warn('Face characters: no costume named '.implode('; ', $missing));
        }
    }
}
