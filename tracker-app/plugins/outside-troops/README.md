# Outside Troops

Midwest Garrison's plugin for troops the tracker doesn't have. It builds on core's troop credit requests (Service Records → Request Troop Credit), which only cover events already in the tracker.

When a trooper's search on that page finds nothing, the plugin's links under the results offer two cases:

- **This garrison's troop from before the tracker:** dated before the *Tracker start date* setting. Later troops are refused, because those are in the tracker already.
- **A troop with another garrison or group:** any past date. The trooper names who ran it, and the event is named "Event (Who ran it)".

The form asks for the event name, date, about how many hours, where it was, the costume, and the details that prove they were there. On submit:

1. A completed (`CLOSED`) event of the type **Outside Troop** is created through `CreateEvent`, filed under the *Organization* setting, with one shift starting at noon. Being completed from the start, it posts no forum thread, Discord message or notifications. Any club can attach to it.
2. Its creator is cleared, so it has no event coordinator. Core's `RequestTroopCorrection` then sends this request, and any later trooper's for the same troop, to moderators.
3. Moderators approve or reject it in Troop Verifications as usual.
4. After a denial (`afterMessage` on `SettleTroopCorrection`), an Outside Troop event with nobody left on it is deleted. The trooper's Credit Requests tab still names it.

The **Outside Troop** event type is created when the plugin is turned on. It is inactive, so coordinators can't pick it on the event form, and it is counted. Command staff can change that on the event types page.

## Settings

| Setting | Midwest value | |
|---|---|---|
| Organization | Midwest Garrison | The exact name of the organization the events are filed under. Nothing is offered until it names one. |
| Tracker start date | 2026-03-01 | YYYY-MM-DD. The legacy tracker's launch event (legacy event 5322). |
