import { Tooltip } from "bootstrap";
import type { Attachment } from "svelte/attachments";

type Text = string | null | undefined;

/**
 * A Bootstrap tooltip with the given text, for `{@attach tooltip(text)}`. Unlike a plain `title`,
 * it also shows when tapped on a touch screen. Empty text means no tooltip. When the text
 * changes, Svelte removes the tooltip and adds one with the new text.
 */
export function tooltip(title: Text): Attachment<HTMLElement> {
    return (element) => {
        if (!title) return;
        element.setAttribute("data-bs-title", title);
        if (!element.hasAttribute("tabindex") && !element.matches("a, button, input, select, textarea")) {
            element.setAttribute("tabindex", "0");
        }
        const instance = Tooltip.getOrCreateInstance(element);

        return () => instance.dispose();
    };
}
