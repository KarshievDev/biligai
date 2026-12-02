'use client';
import { FormEvent, useEffect, useState } from 'react';
import { Badge, Button, Card, Empty, ErrorBox, Field, Input, PageTitle, Select, Table, Td } from '@/components/ui';
import { api } from '@/lib/api';
import { errMsg, fmtDateTime, useApi } from '@/lib/hooks';

interface Detail {
  group: { id: string; name: string; subject: { name: string }; students: { studentId: string; student: { fullName: string; phone: string } }[] };
}
interface Slot { id: string; weekday: number; startTime: string; endTime: string }
interface Lesson { id: string; plannedStartAt: string; plannedEndAt: string; status: string }
const DAYS = ['', 'Dushanba', 'Seshanba', 'Chorshanba', 'Payshanba', 'Juma', 'Shanba', 'Yakshanba'];

export default function GroupAdminPage({ params }: { params: { id: string } }) {
  const id = params.id;
  const detail = useApi<Detail>(`/teacher/groups/${id}`);
  const allStudents = useApi<{ id: string; fullName: string; phone: string }[]>('/admin/users?role=STUDENT');
  const slots = useApi<Slot[]>(`/admin/groups/${id}/schedule-slots`);
  const lessons = useApi<Lesson[]>(`/admin/lessons?groupId=${id}`);
  const [selected, setSelected] = useState<Set<string>>(new Set());
  const [msg, setMsg] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [slot, setSlot] = useState({ weekday: 1, startTime: '09:00', endTime: '10:30', validFrom: new Date().toISOString().slice(0, 10) });
  const [range, setRange] = useState({ from: new Date().toISOString().slice(0, 10), to: new Date(Date.now() + 14 * 864e5).toISOString().slice(0, 10) });

  useEffect(() => {
    if (detail.data) setSelected(new Set(detail.data.group.students.map((s) => s.studentId)));
  }, [detail.data]);

  const run = async (fn: () => Promise<unknown>, ok: string) => {
    setError(null); setMsg(null);
    try { await fn(); setMsg(ok); } catch (e) { setError(errMsg(e)); }
  };

  const saveStudents = () => run(async () => { await api(`/admin/groups/${id}/students`, { method: 'PUT', body: { studentIds: [...selected] } }); detail.reload(); }, 'O\'quvchilar saqlandi');
  const addSlot = (e: FormEvent) => { e.preventDefault(); return run(async () => { await api(`/admin/groups/${id}/schedule-slots`, { body: slot }); slots.reload(); }, 'Slot qo\'shildi'); };
  const generate = () => run(async () => { const r = await api<{ created: number }>(`/admin/groups/${id}/generate-lessons`, { body: range }); lessons.reload(); setMsg(`${r.created} ta dars yaratildi`); }, '');

  return (
    <>
      <PageTitle sub={detail.data?.group.subject.name}>{detail.data?.group.name ?? 'Guruh'}</PageTitle>
      <ErrorBox message={error ?? detail.error} />
      {msg && <div className="mb-3 rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-800">{msg}</div>}

      <div className="grid gap-4 lg:grid-cols-2">
        <Card title={`O'quvchilar (${selected.size})`} actions={<Button onClick={saveStudents}>Saqlash</Button>}>
          <div className="max-h-80 space-y-1 overflow-y-auto">
            {allStudents.data?.length === 0 && <Empty>Avval o'quvchilar qo'shing</Empty>}
            {allStudents.data?.map((s) => (
              <label key={s.id} className="flex cursor-pointer items-center gap-2 rounded px-2 py-1 text-sm hover:bg-slate-50">
                <input type="checkbox" checked={selected.has(s.id)} onChange={(e) => { const n = new Set(selected); e.target.checked ? n.add(s.id) : n.delete(s.id); setSelected(n); }} />
                {s.fullName} <span className="text-xs text-slate-400">{s.phone}</span>
              </label>
            ))}
          </div>
        </Card>

        <Card title="Dars jadvali (haftalik slotlar)">
          <form onSubmit={addSlot} className="mb-3 grid grid-cols-2 gap-2 md:grid-cols-5">
            <Field label="Kun"><Select value={slot.weekday} onChange={(e) => setSlot({ ...slot, weekday: Number(e.target.value) })}>{DAYS.slice(1).map((d, i) => <option key={d} value={i + 1}>{d}</option>)}</Select></Field>
            <Field label="Boshlanish"><Input type="time" value={slot.startTime} onChange={(e) => setSlot({ ...slot, startTime: e.target.value })} /></Field>
            <Field label="Tugash"><Input type="time" value={slot.endTime} onChange={(e) => setSlot({ ...slot, endTime: e.target.value })} /></Field>
            <Field label="Amal qiladi (dan)"><Input type="date" value={slot.validFrom} onChange={(e) => setSlot({ ...slot, validFrom: e.target.value })} /></Field>
            <div className="flex items-end"><Button className="w-full">Qo'shish</Button></div>
          </form>
          <ul className="space-y-1 text-sm">{slots.data?.map((s) => <li key={s.id}>{DAYS[s.weekday]} · {s.startTime}–{s.endTime}</li>)}</ul>
          <div className="mt-4 flex flex-wrap items-end gap-2 border-t border-slate-100 pt-3">
            <Field label="Darslarni yaratish: dan"><Input type="date" value={range.from} onChange={(e) => setRange({ ...range, from: e.target.value })} /></Field>
            <Field label="gacha"><Input type="date" value={range.to} onChange={(e) => setRange({ ...range, to: e.target.value })} /></Field>
            <Button variant="ghost" onClick={generate}>Generatsiya</Button>
          </div>
        </Card>
      </div>

      <Card title="Darslar" className="mt-4">
        {lessons.data?.length === 0 ? <Empty>Darslar yo'q. Slot qo'shib generatsiya qiling.</Empty> : (
          <Table head={['Boshlanish', 'Tugash', 'Holat']}>
            {lessons.data?.map((l) => (
              <tr key={l.id}><Td>{fmtDateTime(l.plannedStartAt)}</Td><Td>{fmtDateTime(l.plannedEndAt)}</Td><Td><Badge tone={l.status === 'LIVE' ? 'green' : l.status === 'ENDED' ? 'slate' : 'blue'}>{l.status}</Badge></Td></tr>
            ))}
          </Table>
        )}
      </Card>
    </>
  );
}
