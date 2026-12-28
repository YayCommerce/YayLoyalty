import { useRef } from 'react';
import { useDebounceFn } from 'rooks';

/**
 * Commits a trimmed search value: an empty one at once, any other after a 300ms debounce.
 *
 * rooks' `useDebounceFn` has no `.cancel()`, so a debounced commit applies only while its value is still pending.
 * Callers with other filters must call `flush()` before those change, so the search in the box goes out with them.
 */
export function useDebouncedSearchCommit(onCommit: (value: string) => void) {
  const pending = useRef<string | null>(null);

  /** Commits a search still waiting for its debounce, at once. */
  function flush() {
    if (pending.current === null) return;

    const value = pending.current;
    pending.current = null;
    onCommit(value);
  }

  const [debouncedFlush] = useDebounceFn(flush, 300, { trailing: true, maxWait: 800 });

  function commit(value: string) {
    const trimmed = value.trim();

    pending.current = trimmed;

    if (trimmed === '') {
      flush();
      return;
    }

    debouncedFlush();
  }

  return { commit, flush };
}
