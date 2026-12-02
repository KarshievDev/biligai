'use client';
import { useEffect, useRef } from 'react';
import { io, Socket } from 'socket.io-client';
import { tokenStore, WS_ORIGIN } from './api';

let socket: Socket | null = null;

export function getSocket(): Socket {
  if (!socket) {
    socket = io(`${WS_ORIGIN}/rt`, {
      transports: ['websocket', 'polling'],
      // har ulanishda yangi token (access token 15 daqiqa yashaydi)
      auth: (cb) => cb({ token: tokenStore.get()?.accessToken ?? '' }),
      reconnectionDelayMax: 10_000,
    });
  }
  return socket;
}

export function disconnectSocket() {
  socket?.disconnect();
  socket = null;
}

/** Event'larga obuna bo'ladi; handler har renderda yangilanishi mumkin. */
export function useSocketEvents(handlers: Record<string, (payload: any) => void>, onConnect?: (s: Socket) => void) {
  const ref = useRef(handlers);
  ref.current = handlers;
  const connectRef = useRef(onConnect);
  connectRef.current = onConnect;
  useEffect(() => {
    const s = getSocket();
    const names = Object.keys(handlers);
    const fns = names.map((n) => {
      const f = (p: unknown) => ref.current[n]?.(p);
      s.on(n, f);
      return f;
    });
    const c = () => connectRef.current?.(s);
    s.on('connect', c);
    if (s.connected) c();
    const ping = setInterval(() => s.emit('presence.ping'), 45_000);
    return () => {
      names.forEach((n, i) => s.off(n, fns[i]));
      s.off('connect', c);
      clearInterval(ping);
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);
}
