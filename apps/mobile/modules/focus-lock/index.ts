import Constants, { ExecutionEnvironment } from 'expo-constants';
import { requireOptionalNativeModule } from 'expo-modules-core';

export interface NativeLockEngageResult {
  ok: boolean;
  enforcementMode:
    | 'ANDROID_DEVICE_OWNER'
    | 'ANDROID_ACCESSIBILITY'
    | 'IOS_MDM_SINGLE_APP'
    | 'IOS_SCREENTIME'
    | 'NONE';
  error?: string;
}

export interface NativeFocusLockInterface {
  prepare(): Promise<{ enforcementMode: string; capabilities: Record<string, unknown> }>;
  engage(policyJson: string, signature: string): Promise<NativeLockEngageResult>;
  disengage(reason: string): Promise<{ ok: boolean }>;
  getState(): Promise<{ phase: 'IDLE' | 'LOCKED'; remainingMs: number }>;
  syncTime(serverMs: number): Promise<void>;
}

export function getFocusLockNative(): NativeFocusLockInterface | null {
  if (Constants.executionEnvironment === ExecutionEnvironment.StoreClient) {
    return null;
  }
  return requireOptionalNativeModule<NativeFocusLockInterface>('FocusLock');
}
