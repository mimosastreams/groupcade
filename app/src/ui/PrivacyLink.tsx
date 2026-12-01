// A link to the site's privacy policy. The App Store wants it reachable inside the app.
import { Linking, Pressable, Text } from 'react-native';
import { links } from '../lib/api';
import { C, F } from './kit';

export function PrivacyLink() {
  return (
    <Pressable
      onPress={() => Linking.openURL(links.privacy()).catch(() => {})}
      accessibilityRole="link"
      hitSlop={8}
      style={{ alignSelf: 'center', minHeight: 44, justifyContent: 'center', paddingHorizontal: 12 }}
    >
      <Text style={{ fontFamily: F.heavy, fontSize: 14, color: C.accent }}>Privacy policy</Text>
    </Pressable>
  );
}
