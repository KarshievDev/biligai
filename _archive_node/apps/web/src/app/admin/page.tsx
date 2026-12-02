'use client';
import Link from 'next/link';
import { Card, PageTitle } from '@/components/ui';
import { useApi } from '@/lib/hooks';

interface U { id: string; role: string }

export default function AdminHome() {
  const users = useApi<U[]>('/admin/users');
  const groups = useApi<unknown[]>('/admin/groups');
  const count = (r: string) => users.data?.filter((u) => u.role === r).length ?? '…';
  const tiles = [
    { label: 'O\'qituvchilar', value: count('TEACHER'), href: '/admin/users?role=TEACHER' },
    { label: 'O\'quvchilar', value: count('STUDENT'), href: '/admin/users?role=STUDENT' },
    { label: 'Ota-onalar', value: count('PARENT'), href: '/admin/users?role=PARENT' },
    { label: 'Guruhlar', value: groups.data?.length ?? '…', href: '/admin/groups' },
  ];
  return (
    <>
      <PageTitle sub="O'quv markazi boshqaruvi">Bosh sahifa</PageTitle>
      <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
        {tiles.map((t) => (
          <Link key={t.label} href={t.href}>
            <Card className="transition hover:ring-2 hover:ring-brand-500/30">
              <div className="text-3xl font-bold">{t.value}</div>
              <div className="text-sm text-slate-500">{t.label}</div>
            </Card>
          </Link>
        ))}
      </div>
      <Card title="Boshlash tartibi" className="mt-5">
        <ol className="list-decimal space-y-1 pl-5 text-sm text-slate-600">
          <li><Link className="text-brand-600 underline" href="/admin/catalog">Fan va xonalarni</Link> qo'shing.</li>
          <li><Link className="text-brand-600 underline" href="/admin/users">O'qituvchi, o'quvchi va ota-onalarni</Link> ro'yxatdan o'tkazing, ota-onani farzandga bog'lang.</li>
          <li><Link className="text-brand-600 underline" href="/admin/groups">Guruh</Link> yarating, o'quvchilarni biriktiring, jadval slotlarini qo'shib darslarni generatsiya qiling.</li>
        </ol>
      </Card>
    </>
  );
}
