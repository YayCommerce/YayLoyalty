import * as React from 'react';
import { Slot } from '@radix-ui/react-slot';
import { useLocation } from 'react-router';

import { cn } from '@/lib/utils';
import { useCombinedRefs } from '@/hooks/useCombinedRefs';

const HeaderNavMenuList = React.forwardRef<HTMLUListElement, HeaderNavMenuListProps>(
  ({ mode = 'router', activeTab, className, asChild = false, children, ...props }, ref) => {
    const Comp = asChild ? Slot : 'ul';
    const listRef = React.useRef<HTMLUListElement>(null);
    const combinedRef = useCombinedRefs(ref, listRef);
    const indicatorRef = React.useRef<HTMLDivElement>(null);
    const { pathname } = useLocation();

    const activeSelector = mode === 'tabs' ? '[data-state="active"]' : '[aria-current="page"]';

    const placeIndicator = React.useCallback(() => {
      if (!listRef.current || !indicatorRef.current) return;

      const activeItemElement = listRef.current.querySelector(
        `${activeSelector}[data-slot="header-navigation-menu-item"]`,
      );
      if (activeItemElement && activeItemElement instanceof HTMLElement) {
        const { clientWidth, offsetLeft } = activeItemElement;
        indicatorRef.current.style.left = `${offsetLeft}px`;
        indicatorRef.current.style.width = `${clientWidth}px`;
      } else {
        indicatorRef.current.style.left = '0px';
        indicatorRef.current.style.width = '0px';
      }
    }, [activeSelector]);

    React.useLayoutEffect(placeIndicator, [placeIndicator, pathname, activeTab]);

    // The items change width with the list's, so the indicator follows a resize too.
    React.useEffect(() => {
      if (!listRef.current || typeof ResizeObserver === 'undefined') return;

      const observer = new ResizeObserver(placeIndicator);
      observer.observe(listRef.current);
      listRef.current
        .querySelectorAll('[data-slot="header-navigation-menu-item"]')
        .forEach((item) => observer.observe(item));
      return () => observer.disconnect();
    }, [placeIndicator, pathname, activeTab]);

    return (
      <Comp
        data-slot="header-navigation-menu-list"
        className={cn('relative flex h-13.5 flex-1 list-none items-stretch justify-start gap-0', className)}
        {...props}
        ref={combinedRef}
      >
        {children}

        <div
          data-slot="header-navigation-menu-indicator"
          className="bg-foreground absolute bottom-0 h-0.75"
          ref={indicatorRef}
          style={{
            transition: 'width 0.3s, left 0.3s',
          }}
        />
      </Comp>
    );
  },
);

interface HeaderNavMenuItemProps extends React.ComponentProps<'li'> {
  asChild?: boolean;
}

const HeaderNavMenuItem = React.forwardRef<HTMLLIElement, HeaderNavMenuItemProps>(
  ({ className, asChild = false, ...props }, ref) => {
    const Comp = asChild ? Slot : 'li';
    return (
      <Comp
        className={cn(
          'text-foreground hover:border-border flex cursor-default items-center justify-center gap-1.5 border-b-3 border-solid border-transparent px-5 text-sm shadow-none transition-colors outline-none hover:cursor-pointer',
          'aria-[current=page]:text-shadow-[0_0_0.05px_currentcolor] data-[state=active]:text-shadow-[0_0_0.05px_currentcolor]',
          className,
        )}
        {...props}
        data-slot="header-navigation-menu-item"
        ref={ref}
      />
    );
  },
);

type NavMode =
  | {
      mode?: 'router';
      activeTab?: undefined;
    }
  | {
      mode: 'tabs';
      activeTab: string;
    };

type HeaderNavMenuListProps = React.ComponentProps<'ul'> &
  NavMode & {
    asChild?: boolean;
  };

export { HeaderNavMenuList, HeaderNavMenuItem };
