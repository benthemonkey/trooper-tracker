<?php

declare(strict_types=1);

namespace TroopTracker\Plugins\OutsideTroops\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use TroopTracker\Plugins\OutsideTroops\Http\Requests\RequestOutsideTroopCreditRequest;
use TroopTracker\Plugins\OutsideTroops\Support\OutsideTroops;

/**
 * The Outside Troop form, reached from the Request Troop Credit page when the troop isn't
 * listed. It keeps the date and name the trooper searched for.
 */
class ShowOutsideTroopFormController extends Controller
{
    public function __invoke(Request $request, OutsideTroops $outside_troops): View
    {
        $host = $outside_troops->hostOrganization();
        abort_if($host === null, 404);

        $start = $outside_troops->trackerStartDate();
        $ran_by = $request->query('ran_by') === RequestOutsideTroopCreditRequest::RAN_BY_GARRISON && $start !== null
            ? RequestOutsideTroopCreditRequest::RAN_BY_GARRISON
            : RequestOutsideTroopCreditRequest::RAN_BY_OTHER;
        $latest = $ran_by === RequestOutsideTroopCreditRequest::RAN_BY_GARRISON
            ? $start->subDay()
            : now()->toImmutable();
        $costumes = RequestOutsideTroopCreditRequest::costumeOptionsFor((int) $request->user()->id);

        return view('outside-troops::form', [
            'garrison' => $host->name,
            'ran_by' => $ran_by,
            'start_date' => $start,
            'earliest' => OutsideTroops::EARLIEST_DATE,
            'latest' => $latest->format('Y-m-d'),
            'troop_date' => $this->dateFrom($request->query('date')),
            'name' => is_string($request->query('search')) ? mb_substr($request->query('search'), 0, 120) : '',
            'costumes' => $costumes,
            'costume_id' => count($costumes) === 1 ? array_key_first($costumes) : null,
            'max_hours' => RequestOutsideTroopCreditRequest::MAX_HOURS,
        ]);
    }

    private function dateFrom(mixed $value): string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : '';
    }
}
