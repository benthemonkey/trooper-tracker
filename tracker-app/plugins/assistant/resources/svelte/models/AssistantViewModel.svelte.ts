import { translate, type Replacements } from '$lib/translate';
import type { AskResponse, DrawerProps, Exchange } from './types';

/** After this many questions the drawer asks the member to start over, to keep each request small. */
export const MAX_EXCHANGES = 10;

const STORAGE_KEY = 'assistant.conversation';

export type Http = (url: string, init: RequestInit) => Promise<Response>;

/**
 * The Ask drawer: the conversation, sending questions and ratings, and keeping the conversation
 * in sessionStorage so it survives the full page load a "Take me there" button causes.
 */
export class AssistantViewModel {
    is_open = $state(false);
    draft = $state('');
    exchanges: Exchange[] = $state([]);
    is_asking = $state(false);

    constructor(
        private readonly props: DrawerProps,
        private readonly http: Http = (url, init) => fetch(url, init),
        private readonly storage: Pick<Storage, 'getItem' | 'setItem' | 'removeItem'> | null = sessionStorageOrNull(),
    ) {
        this.exchanges = this.restore();
    }

    t(key: string, replace: Replacements = {}): string {
        return translate([this.props.messages], key, replace);
    }

    get help_url(): string {
        return this.props.help_url;
    }

    get max_chars(): number {
        return this.props.max_question_chars;
    }

    get is_full(): boolean {
        return this.exchanges.length >= MAX_EXCHANGES;
    }

    get can_ask(): boolean {
        const question = this.draft.trim();

        return !this.is_asking && !this.is_full && question !== '' && question.length <= this.max_chars;
    }

    open(): void {
        this.is_open = true;
    }

    close(): void {
        this.is_open = false;
    }

    startOver(): void {
        this.exchanges = [];
        this.draft = '';
        this.storage?.removeItem(STORAGE_KEY);
    }

    async ask(): Promise<void> {
        if (!this.can_ask) {
            return;
        }

        const question = this.draft.trim();
        const history = this.history();

        this.exchanges.push({ question, answer: null, pages: [], notice: null, rating: null });
        const exchange = this.exchanges[this.exchanges.length - 1];
        this.draft = '';
        this.is_asking = true;

        try {
            const reply = await this.post<AskResponse>(this.props.ask_url, { question, history });

            if ('answer' in reply) {
                exchange.answer = reply.answer;
                exchange.pages = reply.pages;
            } else {
                exchange.notice = reply.message;
            }
        } catch {
            exchange.notice = this.t("Ask couldn't answer just now. Please try again in a moment.");
        } finally {
            this.is_asking = false;
            this.save();
        }
    }

    async rate(exchange: Exchange, helpful: boolean): Promise<void> {
        if (exchange.answer === null || exchange.rating !== null) {
            return;
        }

        exchange.rating = helpful ? 'up' : 'down';
        this.save();

        try {
            await this.post(this.props.feedback_url, {
                is_helpful: helpful,
                question: exchange.question,
                answer: exchange.answer,
            });
        } catch {
            // A lost rating isn't worth bothering the member about.
        }
    }

    /** Answered exchanges only, so a failed question isn't sent back as context. */
    private history(): Array<{ question: string; answer: string }> {
        return this.exchanges
            .filter((exchange) => exchange.answer !== null)
            .map((exchange) => ({ question: exchange.question, answer: exchange.answer as string }));
    }

    private async post<T>(url: string, body: unknown): Promise<T> {
        const response = await this.http(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            body: JSON.stringify(body),
        });

        if (response.status === 204) {
            return undefined as T;
        }

        const data = (await response.json().catch(() => null)) as T | null;

        if (data === null || (!response.ok && !(typeof data === 'object' && 'message' in data))) {
            throw new Error(`Ask request failed: ${response.status}`);
        }

        return data;
    }

    private restore(): Exchange[] {
        try {
            const saved = JSON.parse(this.storage?.getItem(STORAGE_KEY) ?? '[]');

            return Array.isArray(saved) ? (saved as Exchange[]).slice(-MAX_EXCHANGES) : [];
        } catch {
            return [];
        }
    }

    private save(): void {
        try {
            this.storage?.setItem(STORAGE_KEY, JSON.stringify(this.exchanges));
        } catch {
            // Private browsing can refuse storage; the conversation then lasts until the next page.
        }
    }
}

function csrfToken(): string {
    if (typeof document === 'undefined') {
        return '';
    }

    return document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
}

function sessionStorageOrNull(): Storage | null {
    try {
        return typeof sessionStorage === 'undefined' ? null : sessionStorage;
    } catch {
        return null;
    }
}
