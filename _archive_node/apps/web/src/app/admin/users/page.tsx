'use client';
import { FormEvent, Suspense, useState } from 'react';
import { useSearchParams } from 'next/navigation';
import { Badge, Button, Card, Empty, ErrorBox, Field, Input, PageTitle, Select, Table, Td } from '@/components/ui';
import { api } from '@/lib/api';
import { errMsg, useApi } from '@/lib/hooks';

interface U { id: string; role: string; fullName: string; phone: string; status: string; studentCode: string | null }
const ROLES = { TEACHER: 'O\'qituvchi', STUDENT: 'O\'quvchi', PARENT: 'Ota-ona', ADMIN: 'Admin' } as const;

function Inner() {
  const sp = useSearchParams();
  const [role, setRole] = useState(sp.get('role') ?? '');
  const [q, setQ] = useState('');
  const list = useApi<U[]>(`/admin/users?${role ? `role=${role}&` : ''}${q ? `q=${encodeURIComponent(q)}` : ''}`);
  const [form, setForm] = useState({ role: 'STUDENT', fullName: '', phone: '', password: '', studentCode: '' });
  const [error, setError] = useState<string | null>(null);
  const [linking, setLinking] = useState<U | null>(null);

  async function create(e: FormEvent) {
    e.preventDefault();
    setError(null);
    try {
      await api('/admin/users', { body: { ...form, studentCode: form.role === 'STUDENT' && form.studentCode ? form.studentCode : undefined } });
      setForm({ ...form, fullName: '', phone: '', password: '', studentCode: '' });
      list.reload();
    } catch (err) { setError(errMsg(err)); }
  }

  async function toggle(u: U) {
    await api(`/admin/users/${u.id}`, { method: 'PATCH', body: { status: u.status === 'ACTIVE' ? 'BLOCKED' : 'ACTIVE' } });
    list.reload();
  }

  return (
    <>
      <PageTitle>Foydalanuvchilar</PageTitle>
      <Card title="Yangi foydalanuvchi" className="mb-5">
        <form onSubmit={create} className="grid gap-3 md:grid-cols-5">
          <Field label="Rol"><Select value={form.role} onChange={(e) => setForm({ ...form, role: e.target.value })}>{Object.entries(ROLES).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</Select></Field>
          <Field label="F.I.Sh"><Input required value={form.fullName} onChange={(e) => setForm({ ...form, fullName: e.target.value })} /></Field>
          <Field label="Telefon"><Input required value={form.phone} onChange={(e) => setForm({ ...form, phone: e.target.value })} placeholder="+998…" /></Field>
          <Field label="Parol (kamida 8)"><Input required minLength={8} type="text" value={form.password} onChange={(e) => setForm({ ...form, password: e.target.value })} /></Field>
          <Field label={form.role === 'STUDENT' ? 'O\'quvchi kodi' : ' '}><Input disabled={form.role !== 'STUDENT'} value={form.studentCode} onChange={(e) => setForm({ ...form, studentCode: e.target.value })} /></Field>
          <div className="md:col-span-5 flex items-center gap-3"><Button>Qo'shish</Button><ErrorBox message={error} /></div>
        </form>
      </Card>

      <Card
        title="Ro'yxat"
        actions={
          <div className="flex gap-2">
            <Select value={role} onChange={(e) => setRole(e.target.value)} className="!w-auto"><option value="">Hammasi</option>{Object.entries(ROLES).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</Select>
            <Input placeholder="Qidirish…" value={q} onChange={(e) => setQ(e.target.value)} className="!w-44" />
          </div>
        }
      >
        <ErrorBox message={list.error} />
        {list.data?.length === 0 ? <Empty>Hech narsa topilmadi</Empty> : (
          <Table head={['Ism', 'Rol', 'Telefon', 'Holat', '']}>
            {list.data?.map((u) => (
              <tr key={u.id}>
                <Td>{u.fullName}{u.studentCode && <span className="ml-2 text-xs text-slate-400">#{u.studentCode}</span>}</Td>
                <Td>{ROLES[u.role as keyof typeof ROLES] ?? u.role}</Td>
                <Td>{u.phone}</Td>
                <Td><Badge tone={u.status === 'ACTIVE' ? 'green' : 'red'}>{u.status === 'ACTIVE' ? 'Faol' : 'Bloklangan'}</Badge></Td>
                <Td className="space-x-2 text-right">
                  {u.role === 'STUDENT' && <Button variant="ghost" onClick={() => setLinking(u)}>Ota-ona</Button>}
                  <Button variant="ghost" onClick={() => toggle(u)}>{u.status === 'ACTIVE' ? 'Bloklash' : 'Faollashtirish'}</Button>
                </Td>
              </tr>
            ))}
          </Table>
        )}
      </Card>
      {linking && <LinkParent student={linking} onClose={() => setLinking(null)} />}
    </>
  );
}

function LinkParent({ student, onClose }: { student: U; onClose: () => void }) {
  const parents = useApi<U[]>('/admin/users?role=PARENT');
  const [parentId, setParentId] = useState('');
  const [relation, setRelation] = useState('GUARDIAN');
  const [msg, setMsg] = useState<string | null>(null);
  async function link() {
    try {
      await api(`/admin/students/${student.id}/parents/${parentId}`, { body: { relation } });
      setMsg('Bog\'landi');
    } catch (e) { setMsg(errMsg(e)); }
  }
  return (
    <div className="fixed inset-0 z-10 flex items-center justify-center bg-black/40 p-4" onClick={onClose}>
      <div className="w-full max-w-md" onClick={(e) => e.stopPropagation()}>
        <Card title={`${student.fullName} — ota-ona`}>
          <div className="space-y-3">
            <Field label="Ota-ona"><Select value={parentId} onChange={(e) => setParentId(e.target.value)}><option value="">Tanlang…</option>{parents.data?.map((p) => <option key={p.id} value={p.id}>{p.fullName} ({p.phone})</option>)}</Select></Field>
            <Field label="Qarindoshlik"><Select value={relation} onChange={(e) => setRelation(e.target.value)}><option value="FATHER">Ota</option><option value="MOTHER">Ona</option><option value="GUARDIAN">Vasiy</option><option value="OTHER">Boshqa</option></Select></Field>
            {msg && <p className="text-sm text-slate-600">{msg}</p>}
            <div className="flex gap-2"><Button disabled={!parentId} onClick={link}>Bog'lash</Button><Button variant="ghost" onClick={onClose}>Yopish</Button></div>
          </div>
        </Card>
      </div>
    </div>
  );
}

export default function UsersPage() {
  return <Suspense fallback={null}><Inner /></Suspense>;
}
