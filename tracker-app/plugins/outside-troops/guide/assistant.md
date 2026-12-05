<!--
Notes for the Ask plugin, read while this plugin is enabled: the pages this plugin adds and how
members use them. Format: see plugins/assistant/README.md ("Notes from other plugins").
:host_organization and :tracker_start_date are replaced with this plugin's settings.
-->

## outside_troop_before
route: plugins.outside-troops.form?ran_by=garrison
label: Request credit for an old troop
who: member

This garrison (:host_organization) gives troop credit for its troops from before it started
using this tracker on :tracker_start_date (as YYYY-MM-DD). Those troops can be missing from the
tracker. To ask for credit for one, a member first searches for it on Request troop credit; when
it isn't listed, they press "It was with :host_organization before ..." under "Not listed?", or
go straight to this form. The form asks for the event name, the date (before :tracker_start_date;
later troops are in the tracker already, so search for those by name), about how many hours,
where it was (place and city), their costume, and details that prove they were there (who else
trooped, what they wore, something that happened, a link to photos). Press "Request credit". A
moderator checks it. Once approved it counts toward their troop total like any other troop, and
it shows on My account, Credit Requests tab, while it waits.

## outside_troop_other
route: plugins.outside-troops.form
label: Request credit for a troop with another garrison
who: member

This garrison (:host_organization) also gives troop credit for troops with another garrison,
base, outpost or club, at any past date. The member searches on Request troop credit first;
when it isn't listed, they press "It was with another garrison or group" under "Not listed?", or
go straight to this form. The form asks which garrison or group ran it (for example Southern
California Garrison), the event name, the date, about how many hours, where it was, their
costume, and details that prove they were there. Press "Request credit". A moderator checks it.
Once approved it counts toward their troop total like any other troop. Linking another
garrison's tracker is not needed for this.

### moderator
Outside troop requests arrive in Troop Verifications like any other credit request, with the
member's details. Approve each club that should get credit, or remove the request. A denied
outside troop with nobody else on it is deleted.
