// Light and dark mode. Follows the phone until someone taps the moon/sun button; then their pick is
// remembered on this phone. Colors live in C (ui/kit.tsx), which is swapped in place, so every screen
// that reads C must call useTheme() once to redraw when it changes.
import { useEffect, useSyncExternalStore } from 'react';
import { Appearance } from 'react-native';
import { store } from '../lib/store';
import { paint } from './kit';

export type Theme = 'light' | 'dark';

let pick: Theme | null = null;
let current: Theme = 'light';
const listeners = new Set<() => void>();

function apply() {
  const next: Theme = pick ?? (Appearance.getColorScheme() === 'dark' ? 'dark' : 'light');
  if (next === current) return;
  current = next;
  paint(next === 'dark');
  listeners.forEach((l) => l());
}

const subscribe = (l: () => void) => {
  listeners.add(l);
  return () => void listeners.delete(l);
};

export function useTheme(): Theme {
  return useSyncExternalStore(subscribe, () => current);
}

export function setTheme(t: Theme) {
  pick = t;
  store.saveTheme(t);
  apply();
}

/** Load the saved pick before the first screen shows, and follow the phone's setting after that. */
export function useThemeBoot(done: () => void) {
  useEffect(() => {
    store
      .theme()
      .then((t) => {
        pick = pick ?? t;
        apply();
      })
      .catch(() => {})
      .finally(done);
    const sub = Appearance.addChangeListener(apply);
    return () => sub.remove();
    // Boot once.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);
}
