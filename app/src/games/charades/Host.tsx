// The host's controller for a Charades room: lobby, then turns (get ready, one player acts while the
// rest type guesses, the answer), scores after each round, and winners. The host can play too: their
// secret prompt and their guess box are right here.
import * as Haptics from 'expo-haptics';
import { useEffect, useState } from 'react';
import { Text, View } from 'react-native';
import { api, type CharadesConfig, type CharadesState } from '../../lib/api';
import { useGameConfig } from '../../lib/gameConfig';
import { Field } from '../../ui/Field';
import { Banner, Button, C, Card, F, H2, P, Row, Screen, Tag } from '../../ui/kit';
import { TvCard } from '../../ui/TvCard';
import { GameFrame, LobbyFrame, PointsStandings, ResultsHeader, SaveGames, kick, useHostRun } from '../shared/HostParts';
import { Mask } from '../shared/Mask';
import { CharadesSettingsForm, type CharadesSettings } from './Settings';

type Props = {
  st: CharadesState;
  act: (action: string, extra?: object) => Promise<unknown>;
  now: () => number;
  offline: boolean;
  myName: string | null;
  myToken: string | null;
  onAnswered: () => void;
  onPlayToo: () => void;
  onLeave: () => void;
  onClose: () => void;
  onNewRoom: () => void;
};

type Me = NonNullable<CharadesState['me']>;
type Send = (type: string, payload: object, quiet?: boolean) => Promise<{ ok: boolean; code: string; msg?: string }>;

const FALLBACK: CharadesConfig = { cats: [], rounds: [1, 2, 3, 4, 5], secs: [45, 60, 90] };
const ACTOR_PTS = 200;
const fmt = (n: number) => n.toLocaleString('en-US');

export function CharadesHost(p: Props) {
  const { st } = p;
  const { busy, err, setErr, run, confirmEnd } = useHostRun(p.act);
  const { cfg } = useGameConfig<CharadesConfig>('charades');
  const order = new Map(st.players.map((x, i) => [x.name, i]));
  const buddyOf = (name: string) => order.get(name) ?? 0;
  const me = p.myToken && st.me ? st.me : null;

  const send: Send = async (type, payload, quiet = false) => {
    if (!p.myToken) return { ok: false, code: '' };
    if (!quiet) setErr('');
    try {
      await api.play(st.code, p.myToken, type, payload);
      Haptics.notificationAsync(Haptics.NotificationFeedbackType.Success).catch(() => {});
      p.onAnswered();
      return { ok: true, code: '' };
    } catch (e) {
      const x = e as Error & { code?: string };
      if (!quiet) setErr(x.message);
      return { ok: false, code: x.code || '', msg: x.message };
    }
  };

  // ------------------------------------------------------------------ lobby
  if (st.phase === 'lobby') {
    const value: CharadesSettings = { rounds: st.rounds, secs: st.secs, cats: st.only };
    return (
      <LobbyFrame
        title="Charades"
        code={st.code}
        path={st.game}
        players={st.players}
        myName={p.myName}
        onPlayToo={p.onPlayToo}
        onKick={(pl) => kick(pl, run)}
        onLeave={p.onLeave}
        onClose={p.onClose}
        onStart={() => run('start')}
        starting={busy === 'start'}
        offline={p.offline}
        err={err}
        tv={<TvCard code={st.code} />}
        settings={
          <>
            {me ? <Role me={me} send={send} /> : null}
            <CharadesSettingsForm
              value={value}
              cfg={cfg || FALLBACK}
              onChange={(x) => {
                // The server wants the full list for "all".
                const out: Record<string, unknown> = { ...x };
                if (x.cats && !x.cats.length && cfg) out.cats = cfg.cats.map((c) => c.id);
                run('settings', out);
              }}
            />
            <P muted small>{st.players.length < 2 ? 'Charades needs at least 2 players. Best with 4 to 10 in the same room.' : 'Everyone acts once a round. Big rooms have 8 actors a round.'}</P>
          </>
        }
      />
    );
  }

  // ------------------------------------------------------------------ results
  if (st.phase === 'end') {
    return (
      <View style={{ flex: 1, backgroundColor: C.bg }}>
        <ResultsHeader winners={st.winners || []} buddyOf={buddyOf} sub={st.round ? `Most points after ${st.round} round${st.round === 1 ? '' : 's'}` : ''} stopped={st.stopped} />
        <Screen
          footer={
            <>
              <Button kind="go" title="Play again, same players" busy={busy === 'again'} onPress={() => run('again')} />
              <Button small title="New room" onPress={p.onNewRoom} />
            </>
          }
        >
          {p.offline ? <Banner>Reconnecting…</Banner> : null}
          {err ? <Banner tone="bad">{err}</Banner> : null}
          {st.awards?.length ? (
            <Row>
              {st.awards.map((a) =>
                a.k === 'star' ? (
                  <Tag key={a.k} bg={C.goldTint} text={`🎭 Star performer: ${a.name} (${a.n} right guess${a.n === 1 ? '' : 'es'})`} />
                ) : (
                  <Tag key={a.k} bg={C.mintTint} text={`👀 Sharpest eye: ${a.name} (guessed ${a.n})`} />
                )
              )}
            </Row>
          ) : null}
          <SaveGames st={st} />
          <H2>Standings</H2>
          <PointsStandings players={st.players} winners={st.winners} myName={p.myName} buddyOf={buddyOf} />
          <TvCard code={st.code} compact />
        </Screen>
      </View>
    );
  }

  // ------------------------------------------------------------------ ready, show, srev, board
  const cur = st.cur;
  const status =
    st.phase === 'ready'
      ? `Turn ${cur ? cur.k + 1 : 1} of ${cur?.n ?? 1}`
      : st.phase === 'show'
        ? `${cur ? cur.got.length : 0} of ${Math.max(0, st.players.length - 1)} got it`
        : st.phase === 'srev'
          ? 'The answer is on the TV'
          : 'Scores on the TV';
  const nextTitle = st.phase === 'ready' ? `Skip ${cur?.actor ?? 'this turn'} →` : st.phase === 'show' ? 'Reveal it →' : 'Next →';
  return (
    <GameFrame
      round={st.round}
      rounds={st.rounds}
      clock={st.phase === 'ready' || st.phase === 'show' ? st : null}
      now={p.now}
      offline={p.offline}
      err={err}
      status={status}
      next={{ title: nextTitle, busy: busy === 'next', onPress: () => run('next') }}
      onEnd={confirmEnd}
    >
      {cur && st.phase !== 'board' ? <Turn key={cur.turn} st={st} cur={cur} me={me} send={send} /> : null}
      {st.phase === 'board' ? <P muted>Scores after round {st.round}. The next round starts in a moment.</P> : null}
      <View style={{ gap: 10 }}>
        <H2 style={{ fontSize: 22 }}>Scores</H2>
        <PointsStandings players={st.players} myName={p.myName} buddyOf={buddyOf} showGain={st.phase === 'srev' || st.phase === 'board'} max={8} />
      </View>
      <TvCard code={st.code} compact />
    </GameFrame>
  );
}

/** Playing too: act and guess, or only guess. */
function Role({ me, send }: { me: Me; send: Send }) {
  const [busy, setBusy] = useState(false);
  const pick = async (act: boolean) => {
    if (act === me.act || busy) return;
    setBusy(true);
    await send('role', { act });
    setBusy(false);
  };
  return (
    <View style={{ gap: 8 }}>
      <Text style={{ fontFamily: F.heavy, fontSize: 15, color: C.ink }}>Your part</Text>
      <Row style={{ gap: 8 }}>
        <Button small kind={me.act ? 'go' : undefined} title={me.act ? "✓ I'll act and guess" : "I'll act and guess"} disabled={busy} onPress={() => pick(true)} />
        <Button small kind={me.act ? undefined : 'go'} title={me.act ? "I'll just guess" : "✓ I'll just guess"} disabled={busy} onPress={() => pick(false)} />
      </Row>
      {me.act ? (
        <P muted small>Your secret prompt shows on this phone. Make sure the TV shows the room code, not a copy of this screen.</P>
      ) : null}
    </View>
  );
}

type Cur = NonNullable<CharadesState['cur']>;

/** One turn. Keyed by the turn number, so a half-typed guess never carries over to the next actor. */
function Turn({ st, cur, me, send }: { st: CharadesState; cur: Cur; me: Me | null; send: Send }) {
  // A host reply keeps the last "me" for a moment, so check the name too.
  const acting = !!me?.actor && cur.actor === me.name;
  const reveal = st.phase === 'srev';
  const feed = (st.feed || []).slice(-6).reverse();
  return (
    <View style={{ gap: 10 }}>
      <Row style={{ gap: 8 }}>
        <Tag text={`Turn ${cur.k + 1} of ${cur.n}`} bg={C.white} />
        {cur.cat ? <Tag text={cur.cat} bg={C.mintTint} /> : null}
      </Row>
      {acting && !reveal ? (
        <ActorCard st={st} cur={cur} swaps={me?.swaps ?? 0} send={send} />
      ) : st.phase === 'ready' ? (
        <Card style={{ alignItems: 'center', gap: 2 }}>
          <Text style={{ fontFamily: F.heavy, fontSize: 14, color: C.mist }}>Up next</Text>
          <Text style={{ fontFamily: F.display, fontSize: 32, lineHeight: 38, color: C.ink, textAlign: 'center' }}>{cur.actor}</Text>
          <P small muted>{me ? 'Get ready to type your guesses.' : 'Their secret prompt is on their phone.'}</P>
        </Card>
      ) : (
        <Card tint={reveal ? C.mintTint : C.white} style={{ alignItems: 'center', gap: 2, paddingVertical: 10 }}>
          <Text style={{ fontFamily: F.heavy, fontSize: 14, color: reveal ? C.right : C.mist }}>{reveal ? 'It was' : `Watch ${cur.actor}`}</Text>
          {cur.word ? (
            <Text style={{ fontFamily: F.display, fontSize: 28, lineHeight: 34, color: C.ink, textAlign: 'center' }}>{cur.word}</Text>
          ) : (
            <Mask mask={cur.mask || ''} />
          )}
          <Text style={{ fontFamily: F.bold, fontSize: 14, color: C.mist, textAlign: 'center' }}>
            {cur.got.length ? `Got it: ${cur.got.map((g) => g.n).join(', ')}` : reveal ? 'Nobody got it' : 'Nobody has it yet'}
          </Text>
        </Card>
      )}
      {st.phase === 'show' && me && !acting ? me.got ? <Banner tone="good">{`You got it! +${fmt(me.got)}. Shh, let the others guess.`}</Banner> : <GuessBox turn={cur.turn} send={send} /> : null}
      {reveal && acting ? cur.got.length ? <Banner tone="good">{`${cur.got.length} got your act! +${fmt(ACTOR_PTS * cur.got.length)}`}</Banner> : <Banner>Nobody got it this time.</Banner> : null}
      {reveal && cur.next ? <Banner>{me && cur.next === me.name ? 'Next up: you!' : `Next up: ${cur.next}`}</Banner> : null}
      {feed.length && !reveal ? (
        <View style={{ gap: 4 }}>
          {feed.map((f, i) => (
            <Text key={i} style={{ fontFamily: F.bold, fontSize: 14, color: 'ok' in f ? C.right : C.mist }}>
              {'ok' in f ? `✓ ${f.n} got it!` : `${f.n}: ${f.t}`}
            </Text>
          ))}
        </View>
      ) : null}
    </View>
  );
}

/** The host is up: their secret prompt, "I'm ready" and swaps before the clock starts. */
function ActorCard({ st, cur, swaps, send }: { st: CharadesState; cur: Cur; swaps: number; send: Send }) {
  const [busy, setBusy] = useState('');
  const ready = st.phase === 'ready';
  useEffect(() => {
    if (ready) Haptics.notificationAsync(Haptics.NotificationFeedbackType.Warning).catch(() => {});
  }, []);
  const tap = async (type: 'go' | 'swap') => {
    setBusy(type);
    await send(type, { turn: cur.turn });
    setBusy('');
  };
  return (
    <>
      <Card tint={C.goldTint} style={{ gap: 2 }}>
        <Text style={{ fontFamily: F.heavy, fontSize: 14, color: C.mist }}>{ready ? "You're up! Act this out" : 'Act it out!'}</Text>
        <Text style={{ fontFamily: F.display, fontSize: 34, lineHeight: 40, color: C.ink }}>{cur.word || '…'}</Text>
        <P small muted>Keep your phone hidden. No talking, no sounds, no pointing at things.</P>
      </Card>
      {ready ? (
        <>
          <Button kind="go" big title="I'm ready, start the clock" busy={busy === 'go'} disabled={!!busy} onPress={() => tap('go')} />
          {swaps > 0 ? <Button small title={`Give me a different one (${swaps} left)`} busy={busy === 'swap'} disabled={!!busy} onPress={() => tap('swap')} /> : null}
        </>
      ) : cur.got.length ? (
        <Banner tone="good">{`${cur.got.length} of ${st.players.length - 1} got it! +${fmt(ACTOR_PTS * cur.got.length)}`}</Banner>
      ) : null}
    </>
  );
}

function GuessBox({ turn, send }: { turn: number; send: Send }) {
  const [text, setText] = useState('');
  const [note, setNote] = useState('');
  const [sending, setSending] = useState(false);
  const guess = async () => {
    const t = text.trim();
    if (!t || sending) return;
    setSending(true);
    const r = await send('guess', { turn, text: t }, true);
    setSending(false);
    if (r.ok) {
      setText('');
      setNote('');
    } else if (r.code === 'close') {
      setNote(`“${t}” is so close! Keep trying.`);
      Haptics.notificationAsync(Haptics.NotificationFeedbackType.Warning).catch(() => {});
    } else {
      setNote(r.msg || '');
    }
  };
  return (
    <Card style={{ gap: 8 }}>
      <Field label="Your guess" value={text} onChangeText={setText} maxLength={40} autoCorrect={false} returnKeyType="send" onSubmitEditing={guess} blurOnSubmit={false} placeholder="What is it?" />
      {note ? <Text style={{ fontFamily: F.heavy, fontSize: 14, color: C.accent }}>{note}</Text> : null}
      <Button kind="go" title="Guess" busy={sending} disabled={!text.trim()} onPress={guess} />
    </Card>
  );
}
