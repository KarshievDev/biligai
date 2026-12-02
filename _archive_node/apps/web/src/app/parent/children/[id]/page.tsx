'use client';
import { useState } from 'react';
import { Badge, Card, Empty, ErrorBox, PageTitle, Table, Td, attendanceBadge, lockBadge, modeBadge } from '@/components/ui';
import { fmtDate, fmtDateTime, fmtTime, useApi } from '@/lib/hooks';
import { useSocketEvents } from '@/lib/socket';

interface Status {
  inLesson: boolean; lessonGroup: string | null; lessonPlannedEndAt: string | null; online: boolean;
  lock: { status: string; lockedAt: string | null; plannedUnlockAt: string; enforcementMode: string } | null;
  device: { platform: string; enforcementMode: string; lastSeenAt: string | null } | null;
}
interface Att { summary: { percent: number | null; total: number }; rows: { id: string; status: string; source: string; markedAt: string; lesson: { plannedStartAt: string; group: { name: string } } }[] }
interface Grade { id: string; kind: string; score: string; maxScore: string; comment: string | null; gradedAt: string }
interface Hw { id: string; title: string; dueAt: string; submissions: { status: string; submittedAt: string }[] }
interface Contact { id: string; label: string; status: string }

const TABS = ['Davomat', 'Baholar', 'Uyga vazifa', 'Kontaktlar'] as const;

export default function ChildPage({ params }: { params: { id: string } }) {
  const id = params.id;
  const status = useApi<Status>(`/parent/children/${id}/status`, 15_000);
  const [tab, setTab] = useState<(typeof TABS)[number]>(TABS[0]);
  const att = useApi<Att>(tab === 'Davomat' ? `/parent/children/${id}/attendance` : null);
  const grades = useApi<Grade[]>(tab === 'Baholar' ? `/parent/children/${id}/grades` : null);
  const hws = useApi<Hw[]>(tab === 'Uyga vazifa' ? `/parent/children/${id}/homeworks` : null);
  const contacts = useApi<Contact[]>(tab === 'Kontaktlar' ? `/parent/children/${id}/contacts` : null);
  const kids = useApi<{ id: string; fullName: string }[]>('/parent/children');

  // Server event'lari: faqat shu farzandga tegishlilarini qayta yuklaymiz
  const mine = (p: { studentId?: string }) => !p?.studentId || p.studentId === id;
  useSocketEvents({
    'parent.child.locked': (p) => mine(p) && status.reload(),
    'parent.child.unlocked': (p) => mine(p) && status.reload(),
    'lesson.started': () => status.reload(),
    'lesson.ended': () => status.reload(),
    'attendance.updated': () => tab === 'Davomat' && att.reload(),
  });

  const s = status.data;
  const name = kids.data?.find((k) => k.id === id)?.fullName ?? 'Farzand';
  const full = s?.lock && (s.lock.enforcementMode.endsWith('OWNER') || s.lock.enforcementMode.endsWith('SINGLE_APP'));

  return (
    <>
      <PageTitle>{name}</PageTitle>
      <ErrorBox message={status.error} />
      <Card title="Hozirgi holat" className="mb-4">
        {!s ? <Empty>Yuklanmoqda…</Empty> : (
          <div className="grid gap-3 md:grid-cols-3">
            <div>
              <div className="text-xs text-slate-500">Dars</div>
              <div className="mt-1">{s.inLesson ? <Badge tone="green">Darsda: {s.lessonGroup}</Badge> : <Badge>Darsda emas</Badge>}</div>
              {s.inLesson && s.lessonPlannedEndAt && <div className="mt-1 text-xs text-slate-500">Tugashi: {fmtTime(s.lessonPlannedEndAt)}</div>}
            </div>
            <div>
              <div className="text-xs text-slate-500">Telefon</div>
              <div className="mt-1">{lockBadge(s.lock?.status ?? (s.inLesson ? null : 'UNLOCKED'))}</div>
              {s.lock && <div className="mt-1 text-xs text-slate-500">{full ? 'To\'liq bloklangan' : 'Qisman bloklangan — o\'quvchi bloklashni o\'chirishi mumkin'}</div>}
            </div>
            <div>
              <div className="text-xs text-slate-500">Qurilma</div>
              <div className="mt-1">{s.device ? modeBadge(s.device.enforcementMode) : <Badge tone="red">Ro'yxatdan o'tmagan</Badge>}</div>
              <div className="mt-1 text-xs text-slate-500">{s.online ? 'Onlayn' : 'Oflayn'}{s.device?.lastSeenAt ? ` · oxirgi faollik ${fmtDateTime(s.device.lastSeenAt)}` : ''}</div>
            </div>
          </div>
        )}
      </Card>

      <div className="mb-4 flex gap-1 border-b border-slate-200">
        {TABS.map((t) => <button key={t} onClick={() => setTab(t)} className={`px-3 py-2 text-sm ${tab === t ? 'border-b-2 border-brand-500 font-semibold text-brand-700' : 'text-slate-500'}`}>{t}</button>)}
      </div>

      {tab === 'Davomat' && (
        <Card title={`Davomat${att.data?.summary.percent != null ? ` — ${att.data.summary.percent}%` : ''}`}>
          <ErrorBox message={att.error} />
          {att.data?.rows.length === 0 ? <Empty>Ma'lumot yo'q</Empty> : (
            <Table head={['Sana', 'Guruh', 'Holat', 'Belgilangan vaqt', 'Manba']}>
              {att.data?.rows.map((r) => (
                <tr key={r.id}><Td>{fmtDate(r.lesson.plannedStartAt)}</Td><Td>{r.lesson.group.name}</Td><Td>{attendanceBadge(r.status)}</Td><Td>{fmtDateTime(r.markedAt)}</Td><Td>{r.source === 'QR' ? 'QR skaner' : r.source === 'MANUAL' ? 'O\'qituvchi' : 'Tizim'}</Td></tr>
              ))}
            </Table>
          )}
        </Card>
      )}
      {tab === 'Baholar' && (
        <Card title="Baholar">
          <ErrorBox message={grades.error} />
          {grades.data?.length === 0 ? <Empty>Baholar yo'q</Empty> : (
            <Table head={['Sana', 'Turi', 'Ball', 'Izoh']}>
              {grades.data?.map((g) => <tr key={g.id}><Td>{fmtDate(g.gradedAt)}</Td><Td>{g.kind}</Td><Td className="font-medium">{g.score}/{g.maxScore}</Td><Td>{g.comment ?? '—'}</Td></tr>)}
            </Table>
          )}
        </Card>
      )}
      {tab === 'Uyga vazifa' && (
        <Card title="Uyga vazifalar">
          <ErrorBox message={hws.error} />
          {hws.data?.length === 0 ? <Empty>Vazifalar yo'q</Empty> : (
            <Table head={['Vazifa', 'Muddat', 'Holat']}>
              {hws.data?.map((h) => {
                const sub = h.submissions[0];
                const overdue = !sub && new Date(h.dueAt) < new Date();
                return <tr key={h.id}><Td>{h.title}</Td><Td>{fmtDateTime(h.dueAt)}</Td><Td>{sub ? <Badge tone={sub.status === 'LATE' ? 'amber' : 'green'}>{sub.status === 'LATE' ? 'Kechikib topshirdi' : 'Topshirdi'}</Badge> : overdue ? <Badge tone="red">Bajarilmadi</Badge> : <Badge>Kutilmoqda</Badge>}</Td></tr>;
              })}
            </Table>
          )}
        </Card>
      )}
      {tab === 'Kontaktlar' && (
        <Card title="Dars paytida ruxsat etilgan kontaktlar">
          <p className="mb-2 text-xs text-slate-500">Raqamlar xavfsizlik uchun yashirilgan. Yangi so'rovlarni "Kontakt so'rovlari" bo'limida tasdiqlang.</p>
          {contacts.data?.length === 0 ? <Empty>Kontaktlar yo'q</Empty> : (
            <ul className="divide-y divide-slate-100 text-sm">{contacts.data?.map((c) => <li key={c.id} className="flex justify-between py-2"><span>{c.label}</span><Badge tone={c.status === 'APPROVED' ? 'green' : c.status === 'PENDING_PARENT' ? 'amber' : 'red'}>{c.status === 'APPROVED' ? 'Tasdiqlangan' : c.status === 'PENDING_PARENT' ? 'Kutilmoqda' : 'Rad etilgan'}</Badge></li>)}</ul>
          )}
        </Card>
      )}
    </>
  );
}
