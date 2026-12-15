<!--
    Midwest only, temporary: remove at cutover (see models/test-site-sign-up-alert.svelte.ts).
    Shown after a sign-up on the test site: it doesn't count, and where the real tracker is.
-->
<script lang="ts">
    import { t } from "$lib/i18n";
    import Modal from "$lib/components/ui/Modal.svelte";
    import { testSiteSignUpAlert as notice } from "../../models/test-site-sign-up-alert.svelte";

    const REAL_TRACKER_URL = "https://midwestgarrison.com/tracker/";
</script>

<Modal bind:show={notice.show} title={t("This sign-up doesn't count")} canClose={notice.close}>
    <p>
        {t("You're on the test site. The event coordinator won't see this sign-up, and it will be erased Monday morning.")}
    </p>
    <p class="fw-bold">{t("To really go to a troop, sign up on the real Troop Tracker.")}</p>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-primary" href={REAL_TRACKER_URL}>{t("Go to the real tracker")}</a>
        <button type="button" class="btn btn-secondary-action" onclick={notice.close}>{t("Keep testing")}</button>
    </div>
</Modal>
