import Constants, { ExecutionEnvironment } from 'expo-constants';
import * as SecureStore from 'expo-secure-store';
import { Platform } from 'react-native';
import { getFocusLockNative, type NativeFocusLockInterface } from '../../modules/focus-lock';
import type { EnforcementMode, LockPolicy } from '../types/api';
import { verifyOfflineCodeHmac } from './offlineCode';

const LOCK_STORAGE_KEY = 'focus_lock_active_state_v1';

export type LocalLockPhase = 'IDLE' | 'LOCKED';

export interface PersistedLockState {
  phase: LocalLockPhase;
  lockSessionId: number;
  lessonSessionId: number;
  policy: LockPolicy;
  signature: string;
  engagedAtWallMs: number;
  unlockAtWallMs: number;
  hardCapWallMs: number;
  serverOffsetMs: number;
  enforcementMode: EnforcementMode;
  simulatedInExpoGo: boolean;
}

export interface LockCapabilities {
  platform: 'IOS' | 'ANDROID';
  isExpoGo: boolean;
  nativeModuleAvailable: boolean;
  recommendedMode: EnforcementMode;
  reason: string;
}

/**
 * Native FocusLock moduli faqat custom dev-client / EAS Build'da mavjud.
 * Expo Go ichida native Screen Time / Device Owner mavjud emasligi halol qayd etiladi.
 */
function tryGetNativeModule(): NativeFocusLockInterface | null {
  try {
    return getFocusLockNative();
  } catch {
    return null;
  }
}

export function getLockCapabilities(): LockCapabilities {
  const platform: 'IOS' | 'ANDROID' = Platform.OS === 'ios' ? 'IOS' : 'ANDROID';
  const isExpoGo = Constants.executionEnvironment === ExecutionEnvironment.StoreClient;
  const nativeMod = tryGetNativeModule();

  if (nativeMod) {
    return {
      platform,
      isExpoGo: false,
      nativeModuleAvailable: true,
      recommendedMode: platform === 'IOS' ? 'IOS_SCREENTIME' : 'ANDROID_ACCESSIBILITY',
      reason: 'Bloklash moduli ulandi.',
    };
  }

  return {
    platform,
    isExpoGo,
    nativeModuleAvailable: false,
    recommendedMode: 'NONE',
    reason:
      platform === 'IOS'
        ? "Expo Go cheklovi: iOS Screen Time (FamilyControls / ManagedSettings) faqat custom build (EAS Build) da ishlaydi. Hozir ilova ichidagi Focus UI va taymer faol."
        : "Expo Go cheklovi: Android Device Owner / Accessibility faqat custom build (EAS Build) da ishlaydi. Hozir ilova ichidagi Focus UI va taymer faol.",
  };
}

export async function engageFocusLock(
  policy: LockPolicy,
  signature: string
): Promise<{ state: PersistedLockState; ok: boolean; error?: string }> {
  const caps = getLockCapabilities();
  const nowWall = Date.now();
  const serverOffsetMs = policy.issued_server_time_ms - nowWall;
  const unlockAtWallMs = nowWall + Math.max(0, policy.remaining_ms);
  const hardCapWallMs = nowWall + Math.max(policy.remaining_ms, policy.hard_cap_ms);

  const nativeMod = tryGetNativeModule();
  let enforcementMode: EnforcementMode = 'NONE';
  let simulatedInExpoGo = true;

  if (nativeMod?.engage) {
    try {
      const res = await nativeMod.engage(JSON.stringify(policy), signature);
      if (!res.ok) {
        return {
          ok: false,
          error: res.error ?? 'Telefonni bloklash yoqilmadi',
          state: {
            phase: 'IDLE',
            lockSessionId: policy.lock_session_id,
            lessonSessionId: policy.lesson_session_id,
            policy,
            signature,
            engagedAtWallMs: nowWall,
            unlockAtWallMs,
            hardCapWallMs,
            serverOffsetMs,
            enforcementMode: 'NONE',
            simulatedInExpoGo: false,
          },
        };
      }
      enforcementMode = res.enforcementMode;
      simulatedInExpoGo = false;
    } catch (e) {
      // Fail-safe: native xatolik bo'lsa qulflab qo'ymaymiz
      return {
        ok: false,
        error: e instanceof Error ? e.message : 'Bloklash moduli xatoligi',
        state: {
          phase: 'IDLE',
          lockSessionId: policy.lock_session_id,
          lessonSessionId: policy.lesson_session_id,
          policy,
          signature,
          engagedAtWallMs: nowWall,
          unlockAtWallMs,
          hardCapWallMs,
          serverOffsetMs,
          enforcementMode: 'NONE',
          simulatedInExpoGo: false,
        },
      };
    }
  }

  const state: PersistedLockState = {
    phase: 'LOCKED',
    lockSessionId: policy.lock_session_id,
    lessonSessionId: policy.lesson_session_id,
    policy,
    signature,
    engagedAtWallMs: nowWall,
    unlockAtWallMs,
    hardCapWallMs,
    serverOffsetMs,
    enforcementMode,
    simulatedInExpoGo,
  };

  await SecureStore.setItemAsync(LOCK_STORAGE_KEY, JSON.stringify(state));
  return { ok: true, state };
}

export async function disengageFocusLock(reason: string): Promise<void> {
  const nativeMod = tryGetNativeModule();
  if (nativeMod?.disengage) {
    try {
      await nativeMod.disengage(reason);
    } catch {
      // Fail-safe: storage baribir tozalanadi
    }
  }
  await SecureStore.deleteItemAsync(LOCK_STORAGE_KEY);
}

export async function restoreFocusLock(): Promise<{
  state: PersistedLockState | null;
  autoUnlockedReason: 'TIMER_FAILSAFE' | null;
}> {
  const raw = await SecureStore.getItemAsync(LOCK_STORAGE_KEY);
  if (!raw) {
    return { state: null, autoUnlockedReason: null };
  }
  try {
    const parsed = JSON.parse(raw) as PersistedLockState;
    const now = Date.now();
    if (now >= parsed.unlockAtWallMs || now >= parsed.hardCapWallMs) {
      await disengageFocusLock('TIMER_FAILSAFE');
      return { state: null, autoUnlockedReason: 'TIMER_FAILSAFE' };
    }
    return { state: parsed, autoUnlockedReason: null };
  } catch {
    await SecureStore.deleteItemAsync(LOCK_STORAGE_KEY);
    return { state: null, autoUnlockedReason: null };
  }
}

export function computeRemainingMs(state: PersistedLockState): number {
  const now = Date.now();
  const byUnlock = state.unlockAtWallMs - now;
  const byHardCap = state.hardCapWallMs - now;
  return Math.max(0, Math.min(byUnlock, byHardCap));
}

/** Server LockPolicy::verifyOfflineCode bilan bir xil 8 xonali HMAC-SHA256 tekshiruvi. */
export function verifyOfflineCodeLocal(state: PersistedLockState, inputCode: string): boolean {
  const serverNowMs = Date.now() + state.serverOffsetMs;
  return verifyOfflineCodeHmac(state.policy.offline_unlock_secret, inputCode, serverNowMs);
}
