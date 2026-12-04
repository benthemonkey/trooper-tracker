import type { Messages } from '$lib/translate';

/** What drawer.blade.php puts in data-props (AssistantServiceProvider::drawerProps). */
export interface DrawerProps {
    ask_url: string;
    feedback_url: string;
    help_url: string;
    max_question_chars: number;
    messages: Messages;
}

/** A page Ask offers a "Take me there" button for. */
export interface AssistantPage {
    key: string;
    label: string;
    url: string;
}

/** What POST /plugins/assistant/ask returns (AskAssistantController). */
export type AskResponse =
    | { status: 'answered'; answer: string; pages: AssistantPage[] }
    | { status: string; message: string };

/** One question and what came back. */
export interface Exchange {
    question: string;
    answer: string | null;
    pages: AssistantPage[];
    /** Shown instead of an answer: Ask is off, paused, rate limited or failed. */
    notice: string | null;
    rating: 'up' | 'down' | null;
}
