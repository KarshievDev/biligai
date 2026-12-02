'use client';
import { FormEvent, useState } from 'react';
import { Badge, Button, Card, Empty, ErrorBox, Field, Input, PageTitle, Select, Table, Td, Textarea } from '@/components/ui';
import { api } from '@/lib/api';
import { errMsg, fmtDateTime, useApi } from '@/lib/hooks';

interface Detail {
  group: { id: string; name: string; subject: { name: string }; students: { studentId: string; student: { fullName: string; phone: string } }[] };
  stats: { avgScore: string | null; attendance: { status: string; _count: number }[] };
}
interface Topic { id: string; orderNo: number; title: string; status: string; description: string | null }
interface Grade { id: string; studentId: string; kind: string; score: string; maxScore: string; comment: string | null; gradedAt: string }
interface Hw { id: string; title: string; dueAt: string; kind: string; _count: { submissions: number } }
interface Sub { id: string; studentId: string; text: string | null; status: string; submittedAt: string }

const TABS = ['O\'quvchilar', 'Ish reja', 'Baholar', 'Uyga vazifa'] as const;

export default function TeacherGroupPage({ params }: { params: { id: string } }) {
  const id = params.id;
  const detail = useApi<Detail>(`/teacher/groups/${id}`);
  const [tab, setTab] = useState<(typeof TABS)[number]>(TABS[0]);
  const name = (sid: string) => detail.data?.group.students.find((s) => s.studentId === sid)?.student.fullName ?? sid.slice(0, 6);
  const att = detail.data?.stats.attendance ?? [];
  const attTotal = att.reduce((a, r) => a + r._count, 0);
  const attOk = att.filter((r) => r.status !== 'ABSENT').reduce((a, r) => a + r._count, 0);

  return (
    <>
      <PageTitle sub={detail.data?.group.subject.name}>{detail.data?.group.name ?? 'Guruh'}</PageTitle>
      <ErrorBox message={detail.error} />
      <div className="mb-4 grid grid-cols-3 gap-3">
        <Card><div className="text-2xl font-bold">{detail.data?.group.students.length ?? '…'}</div><div className="text-xs text-slate-500">O'quvchilar</div></Card>
        <Card><div className="text-2xl font-bold">{detail.data?.stats.avgScore ? Number(detail.data.stats.avgScore).toFixed(1) : '—'}</div><div className="text-xs text-slate-500">O'rtacha ball</div></Card>
        <Card><div className="text-2xl font-bold">{attTotal ? `${Math.round((attOk / attTotal) * 100)}%` : '—'}</div><div className="text-xs text-slate-500">Davomat</div></Card>
      </div>
      <div className="mb-4 flex gap-1 border-b border-slate-200">
        {TABS.map((t) => <button key={t} onClick={() => setTab(t)} className={`px-3 py-2 text-sm ${tab === t ? 'border-b-2 border-brand-500 font-semibold text-brand-700' : 'text-slate-500'}`}>{t}</button>)}
      </div>

      {tab === TABS[0] && (
        <Card>
          <Table head={['Ism', 'Telefon']}>{detail.data?.group.students.map((s) => <tr key={s.studentId}><Td>{s.student.fullName}</Td><Td>{s.student.phone}</Td></tr>)}</Table>
        </Card>
      )}
      {tab === TABS[1] && <Syllabus groupId={id} />}
      {tab === TABS[2] && <Gradebook groupId={id} students={detail.data?.group.students ?? []} name={name} />}
      {tab === TABS[3] && <Homeworks groupId={id} students={detail.data?.group.students ?? []} name={name} />}
    </>
  );
}

function Syllabus({ groupId }: { groupId: string }) {
  const topics = useApi<Topic[]>(`/groups/${groupId}/syllabus-topics`);
  const [f, setF] = useState({ title: '', description: '' });
  const [error, setError] = useState<string | null>(null);
  async function add(e: FormEvent) {
    e.preventDefault();
    try { await api(`/groups/${groupId}/syllabus-topics`, { body: { title: f.title, description: f.description || undefined } }); setF({ title: '', description: '' }); topics.reload(); } catch (err) { setError(errMsg(err)); }
  }
  async function status(t: Topic, s: string) {
    await api(`/syllabus-topics/${t.id}/status`, { method: 'PATCH', body: { status: s } });
    topics.reload();
  }
  return (
    <Card title="Mavzular rejasi">
      <form onSubmit={add} className="mb-4 grid gap-2 md:grid-cols-[1fr_1fr_auto]">
        <Input required placeholder="Mavzu nomi" value={f.title} onChange={(e) => setF({ ...f, title: e.target.value })} />
        <Input placeholder="Izoh (ixtiyoriy)" value={f.description} onChange={(e) => setF({ ...f, description: e.target.value })} />
        <Button>Qo'shish</Button>
      </form>
      <ErrorBox message={error ?? topics.error} />
      {topics.data?.length === 0 ? <Empty>Mavzular yo'q</Empty> : (
        <Table head={['#', 'Mavzu', 'Holat', '']}>
          {topics.data?.map((t) => (
            <tr key={t.id}>
              <Td>{t.orderNo}</Td><Td>{t.title}{t.description && <div className="text-xs text-slate-500">{t.description}</div>}</Td>
              <Td><Badge tone={t.status === 'DONE' ? 'green' : t.status === 'SKIPPED' ? 'amber' : 'slate'}>{t.status === 'DONE' ? 'O\'tildi' : t.status === 'SKIPPED' ? 'O\'tkazib yuborildi' : 'Rejada'}</Badge></Td>
              <Td className="space-x-1 text-right">{t.status !== 'DONE' && <Button variant="ghost" className="!px-2 !py-1 text-xs" onClick={() => status(t, 'DONE')}>Bajarildi</Button>}{t.status === 'DONE' && <Button variant="ghost" className="!px-2 !py-1 text-xs" onClick={() => status(t, 'PLANNED')}>Qaytarish</Button>}</Td>
            </tr>
          ))}
        </Table>
      )}
    </Card>
  );
}

type Stu = { studentId: string; student: { fullName: string } };

function Gradebook({ groupId, students, name }: { groupId: string; students: Stu[]; name: (id: string) => string }) {
  const grades = useApi<Grade[]>(`/groups/${groupId}/gradebook`);
  const [f, setF] = useState({ studentId: '', kind: 'ACTIVITY', score: '', maxScore: '10', comment: '' });
  const [error, setError] = useState<string | null>(null);
  async function add(e: FormEvent) {
    e.preventDefault();
    setError(null);
    try {
      await api('/grades', { body: { groupId, studentId: f.studentId, kind: f.kind, score: Number(f.score), maxScore: Number(f.maxScore), comment: f.comment || undefined } });
      setF({ ...f, score: '', comment: '' });
      grades.reload();
    } catch (err) { setError(errMsg(err)); }
  }
  return (
    <Card title="Baholash">
      <form onSubmit={add} className="mb-4 grid gap-2 md:grid-cols-6">
        <Field label="O'quvchi"><Select required value={f.studentId} onChange={(e) => setF({ ...f, studentId: e.target.value })}><option value="">Tanlang…</option>{students.map((s) => <option key={s.studentId} value={s.studentId}>{s.student.fullName}</option>)}</Select></Field>
        <Field label="Turi"><Select value={f.kind} onChange={(e) => setF({ ...f, kind: e.target.value })}><option value="ACTIVITY">Faollik</option><option value="HOMEWORK">Uyga vazifa</option><option value="EXAM">Imtihon</option></Select></Field>
        <Field label="Ball"><Input required type="number" min={0} step="0.5" value={f.score} onChange={(e) => setF({ ...f, score: e.target.value })} /></Field>
        <Field label="Maksimal"><Input required type="number" min={1} value={f.maxScore} onChange={(e) => setF({ ...f, maxScore: e.target.value })} /></Field>
        <Field label="Izoh"><Input value={f.comment} onChange={(e) => setF({ ...f, comment: e.target.value })} /></Field>
        <div className="flex items-end"><Button className="w-full">Qo'yish</Button></div>
      </form>
      <ErrorBox message={error ?? grades.error} />
      {grades.data?.length === 0 ? <Empty>Baholar yo'q</Empty> : (
        <Table head={['Sana', 'O\'quvchi', 'Turi', 'Ball', 'Izoh']}>
          {grades.data?.map((g) => <tr key={g.id}><Td>{fmtDateTime(g.gradedAt)}</Td><Td>{name(g.studentId)}</Td><Td>{g.kind}</Td><Td className="font-medium">{g.score}/{g.maxScore}</Td><Td>{g.comment ?? '—'}</Td></tr>)}
        </Table>
      )}
    </Card>
  );
}

function Homeworks({ groupId, students, name }: { groupId: string; students: Stu[]; name: (id: string) => string }) {
  const list = useApi<Hw[]>(`/groups/${groupId}/homeworks`);
  const [f, setF] = useState({ title: '', description: '', dueAt: '', kind: 'TEXT', maxScore: '10', studentIds: [] as string[] });
  const [open, setOpen] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  async function add(e: FormEvent) {
    e.preventDefault();
    setError(null);
    try {
      await api('/homeworks', { body: { groupId, title: f.title, description: f.description || undefined, kind: f.kind, dueAt: new Date(f.dueAt).toISOString(), maxScore: Number(f.maxScore), studentIds: f.studentIds.length ? f.studentIds : undefined } });
      setF({ ...f, title: '', description: '', studentIds: [] });
      list.reload();
    } catch (err) { setError(errMsg(err)); }
  }
  return (
    <div className="space-y-4">
      <Card title="Yangi uyga vazifa">
        <form onSubmit={add} className="grid gap-3 md:grid-cols-4">
          <Field label="Sarlavha"><Input required value={f.title} onChange={(e) => setF({ ...f, title: e.target.value })} /></Field>
          <Field label="Muddat"><Input required type="datetime-local" value={f.dueAt} onChange={(e) => setF({ ...f, dueAt: e.target.value })} /></Field>
          <Field label="Turi"><Select value={f.kind} onChange={(e) => setF({ ...f, kind: e.target.value })}><option value="TEXT">Matn</option><option value="FILE">Fayl</option></Select></Field>
          <Field label="Maksimal ball"><Input type="number" min={1} value={f.maxScore} onChange={(e) => setF({ ...f, maxScore: e.target.value })} /></Field>
          <div className="md:col-span-4"><Field label="Tavsif"><Textarea rows={2} value={f.description} onChange={(e) => setF({ ...f, description: e.target.value })} /></Field></div>
          <div className="md:col-span-4">
            <Field label="Kimga (bo'sh qoldirsangiz — butun guruhga)">
              <Select multiple value={f.studentIds} onChange={(e) => setF({ ...f, studentIds: [...e.target.selectedOptions].map((o) => o.value) })} className="h-24">
                {students.map((s) => <option key={s.studentId} value={s.studentId}>{s.student.fullName}</option>)}
              </Select>
            </Field>
          </div>
          <div className="md:col-span-4 flex items-center gap-3"><Button>Berish</Button><ErrorBox message={error} /></div>
        </form>
      </Card>
      <Card title="Vazifalar">
        {list.data?.length === 0 ? <Empty>Vazifalar yo'q</Empty> : (
          <Table head={['Vazifa', 'Muddat', 'Topshirilgan', '']}>
            {list.data?.map((h) => (
              <tr key={h.id}><Td className="font-medium">{h.title}</Td><Td>{fmtDateTime(h.dueAt)}</Td><Td>{h._count.submissions}/{students.length}</Td><Td className="text-right"><Button variant="ghost" className="!px-2 !py-1 text-xs" onClick={() => setOpen(open === h.id ? null : h.id)}>Tekshirish</Button></Td></tr>
            ))}
          </Table>
        )}
      </Card>
      {open && <Submissions homeworkId={open} name={name} />}
    </div>
  );
}

function Submissions({ homeworkId, name }: { homeworkId: string; name: (id: string) => string }) {
  const subs = useApi<Sub[]>(`/homeworks/${homeworkId}/submissions`);
  const [score, setScore] = useState<Record<string, string>>({});
  const [error, setError] = useState<string | null>(null);
  async function grade(s: Sub) {
    try { await api(`/homework-submissions/${s.id}/grade`, { body: { score: Number(score[s.id]) } }); subs.reload(); } catch (e) { setError(errMsg(e)); }
  }
  return (
    <Card title="Topshirilgan ishlar">
      <ErrorBox message={error ?? subs.error} />
      {subs.data?.length === 0 ? <Empty>Hali topshirilmagan</Empty> : (
        <Table head={['O\'quvchi', 'Javob', 'Holat', 'Ball', '']}>
          {subs.data?.map((s) => (
            <tr key={s.id}>
              <Td>{name(s.studentId)}</Td><Td className="max-w-xs truncate">{s.text ?? '(fayl)'}</Td>
              <Td><Badge tone={s.status === 'GRADED' ? 'green' : s.status === 'LATE' ? 'amber' : 'blue'}>{s.status}</Badge></Td>
              <Td><Input className="!w-20" type="number" min={0} value={score[s.id] ?? ''} onChange={(e) => setScore({ ...score, [s.id]: e.target.value })} /></Td>
              <Td><Button variant="ghost" className="!px-2 !py-1 text-xs" disabled={!score[s.id]} onClick={() => grade(s)}>Baholash</Button></Td>
            </tr>
          ))}
        </Table>
      )}
    </Card>
  );
}
