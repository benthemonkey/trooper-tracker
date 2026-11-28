<?php

declare(strict_types=1);

namespace TroopTracker\Plugins\OutsideTroops;

use App\Messages\Events\Commands\Corrections\SettleTroopCorrection;
use App\Messages\Events\PageData\Corrections\TroopCorrectionFormPageData;
use App\Models\TroopCorrection;
use App\Plugins\PluginServiceProvider;
use TroopTracker\Plugins\OutsideTroops\Http\Requests\RequestOutsideTroopCreditRequest;
use TroopTracker\Plugins\OutsideTroops\Messages\Commands\RemoveDeniedOutsideTroop;
use TroopTracker\Plugins\OutsideTroops\Support\OutsideTroops;

class OutsideTroopsServiceProvider extends PluginServiceProvider
{
    protected function registerPlugin(): void
    {
        $this->app->singleton(OutsideTroops::class);
    }

    public function bootPlugin(): void
    {
        $outside_troops = fn (): OutsideTroops => $this->app->make(OutsideTroops::class);

        $this->addToSlot(
            TroopCorrectionFormPageData::NO_MATCH_SLOT,
            'outside-troops::no-match',
            fn (array $context): array => $this->noMatchLinks($outside_troops(), $context),
            when: fn (): bool => $outside_troops()->hostOrganization() !== null,
        );

        $this->afterMessage(SettleTroopCorrection::class, function (mixed $message, mixed $correction): void
        {
            if ($correction instanceof TroopCorrection)
            {
                RemoveDeniedOutsideTroop::call(troop_correction: $correction);
            }
        });

        $this->addSystemCheck(
            'outside-troops::plugin.Outside troops: the organization setting names an organization',
            fn (): bool => $outside_troops()->hostOrganization() !== null,
        );
    }

    public function pluginEnabled(): void
    {
        $this->app->make(OutsideTroops::class)->eventType();
    }

    /**
     * Where the "not listed" links go, keeping what the trooper searched for.
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function noMatchLinks(OutsideTroops $outside_troops, array $context): array
    {
        $search = array_filter([
            'date' => $context['date'] ?? null,
            'search' => $context['search'] ?? null,
        ]);
        $start = $outside_troops->trackerStartDate();

        return [
            'garrison' => $outside_troops->hostOrganization()?->name,
            'start_date' => $start,
            'garrison_url' => $start === null
                ? null
                : route('plugins.outside-troops.form', [...$search, 'ran_by' => RequestOutsideTroopCreditRequest::RAN_BY_GARRISON]),
            'other_url' => route('plugins.outside-troops.form', [...$search, 'ran_by' => RequestOutsideTroopCreditRequest::RAN_BY_OTHER]),
        ];
    }
}
