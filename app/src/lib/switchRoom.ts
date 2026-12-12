// Making the next room from a "new room" screen. With a switch code (the host tapped Switch game on
// the end screen), the host's current room changes game instead: everyone stays in, same code.
// Otherwise a new room is made, and the room the host just closed points its players at it.
import { router } from 'expo-router';
import { api } from './api';
import { store } from './store';

export async function makeRoom(slug: string, settings: object, switchCode?: string) {
  const saved = switchCode ? await store.room() : null;
  if (saved && saved.code === switchCode) {
    await api.host(saved.code, saved.host, 'switch', { game: slug, ...settings });
    await store.saveRoom({ ...saved, game: slug, path: slug });
    // Back to the room's host screen, which is still open under the game picker.
    router.dismissTo({ pathname: '/room/[code]', params: { code: saved.code } });
    return;
  }
  const last = await store.lastClosed();
  const r = await api.createRoom(slug, last ? { ...settings, from: last.code, from_host: last.host } : settings);
  await store.saveRoom({ code: r.code, host: r.host, game: slug, path: slug, made: Date.now() });
  router.replace({ pathname: '/room/[code]', params: { code: r.code } });
}
