import { describe, expect, test } from 'vitest';

import { socialActionFor, socialShareUrl } from '@/pro/campaigns/editor/social-share-url';

describe('socialShareUrl @P-7', () => {
  const store = 'https://shop.example/?a=1&b=2';
  const encoded = encodeURIComponent(store);

  test('builds a share link per network that has one', () => {
    expect(socialShareUrl('facebook', store)).toBe(`https://www.facebook.com/sharer/sharer.php?u=${encoded}`);
    expect(socialShareUrl('x', store)).toBe(`https://x.com/intent/post?url=${encoded}`);
    expect(socialShareUrl('linkedin', store)).toBe(`https://www.linkedin.com/sharing/share-offsite/?url=${encoded}`);
    expect(socialShareUrl('pinterest', store)).toBe(`https://www.pinterest.com/pin/create/button/?url=${encoded}`);
  });

  test('is null for follow-only networks', () => {
    expect(socialShareUrl('instagram', store)).toBeNull();
    expect(socialShareUrl('tiktok', store)).toBeNull();
    expect(socialShareUrl('youtube', store)).toBeNull();
  });
});

describe('socialActionFor', () => {
  test('a share endpoint is a share, with or without www and whatever it shares', () => {
    expect(socialActionFor(socialShareUrl('facebook', 'https://shop.example/') ?? '')).toBe('share');
    expect(socialActionFor('https://facebook.com/sharer/sharer.php?u=https%3A%2F%2Fother.example')).toBe('share');
    expect(socialActionFor('https://www.x.com/intent/post')).toBe('share');
  });

  test('a profile, a look-alike path or text that is no link is a follow', () => {
    expect(socialActionFor('https://www.instagram.com/shop')).toBe('follow');
    expect(socialActionFor('https://www.facebook.com/sharer-page')).toBe('follow');
    expect(socialActionFor('')).toBe('follow');
  });
});
