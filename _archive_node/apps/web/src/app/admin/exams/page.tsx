'use client';
import { FormEvent, useState } from 'react';
import { Button, Card, Empty, ErrorBox, Field, Input, PageTitle, Select, Table, Td } from '@/components/ui';
import { api } from '@/lib/api';
import { errMsg, fmtDateTime, useApi } from '@/lib/hooks';

export default function ExamsPage() {
  const exams = useApi<{ id: string; title: string; scheduledAt: string; durationMin: number; topics: string | null }[]>('/admin/exams');
  const groups = useApi<{ id: string; name: string }[]>('/admin/groups');
  const [f, setF] = useState({ groupId: '', title: '', topics: '', scheduledAt: '', durationMin: 60 });
  const [error, setError] = useState<string | null>(null);

  async function create(e: FormEvent) {
    e.preventDefault();
    setError(null);
    try {
      await api('/admin/exams', { body: { ...f, scheduledAt: new Date(f.scheduledAt).toISOString(), topics: f.topics || undefined } });
      setF({ ...f, title: '', topics: '' });
      exams.reload();
    } catch (err) { setError(errMsg(err)); }
  }

  return (
    <>
      <PageTitle>Imtihonlar</PageTitle>
      <Card title="Yangi imtihon" className="mb-5">
        <form onSubmit={create} className="grid gap-3 md:grid-cols-5">
          <Field label="Guruh"><Select required value={f.groupId} onChange={(e) => setF({ ...f, groupId: e.target.value })}><option value="">Tanlang…</option>{groups.data?.map((g) => <option key={g.id} value={g.id}>{g.name}</option>)}</Select></Field>
          <Field label="Nomi"><Input required value={f.title} onChange={(e) => setF({ ...f, title: e.target.value })} /></Field>
          <Field label="Sana va vaqt"><Input required type="datetime-local" value={f.scheduledAt} onChange={(e) => setF({ ...f, scheduledAt: e.target.value })} /></Field>
          <Field label="Davomiyligi (daq.)"><Input type="number" min={10} value={f.durationMin} onChange={(e) => setF({ ...f, durationMin: Number(e.target.value) })} /></Field>
          <Field label="Mavzular"><Input value={f.topics} onChange={(e) => setF({ ...f, topics: e.target.value })} /></Field>
          <div className="md:col-span-5 flex items-center gap-3"><Button>Qo'shish</Button><ErrorBox message={error} /></div>
        </form>
      </Card>
      <Card>
        {exams.data?.length === 0 ? <Empty>Imtihonlar yo'q</Empty> : (
          <Table head={['Nomi', 'Vaqt', 'Davomiyligi', 'Mavzular']}>
            {exams.data?.map((x) => <tr key={x.id}><Td className="font-medium">{x.title}</Td><Td>{fmtDateTime(x.scheduledAt)}</Td><Td>{x.durationMin} daq.</Td><Td>{x.topics ?? '—'}</Td></tr>)}
          </Table>
        )}
      </Card>
    </>
  );
}
