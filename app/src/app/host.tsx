// Pick a game: the screen the home screen's Host button opens. Each game opens its own
// "new room" screen (or the game's web host screen when the app has no native one).
import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useState } from 'react';
import { Pressable, Text, View } from 'react-native';
import Svg, { Path } from 'react-native-svg';
import { NATIVE_GAMES, type AppGame } from '../games';
import { api } from '../lib/api';
import { Buddy } from '../ui/Buddy';
import { C, F, P, Screen, shadow, TopBar } from '../ui/kit';
import { Logo } from '../ui/Logo';

const TINTS = [C.coralTint, C.goldTint, C.mintTint];

export default function PickGame() {
  const [games, setGames] = useState<AppGame[]>(Object.values(NATIVE_GAMES));
  // Switch game (from a room's end screen): the picked game's setup screen switches that room.
  const { switch: sw } = useLocalSearchParams<{ switch?: string }>();

  useEffect(() => {
    api
      .games()
      .then((r) =>
        setGames(
          r.games.map((g) => ({
            ...(NATIVE_GAMES[g.slug] || {}),
            slug: g.slug,
            name: g.name,
            tagline: g.tagline,
            path: g.url.replace(/^https?:\/\/[^/]+\//, '').replace(/\/$/, ''),
          }))
        )
      )
      .catch(() => {}); // Offline: the built-in list is fine.
  }, []);

  const pick = (g: AppGame) => {
    if (g.newRoute) router.push((sw ? { pathname: g.newRoute, params: { switch: sw } } : g.newRoute) as never);
    else router.push({ pathname: '/play/[code]', params: { code: 'new', path: g.path } });
  };

  return (
    <Screen top={<TopBar title={sw ? 'Pick the next game' : 'Pick a game'} onBack={() => router.back()} />}>
      <View style={{ gap: 14 }}>
        {games.filter((g) => !sw || g.newRoute).map((g, i) => (
          <Pressable
            key={g.slug}
            onPress={() => pick(g)}
            accessibilityRole="button"
            accessibilityLabel={`Host ${g.name}`}
            accessibilityHint={g.tagline}
            style={({ pressed }) => [
              { backgroundColor: TINTS[i % TINTS.length] || C.coralTint, borderWidth: 3, borderColor: C.ink, borderRadius: 22, padding: 14, flexDirection: 'row', alignItems: 'center', gap: 14 },
              pressed ? { transform: [{ translateX: 2 }, { translateY: 2 }] } : shadow(4),
            ]}
          >
            <View style={{ width: 84, height: 84, borderRadius: 18, borderWidth: 3, borderColor: C.ink, backgroundColor: C.sky, alignItems: 'center', justifyContent: 'center' }}>
              {g.slug === 'trivia' ? <Logo size={60} /> : <Buddy index={i} size={60} />}
            </View>
            <View style={{ flex: 1, gap: 2 }}>
              <Text style={{ fontFamily: F.display, fontSize: 26, lineHeight: 30, color: C.ink }}>{g.name}</Text>
              <Text style={{ fontFamily: F.body, fontSize: 14, lineHeight: 19, color: C.mist }}>{g.tagline || 'Starts a new room.'}</Text>
            </View>
            <View style={{ width: 48, height: 48, borderRadius: 24, borderWidth: 3, borderColor: C.ink, backgroundColor: C.accent, alignItems: 'center', justifyContent: 'center' }}>
              <Svg width={20} height={20} viewBox="0 0 24 24" fill="none" stroke={C.white} strokeWidth={3} strokeLinecap="round" strokeLinejoin="round">
                <Path d="M5 12h14M13 6l6 6-6 6" />
              </Svg>
            </View>
          </Pressable>
        ))}

        <P muted small center style={{ fontFamily: F.bold }}>
          More games are on the way.
        </P>
      </View>
    </Screen>
  );
}
