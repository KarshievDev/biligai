'use client';
import Link from 'next/link';
import { Card, Empty, ErrorBox, PageTitle } from '@/components/ui';
import { useApi } from '@/lib/hooks';

export default function TeacherGroups() {
  const groups = useApi<{ id: string; name: string; subject: { name: string }; _count: { students: number } }[]>('/teacher/groups');
  return (
    <>
      <PageTitle>Guruhlarim</PageTitle>
      <ErrorBox message={groups.error} />
      {groups.data?.length === 0 && <Card><Empty>Sizga guruh biriktirilmagan</Empty></Card>}
      <div className="grid gap-3 md:grid-cols-3">
        {groups.data?.map((g) => (
          <Link key={g.id} href={`/teacher/groups/${g.id}`}>
            <Card className="transition hover:ring-2 hover:ring-brand-500/30">
              <div className="font-semibold">{g.name}</div>
              <div className="text-sm text-slate-500">{g.subject.name} · {g._count.students} o'quvchi</div>
            </Card>
          </Link>
        ))}
      </div>
    </>
  );
}
