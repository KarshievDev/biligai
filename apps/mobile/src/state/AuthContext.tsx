import Constants from 'expo-constants';
import * as Device from 'expo-device';
import * as SecureStore from 'expo-secure-store';
import React, { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react';
import { Platform } from 'react-native';
import { api, type ApiConfig, type ChooseAccountResponse } from '../api/client';
import { learningApi, type RegisterPayload } from '../api/learning';
import { resetDemoState } from '../api/demoStore';
import {
  disengageFocusLock,
  engageFocusLock,
  getLockCapabilities,
  restoreFocusLock,
  type PersistedLockState,
} from '../lock/FocusLockAdapter';
import type { LockPolicy, Role, User } from '../types/api';

const KEY_SESSION = 'focus_srm_session_v1';
const KEY_DEVICE_UID = 'focus_srm_device_uid_v1';
const KEY_API_URL = 'focus_srm_api_url_v1';
const KEY_OWNER_SESSION = 'focus_srm_owner_session_v1'; // Darsxonam: markaz hisobiga o'tishdan oldingi (mustaqil) hisob

const DEFAULT_API_URL = process.env.EXPO_PUBLIC_API_URL ?? '';

interface StoredSession {
  token: string;
  user: User;
  demoMode: boolean;
}

interface AuthContextValue {
  ready: boolean;
  user: User | null;
  token: string | null;
  demoMode: boolean;
  apiBaseUrl: string;
  deviceId: number;
  apiConfig: ApiConfig;
  activeLock: PersistedLockState | null;
  setApiBaseUrl: (url: string) => Promise<void>;
  signIn: (phone: string, password: string, userId?: number) => Promise<void>;
  signInDemo: (role: Role) => Promise<void>;
  /** Ro'yxatdan o'tish. O'qituvchi arizasi bo'lsa `pending: true` (kirish admin tasdiqlagach). */
  register: (payload: RegisterPayload) => Promise<{ pending: boolean; message?: string }>;
  /** Darsxonam: ulangan markaz hisobiga o'tish va qaytish. */
  linkedFrom: User | null;
  enterLinked: (userId: number) => Promise<void>;
  leaveLinked: () => Promise<void>;
  signOut: () => Promise<void>;
  activateLock: (policy: LockPolicy, signature: string) => Promise<void>;
  releaseLock: (reason: 'TIMER_FAILSAFE' | 'OFFLINE_CODE' | 'DEVICE_ERROR' | 'SERVER_UNLOCK') => Promise<void>;
}

const AuthContext = createContext<AuthContextValue | null>(null);

/** Telefon bir nechta hisobga mos: foydalanuvchi markaz/rolni tanlashi kerak. */
export class ChooseAccountError extends Error {
  accounts: ChooseAccountResponse['accounts'];

  constructor(accounts: ChooseAccountResponse['accounts']) {
    super('Hisobni tanlang');
    this.accounts = accounts;
  }
}

async function getOrCreateDeviceUid(): Promise<string> {
  const existing = await SecureStore.getItemAsync(KEY_DEVICE_UID);
  if (existing) return existing;
  const generated = `${Platform.OS}-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 10)}`;
  await SecureStore.setItemAsync(KEY_DEVICE_UID, generated);
  return generated;
}

export function AuthProvider({ children }: { children: React.ReactNode }) {
  const [ready, setReady] = useState(false);
  const [user, setUser] = useState<User | null>(null);
  const [token, setToken] = useState<string | null>(null);
  const [demoMode, setDemoMode] = useState(false);
  const [apiBaseUrl, setApiBaseUrlState] = useState(DEFAULT_API_URL);
  const [deviceId, setDeviceId] = useState(1);
  const [activeLock, setActiveLock] = useState<PersistedLockState | null>(null);
  const [owner, setOwner] = useState<StoredSession | null>(null);

  const registerDeviceFor = useCallback(async (cfg: ApiConfig) => {
    const uid = await getOrCreateDeviceUid();
    const caps = getLockCapabilities();
    try {
      const dev = await api.registerDevice(cfg, {
        platform: caps.platform,
        deviceUid: uid,
        model: Device.modelName ?? Device.deviceName ?? null,
        osVersion: Device.osVersion ?? null,
        appVersion: Constants.expoConfig?.version ?? '1.0.0',
        enforcementMode: caps.recommendedMode,
        capabilities: {
          isExpoGo: caps.isExpoGo,
          nativeModuleAvailable: caps.nativeModuleAvailable,
        },
      });
      setDeviceId(dev.id);
    } catch {
      // Qurilma ro'yxatdan o'tmasa ham UI ishlashda davom etadi
    }
  }, []);

  useEffect(() => {
    let mounted = true;
    (async () => {
      try {
        const [savedUrl, savedSession, lockResult, savedOwner] = await Promise.all([
          SecureStore.getItemAsync(KEY_API_URL),
          SecureStore.getItemAsync(KEY_SESSION),
          restoreFocusLock(),
          SecureStore.getItemAsync(KEY_OWNER_SESSION),
        ]);
        if (!mounted) return;
        if (savedOwner && savedSession) {
          setOwner(JSON.parse(savedOwner) as StoredSession);
        }

        const baseUrl = savedUrl ?? DEFAULT_API_URL;
        setApiBaseUrlState(baseUrl);
        setActiveLock(lockResult.state);

        if (savedSession) {
          const parsed = JSON.parse(savedSession) as StoredSession;
          setToken(parsed.token);
          setUser(parsed.user);
          setDemoMode(parsed.demoMode);
          if (parsed.demoMode && parsed.user.role !== 'LEARNER') {
            resetDemoState(parsed.user.role);
          }
          await registerDeviceFor({ baseUrl, token: parsed.token, demoMode: parsed.demoMode });
        }
      } finally {
        if (mounted) setReady(true);
      }
    })();
    return () => {
      mounted = false;
    };
  }, [registerDeviceFor]);

  const setApiBaseUrl = useCallback(async (url: string) => {
    const clean = url.trim();
    setApiBaseUrlState(clean);
    await SecureStore.setItemAsync(KEY_API_URL, clean);
  }, []);

  const signIn = useCallback(
    async (phone: string, password: string, userId?: number) => {
      const deviceName = Device.modelName ?? `${Platform.OS}-expo`;
      const res = await api.login({ baseUrl: apiBaseUrl, token: null, demoMode: false }, phone, password, deviceName, userId);
      if ('chooseAccount' in res) {
        throw new ChooseAccountError(res.accounts);
      }
      const next: StoredSession = { token: res.token, user: res.user, demoMode: false };
      await SecureStore.setItemAsync(KEY_SESSION, JSON.stringify(next));
      setToken(res.token);
      setUser(res.user);
      setDemoMode(false);
      await registerDeviceFor({ baseUrl: apiBaseUrl, token: res.token, demoMode: false });
    },
    [apiBaseUrl, registerDeviceFor]
  );

  const register = useCallback(
    async (payload: RegisterPayload) => {
      const deviceName = Device.modelName ?? `${Platform.OS}-expo`;
      const cfg = { baseUrl: apiBaseUrl, token: null, demoMode: false };
      const res = await learningApi.register(cfg, payload, deviceName);
      if (res.pending) {
        return { pending: true, message: res.message };
      }
      const next: StoredSession = { token: res.token, user: res.user, demoMode: false };
      await SecureStore.setItemAsync(KEY_SESSION, JSON.stringify(next));
      setToken(res.token);
      setUser(res.user);
      setDemoMode(false);
      await registerDeviceFor({ baseUrl: apiBaseUrl, token: res.token, demoMode: false });
      return { pending: false };
    },
    [apiBaseUrl, registerDeviceFor]
  );

  const enterLinked = useCallback(
    async (userId: number) => {
      if (!token || !user) return;
      const deviceName = Device.modelName ?? `${Platform.OS}-expo`;
      const res = await learningApi.centerToken({ baseUrl: apiBaseUrl, token, demoMode: false }, userId, deviceName);
      const ownerSession: StoredSession = { token, user, demoMode: false };
      const next: StoredSession = { token: res.token, user: res.user, demoMode: false };
      // Avval egasi sessiyasi saqlanadi — ilova yopilsa ham "Darsxonamga qaytish" ishlaydi
      await SecureStore.setItemAsync(KEY_OWNER_SESSION, JSON.stringify(ownerSession));
      await SecureStore.setItemAsync(KEY_SESSION, JSON.stringify(next));
      setOwner(ownerSession);
      setToken(res.token);
      setUser(res.user);
      await registerDeviceFor({ baseUrl: apiBaseUrl, token: res.token, demoMode: false });
    },
    [apiBaseUrl, registerDeviceFor, token, user]
  );

  const leaveLinked = useCallback(async () => {
    if (!owner) return;
    try {
      if (token) await api.logout({ baseUrl: apiBaseUrl, token, demoMode: false });
    } catch {
      // tarmoq xatosi qaytishga to'sqinlik qilmasin
    }
    await disengageFocusLock('LOGOUT');
    await SecureStore.setItemAsync(KEY_SESSION, JSON.stringify(owner));
    await SecureStore.deleteItemAsync(KEY_OWNER_SESSION);
    setActiveLock(null);
    setToken(owner.token);
    setUser(owner.user);
    setOwner(null);
  }, [apiBaseUrl, owner, token]);

  const signInDemo = useCallback(
    async (role: Role) => {
      const demoUser = resetDemoState(role);
      const next: StoredSession = { token: `demo-${role.toLowerCase()}`, user: demoUser, demoMode: true };
      await SecureStore.setItemAsync(KEY_SESSION, JSON.stringify(next));
      setToken(next.token);
      setUser(demoUser);
      setDemoMode(true);
      await registerDeviceFor({ baseUrl: apiBaseUrl, token: next.token, demoMode: true });
    },
    [apiBaseUrl, registerDeviceFor]
  );

  const apiConfig = useMemo<ApiConfig>(
    () => ({ baseUrl: apiBaseUrl, token, demoMode }),
    [apiBaseUrl, token, demoMode]
  );

  const signOut = useCallback(async () => {
    try {
      if (token && !demoMode) {
        await api.logout({ baseUrl: apiBaseUrl, token, demoMode: false });
      }
    } catch {
      // Logout tarmoq xatosi chiqishga to'sqinlik qilmasin
    }
    await disengageFocusLock('LOGOUT');
    await SecureStore.deleteItemAsync(KEY_SESSION);
    await SecureStore.deleteItemAsync(KEY_OWNER_SESSION);
    setActiveLock(null);
    setOwner(null);
    setToken(null);
    setUser(null);
    setDemoMode(false);
  }, [apiBaseUrl, demoMode, token]);

  const activateLock = useCallback(
    async (policy: LockPolicy, signature: string) => {
      const result = await engageFocusLock(policy, signature);
      await api.lockAck(apiConfig, policy.lock_session_id, result.state.enforcementMode, result.ok, result.error);
      if (result.ok) {
        setActiveLock(result.state);
      } else {
        throw new Error(result.error ?? 'Bloklashni yoqishda xatolik');
      }
    },
    [apiConfig]
  );

  const releaseLock = useCallback(
    async (reason: 'TIMER_FAILSAFE' | 'OFFLINE_CODE' | 'DEVICE_ERROR' | 'SERVER_UNLOCK') => {
      const lockId = activeLock?.lockSessionId;
      await disengageFocusLock(reason);
      setActiveLock(null);
      if (lockId && reason !== 'SERVER_UNLOCK') {
        try {
          await api.unlockReport(apiConfig, lockId, reason);
        } catch {
          // Oflayn holatda keyinroq sinxronlanadi
        }
      }
    },
    [activeLock?.lockSessionId, apiConfig]
  );

  const value = useMemo<AuthContextValue>(
    () => ({
      ready,
      user,
      token,
      demoMode,
      apiBaseUrl,
      deviceId,
      apiConfig,
      activeLock,
      setApiBaseUrl,
      signIn,
      signInDemo,
      register,
      linkedFrom: owner?.user ?? null,
      enterLinked,
      leaveLinked,
      signOut,
      activateLock,
      releaseLock,
    }),
    [
      register,
      owner,
      enterLinked,
      leaveLinked,
      ready,
      user,
      token,
      demoMode,
      apiBaseUrl,
      deviceId,
      apiConfig,
      activeLock,
      setApiBaseUrl,
      signIn,
      signInDemo,
      signOut,
      activateLock,
      releaseLock,
    ]
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth(): AuthContextValue {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error('useAuth must be used inside AuthProvider');
  return ctx;
}
