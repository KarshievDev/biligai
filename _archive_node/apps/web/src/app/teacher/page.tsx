'use client';
import Link from 'next/link';
import { Badge, Card, Empty, ErrorBox, PageTitle } from '@/components/ui';
import { fmtTime, useApi } from '@/lib/hooks';

interface L {
  id: string; plannedStartAt: string; plannedEndAt: string; status: string;
  group: { id: string; name: string }; session: { id: string; status: string } | null;
}

export default function TeacherHome() {
  const lessons = useApi<L[]>('/teacher/lessons', 30_000);
  return (
    <>
      <PageTitle sub={new Date().toLocaleDateString('uz-UZ', { weekday: 'long', day: 'numeric', month: 'long' })}>Bugungi darslar</PageTitle>
      <ErrorBox message={lessons.error} />
      {lessons.data?.length === 0 && <Card><Empty>Bugun darslar yo'q</Empty></Card>}
      <div className="grid gap-3 md:grid-cols-2">
        {lessons.data?.map((l) => (
          <Card key={l.id}>
            <div className="flex items-start justify-between">
              <div>
                <div className="text-lg font-semibold">{l.group.name}</div>
                <div className="text-sm text-slate-500">{fmtTime(l.plannedStartAt)} – {fmtTime(l.plannedEndAt)}</div>
              </div>
              <Badge tone={l.status === 'LIVE' ? 'green' : l.status === 'ENDED' ? 'slate' : 'blue'}>
                {l.status === 'LIVE' ? 'Jarayonda' : l.status === 'ENDED' ? 'Yakunlangan' : l.status === 'CANCELLED' ? 'Bekor' : 'Rejalashtirilgan'}
              </Badge>
            </div>
            <div className="mt-3">
              {l.status === 'SCHEDULED' && <Link className="inline-block rounded-lg bg-brand-500 px-3.5 py-2 text-sm font-medium text-white hover:bg-brand-600" href={`/teacher/lessons/${l.id}/start`}>Darsni boshlash</Link>}
              {l.status === 'LIVE' && l.session && <Link className="inline-block rounded-lg bg-emerald-600 px-3.5 py-2 text-sm font-medium text-white" href={`/teacher/sessions/${l.session.id}`}>Jonli monitor</Link>}
              {l.status === 'ENDED' && l.session && <Link className="text-sm text-brand-600 underline" href={`/teacher/sessions/${l.session.id}`}>Natijalarni ko'rish</Link>}
            </div>
          </Card>
        ))}
      </div>
    </>
  );
}
