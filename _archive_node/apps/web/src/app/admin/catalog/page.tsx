'use client';
import { FormEvent, useState } from 'react';
import { Button, Card, Empty, ErrorBox, Input, PageTitle } from '@/components/ui';
import { api } from '@/lib/api';
import { errMsg, useApi } from '@/lib/hooks';

function NameList({ title, path, label }: { title: string; path: string; label: string }) {
  const list = useApi<{ id: string; name: string }[]>(path);
  const [name, setName] = useState('');
  const [error, setError] = useState<string | null>(null);
  async function add(e: FormEvent) {
    e.preventDefault();
    try {
      await api(path, { body: { name } });
      setName('');
      list.reload();
    } catch (err) { setError(errMsg(err)); }
  }
  return (
    <Card title={title}>
      <form onSubmit={add} className="mb-3 flex gap-2">
        <Input required placeholder={label} value={name} onChange={(e) => setName(e.target.value)} />
        <Button>Qo'shish</Button>
      </form>
      <ErrorBox message={error ?? list.error} />
      {list.data?.length === 0 ? <Empty>Hali yo'q</Empty> : <ul className="divide-y divide-slate-100 text-sm">{list.data?.map((i) => <li key={i.id} className="py-2">{i.name}</li>)}</ul>}
    </Card>
  );
}

export default function CatalogPage() {
  return (
    <>
      <PageTitle>Fanlar va xonalar</PageTitle>
      <div className="grid gap-4 md:grid-cols-2">
        <NameList title="Fanlar" path="/admin/subjects" label="Masalan: Matematika" />
        <NameList title="Xonalar" path="/admin/rooms" label="Masalan: 101-xona" />
      </div>
    </>
  );
}
