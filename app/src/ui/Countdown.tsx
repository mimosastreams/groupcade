// The countdown before a game starts (the room is still in the lobby, so people can join), and before
// the guessing in Scribble Squad.
import { useEffect, useState } from 'react';
import { Text } from 'react-native';
import { Popup } from './Dialog';
import { Button, C, Card, F, H2 } from './kit';

export function Countdown({ go, title, now, onStart, onCancel }: { go: number; title: string; now: () => number; onStart: () => void; onCancel?: () => void }) {
  const [, tick] = useState(0);
  useEffect(() => {
    if (!go) return;
    const t = setInterval(() => tick((x) => x + 1), 200);
    return () => clearInterval(t);
  }, [go]);
  const n = Math.min(10, Math.ceil((go - now()) / 1000));
  return (
    <Popup open={!!go} onCancel={() => {}}>
      <Card style={{ alignItems: 'center', gap: 10, padding: 22 }}>
        <H2>{title}</H2>
        <Text accessibilityLiveRegion="polite" style={{ fontFamily: F.display, fontSize: 110, lineHeight: 130, color: n <= 3 ? C.out : C.ink }}>
          {n > 0 ? n : 'Go!'}
        </Text>
        <Button kind="go" title="Start now" onPress={onStart} />
        {onCancel ? <Button kind="ghost" title="Cancel" onPress={onCancel} /> : null}
      </Card>
    </Popup>
  );
}
