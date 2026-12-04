import { describe, expect, it, vi } from 'vitest';
import { AssistantViewModel, MAX_EXCHANGES } from '../../resources/svelte/models/AssistantViewModel.svelte';
import type { DrawerProps, Exchange } from '../../resources/svelte/models/types';

const props: DrawerProps = {
    ask_url: '/plugins/assistant/ask',
    feedback_url: '/plugins/assistant/feedback',
    help_url: '/faq',
    max_question_chars: 500,
    messages: { 'Take me there: :page': 'Hin: :page' },
};

function json(body: unknown, status = 200): Response {
    return new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });
}

function memoryStorage(initial: Record<string, string> = {}) {
    const items = new Map(Object.entries(initial));

    return {
        getItem: (key: string) => items.get(key) ?? null,
        setItem: (key: string, value: string) => void items.set(key, value),
        removeItem: (key: string) => void items.delete(key),
        items,
    };
}

describe('AssistantViewModel', () => {
    it('sends the question with earlier answered exchanges and shows the answer', async () => {
        const http = vi.fn().mockResolvedValue(
            json({ status: 'answered', answer: 'Open My account.', pages: [{ key: 'account', label: 'My account', url: '/account' }] }),
        );
        const earlier: Exchange[] = [
            { question: 'Q1', answer: 'A1', pages: [], notice: null, rating: null },
            { question: 'Q2', answer: null, pages: [], notice: 'Busy', rating: null },
        ];
        const vm = new AssistantViewModel(props, http, memoryStorage({ 'assistant.conversation': JSON.stringify(earlier) }));

        vm.draft = '  How do I add a costume?  ';
        await vm.ask();

        const [url, init] = http.mock.calls[0];
        expect(url).toBe('/plugins/assistant/ask');
        expect(JSON.parse(init.body)).toEqual({
            question: 'How do I add a costume?',
            history: [{ question: 'Q1', answer: 'A1' }],
        });
        expect(vm.exchanges[2].answer).toBe('Open My account.');
        expect(vm.exchanges[2].pages[0].url).toBe('/account');
        expect(vm.draft).toBe('');
        expect(vm.is_asking).toBe(false);
    });

    it('shows the server message when Ask is resting or limited', async () => {
        const http = vi.fn().mockResolvedValue(json({ status: 'paused_for_month', message: 'Resting.' }));
        const vm = new AssistantViewModel(props, http, memoryStorage());

        vm.draft = 'Hi?';
        await vm.ask();

        expect(vm.exchanges[0].answer).toBeNull();
        expect(vm.exchanges[0].notice).toBe('Resting.');
    });

    it('shows a friendly notice when the request fails', async () => {
        const http = vi.fn().mockResolvedValue(new Response('<html>', { status: 500 }));
        const vm = new AssistantViewModel(props, http, memoryStorage());

        vm.draft = 'Hi?';
        await vm.ask();

        expect(vm.exchanges[0].notice).toBe("Ask couldn't answer just now. Please try again in a moment.");
    });

    it('refuses empty, too long or overflowing questions', async () => {
        const http = vi.fn();
        const full = Array.from({ length: MAX_EXCHANGES }, () => ({ question: 'q', answer: 'a', pages: [], notice: null, rating: null }));
        const vm = new AssistantViewModel(props, http, memoryStorage());

        vm.draft = '   ';
        expect(vm.can_ask).toBe(false);
        vm.draft = 'x'.repeat(501);
        expect(vm.can_ask).toBe(false);

        const busy = new AssistantViewModel(props, http, memoryStorage({ 'assistant.conversation': JSON.stringify(full) }));
        busy.draft = 'One more?';
        expect(busy.is_full).toBe(true);
        await busy.ask();

        expect(http).not.toHaveBeenCalled();
    });

    it('keeps the conversation across pages until the member starts over', async () => {
        const storage = memoryStorage();
        const http = vi.fn().mockResolvedValue(json({ status: 'answered', answer: 'Yes.', pages: [] }));
        const vm = new AssistantViewModel(props, http, storage);

        vm.draft = 'Hi?';
        await vm.ask();
        expect(new AssistantViewModel(props, http, storage).exchanges).toHaveLength(1);

        vm.startOver();
        expect(vm.exchanges).toHaveLength(0);
        expect(new AssistantViewModel(props, http, storage).exchanges).toHaveLength(0);
    });

    it('sends one rating per answer', async () => {
        const http = vi.fn().mockResolvedValue(new Response(null, { status: 204 }));
        const vm = new AssistantViewModel(props, http, memoryStorage());
        vm.exchanges = [{ question: 'Q', answer: 'A', pages: [], notice: null, rating: null }];

        await vm.rate(vm.exchanges[0], false);
        await vm.rate(vm.exchanges[0], true);

        expect(http).toHaveBeenCalledTimes(1);
        expect(JSON.parse(http.mock.calls[0][1].body)).toEqual({ is_helpful: false, question: 'Q', answer: 'A' });
        expect(vm.exchanges[0].rating).toBe('down');
    });

    it('translates through the messages it was given', () => {
        const vm = new AssistantViewModel(props, vi.fn(), memoryStorage());

        expect(vm.t('Take me there: :page', { page: 'Konto' })).toBe('Hin: Konto');
        expect(vm.t('Ask')).toBe('Ask');
    });
});
