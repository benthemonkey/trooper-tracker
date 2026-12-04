// @vitest-environment jsdom
import { fireEvent, render, screen } from '@testing-library/svelte';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import AssistantDrawer from '../../resources/svelte/AssistantDrawer.svelte';
import type { DrawerProps } from '../../resources/svelte/models/types';

const props: DrawerProps = {
    ask_url: '/plugins/assistant/ask',
    feedback_url: '/plugins/assistant/feedback',
    help_url: '/faq',
    max_question_chars: 500,
    messages: {},
};

function openButton(): HTMLAnchorElement {
    const opener = document.createElement('a');
    opener.href = '#';
    opener.dataset.assistantOpen = '';
    opener.textContent = 'Ask';
    document.body.appendChild(opener);

    return opener;
}

describe('AssistantDrawer', () => {
    beforeEach(() => {
        sessionStorage.clear();
        document.body.innerHTML = '';
    });

    it('opens from the navbar button and closes with Escape', async () => {
        const { container } = render(AssistantDrawer, { ...props, http: vi.fn() });
        const drawer = container.querySelector('#assistant-drawer') as HTMLElement;

        expect(drawer.classList.contains('show')).toBe(false);
        await fireEvent.click(openButton());
        expect(drawer.classList.contains('show')).toBe(true);

        await fireEvent.keyDown(document, { key: 'Escape' });
        expect(drawer.classList.contains('show')).toBe(false);
    });

    it('asks an example question and offers the page as a link', async () => {
        const http = vi.fn().mockResolvedValue(new Response(JSON.stringify({
            status: 'answered',
            answer: 'Open My account, Costumes tab.',
            pages: [{ key: 'account', label: 'My account', url: '/account' }],
        }), { status: 200 }));
        render(AssistantDrawer, { ...props, http });
        await fireEvent.click(openButton());

        await fireEvent.click(screen.getByRole('button', { name: 'How do I add a costume?' }));

        expect(await screen.findByText('Open My account, Costumes tab.')).toBeTruthy();
        const link = screen.getByRole('link', { name: 'Take me there: My account' });
        expect(link.getAttribute('href')).toBe('/account');
    });

    it('sends the question on Enter', async () => {
        const http = vi.fn().mockResolvedValue(new Response(JSON.stringify({ status: 'answered', answer: 'Yes.', pages: [] }), { status: 200 }));
        render(AssistantDrawer, { ...props, http });
        await fireEvent.click(openButton());

        const box = screen.getByLabelText('Your question');
        await fireEvent.input(box, { target: { value: 'Can I bring a guest?' } });
        await fireEvent.keyDown(box, { key: 'Enter' });

        expect(http).toHaveBeenCalledTimes(1);
        expect(await screen.findByText('Yes.')).toBeTruthy();
    });
});
