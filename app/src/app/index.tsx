// Home: join someone's game first, then host one. Host opens the Pick a game screen (host.tsx).
// A still-open room shows above the Host button, with a way back in and a way to close it.
import { router, useFocusEffect } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { Platform, Pressable, Text, TextInput, View } from 'react-native';
import Svg, { Path } from 'react-native-svg';
import { setTvRoomUrl } from '../../modules/groupcade-tv';
import { NATIVE_GAMES } from '../games';
import { api } from '../lib/api';
import { useAccount } from '../lib/account';
import { closeRoom } from '../lib/closeRoom';
import { store, type SavedRoom } from '../lib/store';
import { dialog } from '../ui/Dialog';
import { Button, C, Card, F, H1, H2, P, Row, Screen, shadow } from '../ui/kit';
import { Logo, LogoWide } from '../ui/Logo';
import { ThemeButton } from '../ui/ThemeButton';
import { PrivacyLink } from '../ui/PrivacyLink';
import { useTheme } from '../ui/theme';

type Open = SavedRoom & { players: number; name: string };

export default function Home() {
  useTheme();
  const [open, setOpen] = useState<Open | null>(null);
  const [code, setCode] = useState('');
  const [closing, setClosing] = useState(false);
  const { user } = useAccount();

  // How many games there are, for the Host button's line. The pick itself is on the next screen.
  const [gameCount, setGameCount] = useState(Object.keys(NATIVE_GAMES).length);
  useEffect(() => {
    api
      .games()
      .then((r) => setGameCount(r.games.length))
      .catch(() => {}); // Offline: the built-in count is fine.
  }, []);

  // Back on the home screen: the TV goes to its idle screen, and offer the last room if it's still live.
  const check = useCallback(() => {
    let live = true;
    store.room().then(async (r) => {
      if (!r) return live && setOpen(null);
      try {
        const st = await api.state(r.code, r.host);
        const name = NATIVE_GAMES[r.game]?.name || r.game;
        if (live) setOpen(st.host ? { ...r, players: st.players.length, name } : null);
      } catch {
        if (live) setOpen(null);
      }
    });
    return () => {
      live = false;
    };
  }, []);
  useFocusEffect(
    useCallback(() => {
      setTvRoomUrl(null);
      return check();
    }, [check])
  );

  const close = async (then?: () => void) => {
    if (!open) return then?.();
    setClosing(true);
    const closed = await closeRoom(open);
    setClosing(false);
    if (!closed) return dialog.alert('Could not close the room', 'Check your connection and try again.');
    setOpen(null);
    then?.();
  };

  const confirmClose = () =>
    dialog.alert(`Close room ${open?.code}?`, 'This sends everyone in it back to the code screen.', [
      { text: 'Keep it', style: 'cancel' },
      { text: 'Close room', style: 'destructive', onPress: () => close() },
    ]);

  const confirmNew = () =>
    dialog.alert('Host a new game?', `This closes your open room ${open?.code} and starts a new one.`, [
      { text: 'Cancel', style: 'cancel' },
      { text: 'Close and pick a game', onPress: () => close(() => router.push('/host')) },
    ]);

  const join = () => {
    const c = code.toUpperCase().replace(/[^A-Z0-9]/g, '');
    if (c.length === 6) router.push({ pathname: '/play/[code]', params: { code: c } });
  };

  return (
    <Screen
      top={
        <View style={{ paddingHorizontal: 20, paddingTop: 10, paddingBottom: 4, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }}>
          <LogoWide height={40} />
          <Row style={{ flexWrap: 'nowrap', gap: 8 }}>
            <ThemeButton />
            <AccountButton signedIn={!!user} />
          </Row>
        </View>
      }
    >
      <Card tint={C.mintTint} lifted style={{ borderRadius: 28, padding: 20, gap: 14 }}>
        <View style={{ gap: 4 }}>
          <H1>Join a game</H1>
          <Text nativeID="codeLabel" style={{ fontFamily: F.bold, fontSize: 15, color: C.mist }}>
            Type the 6-character code from the TV.
          </Text>
        </View>
        <TextInput
          value={code}
          onChangeText={(t) => setCode(t.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 6))}
          placeholder="K7M4QX"
          placeholderTextColor={C.faint}
          keyboardAppearance={C.dark ? 'dark' : 'light'}
          autoCapitalize="characters"
          autoCorrect={false}
          maxLength={6}
          returnKeyType="go"
          onSubmitEditing={join}
          accessibilityLabelledBy="codeLabel"
          accessibilityLabel="Room code"
          style={{ height: 64, borderRadius: 18, borderWidth: 3, borderColor: C.ol, backgroundColor: C.card, color: C.ink, fontSize: 32, fontFamily: F.display, letterSpacing: 6, textAlign: 'center', paddingTop: 6 }}
        />
        <Button kind="hot" title="Join" onPress={join} disabled={code.length !== 6} />
      </Card>

      <View style={{ gap: 14, marginTop: 8 }}>
        <H2 style={{ fontSize: 26 }}>Or host a game</H2>

        {open ? (
          <Card tint={C.gold} style={{ gap: 12, padding: 14 }}>
            <View>
              <Text style={{ fontFamily: F.display, fontSize: 20, lineHeight: 24, color: C.on }}>Your room is still open</Text>
              <Text style={{ fontFamily: F.heavy, fontSize: 14, color: C.on }}>
                {open.name} · Room {open.code} · {open.players} player{open.players === 1 ? '' : 's'}
              </Text>
            </View>
            <View style={{ flexDirection: 'row', gap: 10 }}>
              <View style={{ flex: 1 }}>
                <Button small kind="dark" title="Back to my room" onPress={() => router.push({ pathname: '/room/[code]', params: { code: open.code } })} />
              </View>
              <Button small title="Close room" busy={closing} onPress={confirmClose} />
            </View>
          </Card>
        ) : null}

        <Pressable
          onPress={() => (open ? confirmNew() : router.push('/host'))}
          accessibilityRole="button"
          accessibilityLabel="Host a game"
          accessibilityHint={open ? 'Closes your open room first' : 'Pick which game to play next'}
          style={({ pressed }) => [
            { backgroundColor: C.coralTint, borderWidth: 3, borderColor: C.ol, borderRadius: 22, padding: 14, flexDirection: 'row', alignItems: 'center', gap: 14 },
            pressed ? { transform: [{ translateX: 2 }, { translateY: 2 }] } : shadow(4),
          ]}
        >
          <View style={{ width: 84, height: 84, borderRadius: 18, borderWidth: 3, borderColor: C.ol, backgroundColor: C.sky, alignItems: 'center', justifyContent: 'center' }}>
            <Logo size={60} />
          </View>
          <View style={{ flex: 1, gap: 2 }}>
            <Text style={{ fontFamily: F.display, fontSize: 26, lineHeight: 30, color: C.ink }}>Host a game</Text>
            <Text style={{ fontFamily: F.body, fontSize: 14, lineHeight: 19, color: C.mist }}>
              {open ? 'Starts a new room. Your open room closes first.' : `Pick from ${gameCount} games next.`}
            </Text>
          </View>
          <View style={{ width: 48, height: 48, borderRadius: 24, borderWidth: 3, borderColor: C.ol, backgroundColor: C.fill, alignItems: 'center', justifyContent: 'center' }}>
            <Svg width={20} height={20} viewBox="0 0 24 24" fill="none" stroke={C.white} strokeWidth={3} strokeLinecap="round" strokeLinejoin="round">
              <Path d="M5 12h14M13 6l6 6-6 6" />
            </Svg>
          </View>
        </Pressable>

        <P muted small center style={{ fontFamily: F.bold }}>
          More games are on the way.
        </P>
        <P muted small center>
          Only you need the app. Everyone else joins in their phone's browser with the code, and the game goes on your TV with{' '}
          {Platform.OS === 'android' ? 'Chromecast, an HDMI cable or any TV browser.' : 'AirPlay, Chromecast or any TV browser.'}
        </P>
        <PrivacyLink />
      </View>
    </Screen>
  );
}

/** Top-right: the host's account (optional). */
function AccountButton({ signedIn }: { signedIn: boolean }) {
  return (
    <Pressable
      onPress={() => router.push('/account')}
      accessibilityRole="button"
      accessibilityLabel={signedIn ? 'Your account' : 'Sign in to save your games'}
      hitSlop={8}
      style={({ pressed }) => [
        { height: 44, borderRadius: 22, borderWidth: 3, borderColor: C.ol, backgroundColor: signedIn ? C.gold : C.card, flexDirection: 'row', alignItems: 'center', gap: 6, paddingHorizontal: signedIn ? 10 : 14, opacity: pressed ? 0.7 : 1 },
      ]}
    >
      <Svg width={20} height={20} viewBox="0 0 24 24" fill="none" stroke={signedIn ? C.on : C.ink} strokeWidth={2.5} strokeLinecap="round" strokeLinejoin="round">
        <Path d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21c0-4 4-6 8-6s8 2 8 6" />
      </Svg>
      {signedIn ? null : <Text style={{ fontFamily: F.heavy, fontSize: 15, color: C.ink }}>Sign in</Text>}
    </Pressable>
  );
}
