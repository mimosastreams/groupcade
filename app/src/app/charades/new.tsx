// New Charades room: rounds, seconds to act, categories.
import { CharadesSettingsForm, CHARADES_DEFAULTS, type CharadesSettings } from '../../games/charades/Settings';
import { NewRoomScreen } from '../../games/shared/NewRoom';
import type { CharadesConfig } from '../../lib/api';
import { useTheme } from '../../ui/theme';

export default function NewCharades() {
  useTheme();
  return (
    <NewRoomScreen<CharadesSettings, CharadesConfig>
      slug="charades"
      title="Charades"
      defaults={CHARADES_DEFAULTS}
      intro="One player acts out a secret prompt, no talking. Everyone else races to guess it."
      clean={(s, cfg) => {
        // Drop categories this site no longer has. None left means all of them.
        const known = cfg.cats.map((c) => c.id);
        const cats = s.cats.filter((c) => known.includes(c));
        return { rounds: s.rounds, secs: s.secs, cats: cats.length ? cats : (undefined as unknown as string[]) };
      }}
      form={(value, onChange, cfg) => <CharadesSettingsForm value={value} onChange={onChange} cfg={cfg} />}
    />
  );
}
