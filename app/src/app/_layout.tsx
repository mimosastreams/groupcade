import { Baloo2_800ExtraBold } from '@expo-google-fonts/baloo-2';
import { Nunito_500Medium, Nunito_700Bold, Nunito_800ExtraBold } from '@expo-google-fonts/nunito';
import { useFonts } from 'expo-font';
import { Stack } from 'expo-router';
import * as SplashScreen from 'expo-splash-screen';
import { StatusBar } from 'expo-status-bar';
import { useEffect, useState } from 'react';
import { initAccount } from '../lib/account';
import { DialogHost } from '../ui/Dialog';
import { C } from '../ui/kit';
import { useTheme, useThemeBoot } from '../ui/theme';

SplashScreen.preventAutoHideAsync().catch(() => {});

export default function RootLayout() {
  const [loaded, error] = useFonts({ Baloo2_800ExtraBold, Nunito_500Medium, Nunito_700Bold, Nunito_800ExtraBold });
  const [themed, setThemed] = useState(false);
  useThemeBoot(() => setThemed(true));
  const dark = useTheme() === 'dark';
  const ready = (loaded || !!error) && themed; // A font that fails to load falls back to the system font.
  useEffect(() => {
    if (ready) SplashScreen.hideAsync().catch(() => {});
  }, [ready]);
  useEffect(() => {
    initAccount(); // The optional host account, if this phone is signed in.
  }, []);
  if (!ready) return null;

  return (
    <>
      <StatusBar style={dark ? 'light' : 'dark'} />
      {/* Every screen draws its own top bar in the Sticker Book look. */}
      <Stack screenOptions={{ headerShown: false, contentStyle: { backgroundColor: C.bg } }}>
        <Stack.Screen name="index" />
        <Stack.Screen name="host" />
        <Stack.Screen name="trivia/new" />
        <Stack.Screen name="baloney/new" />
        <Stack.Screen name="scribble/new" />
        <Stack.Screen name="charades/new" />
        <Stack.Screen name="room/[code]" options={{ gestureEnabled: false }} />
        {/* No swipe-back in a game: drawing and sliding answers are swipes, and one near the edge
            used to drop players on the home screen. The on-screen back button still works. */}
        <Stack.Screen name="play/[code]" options={{ gestureEnabled: false }} />
        <Stack.Screen name="account/index" />
        <Stack.Screen name="account/email" />
        <Stack.Screen name="account/pack/[id]" />
      </Stack>
      <DialogHost />
    </>
  );
}
