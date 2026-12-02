'use client';
import { useRouter } from 'next/navigation';
import { useEffect } from 'react';
import { homeFor, useAuth } from '@/lib/auth';

export default function Home() {
  const { me, loading } = useAuth();
  const router = useRouter();
  useEffect(() => {
    if (loading) return;
    router.replace(me ? homeFor(me.role) : '/login');
  }, [me, loading, router]);
  return <div className="p-8 text-sm text-slate-500">Yuklanmoqda…</div>;
}
