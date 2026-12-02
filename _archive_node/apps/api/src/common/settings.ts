export interface CenterSettings {
  lateAfterMin: number;
  lessonStartWindowMin: number;
  lockHardCapMin: number;
  lockGraceMin: number;
  maxWhitelistContacts: number;
  photoRetentionDays: number;
}

export const DEFAULT_SETTINGS: CenterSettings = {
  lateAfterMin: 10,
  lessonStartWindowMin: 15,
  lockHardCapMin: 240,
  lockGraceMin: 15,
  maxWhitelistContacts: 10,
  photoRetentionDays: 90,
};

export function readSettings(raw: unknown): CenterSettings {
  const o = (raw && typeof raw === 'object' ? raw : {}) as Partial<CenterSettings>;
  return { ...DEFAULT_SETTINGS, ...o };
}

/** Davlat favqulodda raqamlari: har doim ruxsat. */
export const EMERGENCY_NUMBERS = ['101', '102', '103', '112'] as const;
