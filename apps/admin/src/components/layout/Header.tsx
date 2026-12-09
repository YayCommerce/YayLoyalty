import { useEffect, useState } from 'react';

import { cn } from '@/lib/utils';
import { HeaderMenu } from './HeaderMenu';

export default function Header() {
  const scrolled = useScrolled();
  return (
    <header
      className={cn(
        'bg-background @container/header relative flex h-13.5 items-center justify-between gap-0 py-0 pr-3 lg:pr-6',
        scrolled ? 'top-0 shadow-[0_8px_8px_0_rgba(85,93,102,0.3)]' : 'top-11.5 shadow-none',
        'min-[783px]:top-8 sm:max-[783px]:top-11.5',
        'z-10 md:pr-3',
      )}
    >
      <div className="border-border flex h-full bg-[#FFF5DB] px-0.75 pt-0.75">
        <img
          src={`${window.yayLoyaltyMeta.loyaltyMeta.assetsUrl}/images/logo/logo-yay.png`}
          alt="YayLoyalty"
          className="size-12.5"
        />
      </div>

      <HeaderMenu />

      <div className="flex items-center">
        <div id="yayloyalty-header-actions" />
      </div>
    </header>
  );
}

function useScrolled(threshold = 0) {
  const [scrolled, setScrolled] = useState(false);
  useEffect(() => {
    const onScroll = () => setScrolled(window.scrollY > threshold);
    window.addEventListener('scroll', onScroll);
    return () => window.removeEventListener('scroll', onScroll);
  }, [threshold]);
  return scrolled;
}
