'use client';
import Link from 'next/link';
import { usePathname, useRouter } from 'next/navigation';
import { useEffect } from 'react';
import { homeFor, useAuth } from '@/lib/auth';
import { Button } from './ui';

const NAV: Record<string, { href: string; label: string }[]> = {
  ADMIN: [
    { href: '/admin', label: 'Bosh sahifa' },
    { href: '/admin/users', label: 'Foydalanuvchilar' },
    { href: '/admin/groups', label: 'Guruhlar' },
    { href: '/admin/catalog', label: 'Fanlar va xonalar' },
    { href: '/admin/exams', label: 'Imtihonlar' },
    { href: '/admin/devices', label: 'Qurilmalar' },
  ],
  TEACHER: [
    { href: '/teacher', label: 'Bugungi darslar' },
    { href: '/teacher/groups', label: 'Guruhlarim' },
  ],
  PARENT: [
    { href: '/parent', label: 'Farzandlarim' },
    { href: '/parent/requests', label: 'Kontakt so\'rovlari' },
  ],
};

export function Shell({ children, role }: { children: React.ReactNode; role: 'ADMIN' | 'TEACHER' | 'PARENT' }) {
  const { me, loading, signOut } = useAuth();
  const router = useRouter();
  const path = usePathname();

  useEffect(() => {
    if (loading) return;
    if (!me) router.replace('/login');
    else if (me.role !== role) router.replace(homeFor(me.role));
  }, [me, loading, role, router]);

  if (loading || !me || me.role !== role) return <div className="p-8 text-sm text-slate-500">Yuklanmoqda…</div>;

  return (
    <div className="min-h-screen md:flex">
      <aside className="border-b border-slate-200 bg-white md:min-h-screen md:w-60 md:border-b-0 md:border-r">
        <div className="flex items-center justify-between px-4 py-3 md:block">
          <div className="text-lg font-bold text-brand-600">Focus SRM</div>
          <div className="text-xs text-slate-500 md:mt-1">{me.fullName}</div>
        </div>
        <nav className="flex gap-1 overflow-x-auto px-2 pb-2 md:flex-col md:px-3">
          {NAV[role].map((n) => {
            const active = n.href === path || (n.href.split('/').length > 2 && path.startsWith(n.href));
            return (
              <Link key={n.href} href={n.href} className={`whitespace-nowrap rounded-lg px-3 py-2 text-sm ${active ? 'bg-brand-50 font-semibold text-brand-700' : 'text-slate-600 hover:bg-slate-100'}`}>
                {n.label}
              </Link>
            );
          })}
        </nav>
        <div className="hidden px-3 py-3 md:block">
          <Button variant="ghost" className="w-full" onClick={async () => { await signOut(); router.replace('/login'); }}>Chiqish</Button>
        </div>
      </aside>
      <main className="mx-auto w-full max-w-6xl flex-1 p-4 md:p-8">{children}</main>
    </div>
  );
}
