import { page } from "@inertiajs/svelte";

/**
 * Midwest only, temporary: remove at cutover along with TestSiteSignUpAlert.svelte, its line in
 * Display.svelte and ShiftSignUp.svelte, its lines in lang/en/events.php and the marker in
 * partials/staging-banner.blade.php.
 *
 * After a sign-up on the test site, tells the trooper it doesn't count. The banner says so too,
 * but members miss it. Only for those the banner marks (everyone but command staff), and only
 * when the sign-up went through: a refused one comes back with a danger toast.
 */
class TestSiteSignUpAlert {
    show = $state(false);

    afterSignUp = () => {
        const is_marked = document.querySelector("[data-test-site-sign-up-alert]") !== null;
        const flash = page.props.flash as Record<string, string[] | undefined> | undefined;

        if (is_marked && !flash?.danger?.length) {
            this.show = true;
        }
    };

    close = () => {
        this.show = false;
    };
}

export const testSiteSignUpAlert = new TestSiteSignUpAlert();
