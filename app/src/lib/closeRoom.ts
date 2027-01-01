// The host leaves a room: the site closes it, and everyone else goes back to typing a code. Then
// forget the room here and send the TV back to its idle screen.
import { setTvRoomUrl } from '../../modules/groupcade-tv';
import { api, type ApiError } from './api';
import { setCastRoom } from './cast';
import { store, type SavedRoom } from './store';

/** False when the site could not be reached: the room is still open, and still remembered here. */
export async function closeRoom(room: SavedRoom): Promise<boolean> {
  try {
    await api.host(room.code, room.host, 'close');
  } catch (e) {
    const status = (e as ApiError).status;
    if (status !== 404 && status !== 403) return false; // 404: already gone.
  }
  await store.savePlayerToken(room.code, null);
  await store.clearRoom();
  setTvRoomUrl(null);
  setCastRoom(null);
  return true;
}
