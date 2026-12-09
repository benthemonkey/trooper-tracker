import type { ShareCard } from './ShareCard';

export interface SocialTarget {
    name: string;
    /** A Font Awesome brands icon. */
    icon: string;
    url: string;
    /** The site can't take a pasted image: download the card for its upload button instead. */
    download: boolean;
}

/**
 * Where a trooper on a computer can post their card. None of these take an image through a link,
 * so each opens the network's own page to post from, with the card on the clipboard to paste in
 * (or downloaded, for Instagram's upload button). The icons are Font Awesome 6.2's, so X keeps
 * the bird, as on the event page.
 */
export function socialTargetsFor(card: ShareCard): SocialTarget[] {
    return [
        { name: 'Facebook', icon: 'fa-facebook', url: 'https://www.facebook.com/', download: false },
        { name: 'Instagram', icon: 'fa-instagram', url: 'https://www.instagram.com/', download: true },
        {
            name: 'X',
            icon: 'fa-twitter',
            url: `https://x.com/intent/post?text=${encodeURIComponent(card.title)}`,
            download: false,
        },
    ];
}
