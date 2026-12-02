'use client';
import Link from 'next/link';
import { Card, Empty, ErrorBox, PageTitle } from '@/components/ui';
import { useApi } from '@/lib/hooks';

export default function ParentHome() {
  const kids = useApi<{ id: string; fullName: string; relation: string }[]>('/parent/children');
  return (
    <>
      <PageTitle sub="Farzandingizni tanlang">Farzandlarim</PageTitle>
      <ErrorBox message={kids.error} />
      {kids.data?.length === 0 && <Card><Empty>Sizga farzand biriktirilmagan. Markaz administratoriga murojaat qiling.</Empty></Card>}
      <div className="grid gap-3 md:grid-cols-3">
        {kids.data?.map((k) => (
          <Link key={k.id} href={`/parent/children/${k.id}`}>
            <Card className="transition hover:ring-2 hover:ring-brand-500/30"><div className="text-lg font-semibold">{k.fullName}</div><div className="text-sm text-brand-600">Monitoring →</div></Card>
          </Link>
        ))}
      </div>
    </>
  );
}
