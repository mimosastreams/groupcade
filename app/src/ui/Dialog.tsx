// In-app pop-ups that stand in for React Native's Alert.alert and Alert.prompt.
// Why: once the TV screen is attached, iOS has two active scenes, and React Native puts its
// native alerts in the first one it finds, which can be the TV. The host then can't see or tap
// them ("Play too", "Home", "End game" seem to do nothing). These pop-ups live in the phone's
// own screen, so they always show up on the phone.
import { useEffect, useState, type ReactNode } from 'react';
import { Modal, Pressable, TextInput, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { Button, C, Card, F, H2, P, shadow } from './kit';
import { useTheme } from './theme';

type DialogButton = { text: string; style?: 'cancel' | 'destructive' | 'default'; onPress?: () => void };
type Req =
  | { kind: 'alert'; title: string; message?: string; buttons: DialogButton[] }
  | { kind: 'prompt'; title: string; message?: string; initial: string; onSubmit: (text: string) => void };

let show: ((r: Req | null) => void) | null = null;

export const dialog = {
  /** Same shape as Alert.alert(title, message, buttons). */
  alert(title: string, message?: string, buttons?: DialogButton[]) {
    const r: Req = { kind: 'alert', title, message, buttons: buttons && buttons.length ? buttons : [{ text: 'OK' }] };
    if (show) show(r);
  },
  /** Same shape as Alert.prompt(title, message, callback, type, defaultValue). */
  prompt(title: string, message: string, onSubmit: (text: string) => void, _type?: string, initial = '') {
    if (show) show({ kind: 'prompt', title, message, initial, onSubmit });
  },
};

/** The dark backdrop and card every pop-up sits in. With a text box (`typing`) the card sits near the top,
 * clear of any keyboard. It doesn't measure the keyboard on purpose: with a TV connected iOS can report
 * the keyboard's place wrongly, and KeyboardAvoidingView then squashed the whole pop-up to nothing. */
export function Popup({ open, typing, onCancel, children }: { open: boolean; typing?: boolean; onCancel: () => void; children: ReactNode }) {
  const insets = useSafeAreaInsets();
  return (
    <Modal visible={open} transparent animationType="fade" onRequestClose={onCancel}>
      <Pressable
        onPress={onCancel}
        style={[{ flex: 1, backgroundColor: 'rgba(27,31,59,0.55)', justifyContent: 'center', padding: 20 }, typing ? { justifyContent: 'flex-start', paddingTop: insets.top + 24 } : null]}
      >
        <Pressable onPress={() => {}}>{children}</Pressable>
      </Pressable>
    </Modal>
  );
}

/** Mount once, at the app's root. */
export function DialogHost() {
  useTheme();
  const [req, setReq] = useState<Req | null>(null);
  const [text, setText] = useState('');
  useEffect(() => {
    show = (r) => {
      setReq(r);
      if (r && r.kind === 'prompt') setText(r.initial);
    };
    return () => {
      show = null;
    };
  }, []);

  const close = () => setReq(null);
  const cancel = () => {
    if (req?.kind === 'alert') req.buttons.find((b) => b.style === 'cancel')?.onPress?.();
    close();
  };
  const submit = () => {
    if (req?.kind !== 'prompt') return;
    const t = text.trim();
    if (!t) return;
    close();
    req.onSubmit(t);
  };

  return (
    <Popup open={!!req} typing={req?.kind === 'prompt'} onCancel={cancel}>
      {req ? (
        <Card lifted style={[{ borderRadius: 26, padding: 18, gap: 12 }, shadow(6)]}>
          <H2>{req.title}</H2>
          {req.message ? <P muted small>{req.message}</P> : null}
          {req.kind === 'prompt' ? (
            <TextInput
              value={text}
              onChangeText={(t) => setText(t.slice(0, 16))}
              placeholder="Your name"
              placeholderTextColor={C.faint}
              keyboardAppearance={C.dark ? 'dark' : 'light'}
              autoFocus
              maxLength={16}
              returnKeyType="go"
              onSubmitEditing={submit}
              style={{ height: 54, borderRadius: 16, borderWidth: 3, borderColor: C.ol, backgroundColor: C.card, color: C.ink, fontSize: 20, fontFamily: F.heavy, paddingHorizontal: 14 }}
            />
          ) : null}
          {req.kind === 'prompt' ? (
            <View style={{ flexDirection: 'row', gap: 10 }}>
              <>
                <View style={{ flex: 1 }}>
                  <Button kind="ghost" title="Cancel" onPress={close} />
                </View>
                <View style={{ flex: 1 }}>
                  <Button kind="go" title="Join" onPress={submit} disabled={!text.trim()} />
                </View>
              </>
            </View>
          ) : null}
          {req.kind === 'alert' ? (
            // One full-width button per row, so long labels like "Close and host" always fit.
            // The action goes on top as a filled sticker button; Cancel/Keep sits under it.
            <View style={{ gap: 6 }}>
              {[...req.buttons.filter((b) => b.style !== 'cancel'), ...req.buttons.filter((b) => b.style === 'cancel')].map((b) => (
                <Button
                  key={b.text}
                  kind={b.style === 'cancel' ? 'ghost' : b.style === 'destructive' ? 'hot' : 'go'}
                  title={b.text}
                  onPress={() => {
                    close();
                    b.onPress?.();
                  }}
                />
              ))}
            </View>
          ) : null}
        </Card>
      ) : null}
    </Popup>
  );
}
