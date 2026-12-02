'use client';
import { useRouter } from 'next/navigation';
import { FormEvent, useState } from 'react';
import { Button, ErrorBox, Field, Input } from '@/components/ui';
import { homeFor, useAuth } from '@/lib/auth';
import { errMsg } from '@/lib/hooks';

export default function LoginPage() {
  const { signIn } = useAuth();
  const router = useRouter();
  const [phone, setPhone] = useState('');
  const [password, setPassword] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  async function submit(e: FormEvent) {
    e.preventDefault();
    setBusy(true);
    setError(null);
    try {
      const u = await signIn(phone, password);
      router.replace(homeFor(u.role));
    } catch (err) {
      setError(errMsg(err));
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="flex min-h-screen items-center justify-center p-4">
      <form onSubmit={submit} className="w-full max-w-sm space-y-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <div>
          <h1 className="text-xl font-bold text-brand-600">Focus SRM</h1>
          <p className="text-sm text-slate-500">Hisobingizga kiring</p>
        </div>
        <ErrorBox message={error} />
        <Field label="Telefon raqam"><Input value={phone} onChange={(e) => setPhone(e.target.value)} placeholder="+998 90 123 45 67" autoComplete="username" inputMode="tel" required /></Field>
        <Field label="Parol"><Input type="password" value={password} onChange={(e) => setPassword(e.target.value)} autoComplete="current-password" required minLength={6} /></Field>
        <Button className="w-full" disabled={busy}>{busy ? 'Kirilmoqda…' : 'Kirish'}</Button>
        <p className="text-xs text-slate-400">O'quvchilar uchun mobil ilova mavjud; veb-panel admin, o'qituvchi va ota-onalar uchun.</p>
      </form>
    </div>
  );
}
