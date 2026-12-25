// The hidden word on a guessing screen (Scribble Squad, Charades).
import { Text, View } from 'react-native';
import { C, F } from '../../ui/kit';

/** The word as blanks: one short line per letter (first letters filled in halfway through), words wrapping as units. */
export function Mask({ mask }: { mask: string }) {
  const n = mask.replace(/[^_]/g, '').length;
  return (
    <View accessible accessibilityLabel={`${n} letters`} style={{ flexDirection: 'row', flexWrap: 'wrap', justifyContent: 'center', columnGap: 18, rowGap: 8, paddingVertical: 4 }}>
      {mask.split(' ').map((w, i) => (
        <View key={i} style={{ flexDirection: 'row', gap: 8, alignItems: 'flex-end' }}>
          {w.split('').map((ch, j) =>
            ch === '_' ? (
              <View key={j} style={{ width: 16, height: 30, borderBottomWidth: 4, borderBottomColor: C.ink }} />
            ) : (
              <Text key={j} style={{ fontFamily: F.display, fontSize: 26, lineHeight: 32, color: C.ink, minWidth: 16, textAlign: 'center' }}>
                {ch}
              </Text>
            )
          )}
        </View>
      ))}
    </View>
  );
}
