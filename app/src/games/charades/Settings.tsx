// Charades settings: rounds, seconds to act, categories. Used before making a room and in the lobby.
import { View } from 'react-native';
import type { CharadesConfig } from '../../lib/api';
import { CatPicker, Stepper } from '../../ui/Settings';

export type CharadesSettings = { rounds: number; secs: number; cats: string[] }; // cats empty = all.

export const CHARADES_DEFAULTS: CharadesSettings = { rounds: 2, secs: 60, cats: [] };

export function CharadesSettingsForm({ value, onChange, cfg }: { value: CharadesSettings; onChange: (next: Partial<CharadesSettings>) => void; cfg: CharadesConfig }) {
  const rounds = cfg.rounds.length ? cfg.rounds : [1, 2, 3, 4, 5];
  const secs = cfg.secs.length ? cfg.secs : [45, 60, 90];
  return (
    <View style={{ gap: 18 }}>
      <View style={{ flexDirection: 'row', gap: 12 }}>
        <Stepper label="Rounds" values={rounds} value={rounds.includes(value.rounds) ? value.rounds : rounds[0]} show={String} say={(n) => `${n} round${n === 1 ? '' : 's'}, everyone acts each round`} onChange={(r) => onChange({ rounds: r })} />
        <Stepper label="Seconds to act" values={secs} value={secs.includes(value.secs) ? value.secs : secs[Math.min(1, secs.length - 1)]} show={String} say={(n) => `${n} seconds`} onChange={(s) => onChange({ secs: s })} />
      </View>
      {cfg.cats.length > 1 ? <CatPicker all={cfg.cats} value={value.cats} onChange={(cats) => onChange({ cats })} /> : null}
    </View>
  );
}
