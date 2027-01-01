// The moon/sun button: switches the app, and the game pages inside it, between light and dark.
import * as Haptics from 'expo-haptics';
import { Pressable } from 'react-native';
import Svg, { Circle, Path } from 'react-native-svg';
import { C } from './kit';
import { setTheme, useTheme } from './theme';

export function ThemeButton() {
  const dark = useTheme() === 'dark';
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={dark ? 'Switch to light mode' : 'Switch to dark mode'}
      hitSlop={6}
      onPress={() => {
        Haptics.selectionAsync().catch(() => {});
        setTheme(dark ? 'light' : 'dark');
      }}
      style={({ pressed }) => ({ width: 44, height: 44, borderRadius: 22, borderWidth: 3, borderColor: C.ol, backgroundColor: C.card, alignItems: 'center', justifyContent: 'center', opacity: pressed ? 0.7 : 1 })}
    >
      {dark ? (
        <Svg width={22} height={22} viewBox="0 0 24 24" fill="none" stroke={C.ink} strokeWidth={2.4} strokeLinecap="round">
          <Circle cx={12} cy={12} r={4.2} fill={C.ink} />
          <Path d="M12 2.5v2M12 19.5v2M2.5 12h2M19.5 12h2M5.3 5.3l1.4 1.4M17.3 17.3l1.4 1.4M18.7 5.3l-1.4 1.4M6.7 17.3l-1.4 1.4" />
        </Svg>
      ) : (
        <Svg width={22} height={22} viewBox="0 0 24 24" fill={C.ink}>
          <Path d="M20.5 14.2A8.6 8.6 0 0 1 9.8 3.5a.6.6 0 0 0-.8-.7 9.6 9.6 0 1 0 12.2 12.2.6.6 0 0 0-.7-.8z" />
        </Svg>
      )}
    </Pressable>
  );
}
