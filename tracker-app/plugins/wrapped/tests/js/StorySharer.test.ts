// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { StorySharer } from '../../resources/svelte/models/StorySharer';
import { shareCardFor } from '../../resources/svelte/models/ShareCard';
import { WrappedStoryViewModel } from '../../resources/svelte/models/WrappedStoryViewModel.svelte';
import { props } from './story';

const card = shareCardFor(new WrappedStoryViewModel(props()));

beforeEach(() => {
    const ctx = new Proxy({ measureText: () => ({ width: 10 }) } as Record<string, unknown>, {
        get: (target, key) => target[key as string] ?? (() => ({ addColorStop: vi.fn() })),
        set: () => true,
    });
    HTMLCanvasElement.prototype.getContext = vi.fn(() => ctx) as never;
    HTMLCanvasElement.prototype.toBlob = function (callback: BlobCallback) {
        callback(new Blob(['png'], { type: 'image/png' }));
    };
    HTMLCanvasElement.prototype.toDataURL = () => 'data:image/png;base64,card';
});

afterEach(() => vi.restoreAllMocks());

describe('StorySharer', () => {
    it("hands the image to the Troop Tracker app's share sheet inside the app", async () => {
        const app = { postMessage: vi.fn() };
        const share = vi.fn();
        const subject = new StorySharer({ navigator: { share, canShare: () => true }, app });

        expect((await subject.share(card)).outcome).toBe('shared');
        expect(JSON.parse(app.postMessage.mock.calls[0][0])).toEqual({
            image: 'data:image/png;base64,card', filename: 'wrapped-2026.png', title: '2026 Wrapped',
        });
        expect(share).not.toHaveBeenCalled();
    });

    it('finds the app channel on the page', async () => {
        const app = { postMessage: vi.fn() };
        (window as unknown as { TroopTrackerShare?: unknown }).TroopTrackerShare = app;

        try {
            expect((await new StorySharer({ navigator: {} }).share(card)).outcome).toBe('shared');
            expect(app.postMessage).toHaveBeenCalled();
        } finally {
            delete (window as unknown as { TroopTrackerShare?: unknown }).TroopTrackerShare;
        }
    });

    it('hands the image to the share sheet where the phone takes files', async () => {
        const share = vi.fn(async () => undefined);
        const subject = new StorySharer({ navigator: { share, canShare: () => true } });

        expect((await subject.share(card)).outcome).toBe('shared');

        const files = (share.mock.calls[0] as unknown as [ShareData])[0].files as File[];
        expect(files[0].name).toBe('wrapped-2026.png');
        expect(files[0].type).toBe('image/png');
        // With a title, iOS's Copy copies the title instead of the image.
        expect((share.mock.calls[0] as unknown as [ShareData])[0].title).toBeUndefined();
    });

    it('copies the image to the clipboard', async () => {
        const items: ClipboardItem[] = [];
        const write = vi.fn(async (written: ClipboardItem[]) => void items.push(...written));
        vi.stubGlobal('ClipboardItem', class {
            constructor(public readonly data: Record<string, Promise<Blob>>) {}
        });
        const subject = new StorySharer({ navigator: { clipboard: { write } as unknown as Clipboard } });

        expect(subject.canCopy).toBe(true);
        expect(await subject.copy(card)).toBe(true);

        const png = await (items[0] as unknown as { data: Record<string, Promise<Blob>> }).data['image/png'];
        expect(png.type).toBe('image/png');
        vi.unstubAllGlobals();
    });

    it('says when the image cannot be copied', async () => {
        vi.stubGlobal('ClipboardItem', class {});
        const write = vi.fn(async () => {
            throw new DOMException('denied', 'NotAllowedError');
        });

        expect(await new StorySharer({ navigator: { clipboard: { write } as unknown as Clipboard } }).copy(card)).toBe(false);
        vi.unstubAllGlobals();
        expect(new StorySharer({ navigator: {} }).canCopy).toBe(false);
    });

    it('says nothing when the trooper closes the share sheet', async () => {
        const share = vi.fn(async () => {
            throw new DOMException('closed', 'AbortError');
        });
        const subject = new StorySharer({ navigator: { share, canShare: () => true } });

        expect((await subject.share(card)).outcome).toBe('cancelled');
    });

    it('hands back the image to show where files cannot be shared, as in the app', async () => {
        const subject = new StorySharer({ navigator: {} });

        expect(await subject.share(card)).toEqual({ outcome: 'preview', image: 'data:image/png;base64,card' });
    });

    it('falls back to the image when the share sheet takes no files', async () => {
        const share = vi.fn();
        const subject = new StorySharer({ navigator: { share, canShare: () => false } });

        expect((await subject.share(card)).outcome).toBe('preview');
        expect(share).not.toHaveBeenCalled();
    });

    it('copies the card and hands it back for the social links on a computer', async () => {
        const share = vi.fn();
        const write = vi.fn(async () => undefined);
        vi.stubGlobal('ClipboardItem', class {});
        const subject = new StorySharer({
            navigator: { share, canShare: () => true, clipboard: { write } as unknown as Clipboard },
            desktop: true,
        });

        expect(subject.isDesktop).toBe(true);
        const result = await subject.share(card);

        expect(result).toMatchObject({ outcome: 'social', image: 'data:image/png;base64,card' });
        expect(await result.copied).toBe(true);
        expect(write).toHaveBeenCalled();
        expect(share).not.toHaveBeenCalled();
        vi.unstubAllGlobals();
    });

    it('still shows the social links on a computer that cannot copy', async () => {
        const subject = new StorySharer({ navigator: {}, desktop: true });

        const result = await subject.share(card);

        expect(result.outcome).toBe('social');
        expect(await result.copied).toBe(false);
    });

    it('shows the social links without waiting on a clipboard that never answers', async () => {
        vi.stubGlobal('ClipboardItem', class {});
        const write = vi.fn(() => new Promise<void>(() => {}));
        const subject = new StorySharer({
            navigator: { clipboard: { write } as unknown as Clipboard },
            desktop: true,
        });

        expect((await subject.share(card)).outcome).toBe('social');
        vi.unstubAllGlobals();
    });

    it("uses the app's share sheet even where the app looks like a computer", async () => {
        const app = { postMessage: vi.fn() };
        const subject = new StorySharer({ navigator: {}, app, desktop: true });

        expect(subject.isDesktop).toBe(false);
        expect((await subject.share(card)).outcome).toBe('shared');
    });

    it('tells a computer from a phone or an iPad by its pointer', () => {
        const pointer = (fine: boolean) => vi.stubGlobal('matchMedia', () => ({ matches: fine }));

        pointer(true);
        expect(new StorySharer({ navigator: {}, app: null }).isDesktop).toBe(true);
        pointer(false);
        expect(new StorySharer({ navigator: {}, app: null }).isDesktop).toBe(false);

        pointer(true);
        vi.spyOn(navigator, 'userAgent', 'get').mockReturnValue('Mozilla/5.0 (Macintosh; Intel Mac OS X)');
        Object.defineProperty(navigator, 'maxTouchPoints', { value: 5, configurable: true });

        try {
            expect(new StorySharer({ navigator: {}, app: null }).isDesktop).toBe(false);
        } finally {
            delete (navigator as unknown as { maxTouchPoints?: number }).maxTouchPoints;
            vi.unstubAllGlobals();
        }
    });

    it('fails without a canvas', async () => {
        HTMLCanvasElement.prototype.getContext = vi.fn(() => null) as never;

        expect((await new StorySharer({ navigator: {} }).share(card)).outcome).toBe('failed');
    });
});
