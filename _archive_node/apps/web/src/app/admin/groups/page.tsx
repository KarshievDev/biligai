'use client';
import Link from 'next/link';
import { FormEvent, useState } from 'react';
import { Button, Card, Empty, ErrorBox, Field, Input, PageTitle, Select, Table, Td } from '@/components/ui';
import { api } from '@/lib/api';
import { errMsg, useApi } from '@/lib/hooks';

interface G { id: string; name: string; subject: { name: string }; teacher: { fullName: string }; _count: { students: number } }

export default function GroupsPage() {
  const groups = useApi<G[]>('/admin/groups');
  const teachers = useApi<{ id: string; fullName: string }[]>('/admin/users?role=TEACHER');
  const subjects = useApi<{ id: string; name: string }[]>('/admin/subjects');
  const rooms = useApi<{ id: string; name: string }[]>('/admin/rooms');
  const [f, setF] = useState({ name: '', subjectId: '', teacherId: '', roomId: '' });
  const [error, setError] = useState<string | null>(null);

  async function create(e: FormEvent) {
    e.preventDefault();
    setError(null);
    try {
      await api('/admin/groups', { body: { ...f, roomId: f.roomId || undefined } });
      setF({ name: '', subjectId: '', teacherId: '', roomId: '' });
      groups.reload();
    } catch (err) { setError(errMsg(err)); }
  }

  return (
    <>
      <PageTitle>Guruhlar</PageTitle>
      <Card title="Yangi guruh" className="mb-5">
        <form onSubmit={create} className="grid gap-3 md:grid-cols-5">
          <Field label="Nomi"><Input required value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} /></Field>
          <Field label="Fan"><Select required value={f.subjectId} onChange={(e) => setF({ ...f, subjectId: e.target.value })}><option value="">Tanlang…</option>{subjects.data?.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</Select></Field>
          <Field label="O'qituvchi"><Select required value={f.teacherId} onChange={(e) => setF({ ...f, teacherId: e.target.value })}><option value="">Tanlang…</option>{teachers.data?.map((s) => <option key={s.id} value={s.id}>{s.fullName}</option>)}</Select></Field>
          <Field label="Xona"><Select value={f.roomId} onChange={(e) => setF({ ...f, roomId: e.target.value })}><option value="">—</option>{rooms.data?.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</Select></Field>
          <div className="flex items-end"><Button className="w-full">Yaratish</Button></div>
          <div className="md:col-span-5"><ErrorBox message={error} /></div>
        </form>
      </Card>
      <Card>
        <ErrorBox message={groups.error} />
        {groups.data?.length === 0 ? <Empty>Hali guruh yo'q</Empty> : (
          <Table head={['Guruh', 'Fan', 'O\'qituvchi', 'O\'quvchilar', '']}>
            {groups.data?.map((g) => (
              <tr key={g.id}>
                <Td className="font-medium">{g.name}</Td><Td>{g.subject.name}</Td><Td>{g.teacher.fullName}</Td><Td>{g._count.students}</Td>
                <Td className="text-right"><Link className="text-brand-600 underline" href={`/admin/groups/${g.id}`}>Boshqarish</Link></Td>
              </tr>
            ))}
          </Table>
        )}
      </Card>
    </>
  );
}
