<?php

declare(strict_types=1);

namespace TroopTracker\Plugins\OutsideTroops\Http\Controllers;

use App\Enums\FlashType;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use TroopTracker\Plugins\OutsideTroops\Http\Requests\RequestOutsideTroopCreditRequest;
use TroopTracker\Plugins\OutsideTroops\Messages\Commands\RequestOutsideTroopCredit;
use TroopTracker\Plugins\OutsideTroops\Support\OutsideTroops;

class RequestOutsideTroopCreditController extends Controller
{
    public function __invoke(RequestOutsideTroopCreditRequest $request, OutsideTroops $outside_troops): RedirectResponse
    {
        $correction = RequestOutsideTroopCredit::call(
            trooper: $request->user(),
            host: $outside_troops->hostOrganization(),
            name: $request->validated('name'),
            troop_date: $request->validated('troop_date'),
            hours: (int) $request->validated('hours'),
            venue: $request->validated('venue'),
            details: $request->validated('details'),
            hosted_by: $request->isOtherGarrison() ? $request->validated('hosted_by') : null,
            costume_id: $request->validated('costume_id') ? (int) $request->validated('costume_id') : null,
        );

        FlashType::success(__('events.Request sent. A moderator will check it, and you will hear back.'));

        return redirect()->route('events.display', $correction->event_id);
    }
}
