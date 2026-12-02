'use client';
import { useState } from 'react';
import { Button, Card, Empty, ErrorBox, PageTitle, Table, Td } from '@/components/ui';
import { api } from '@/lib/api';
import { errMsg, useApi } from '@/lib/hooks';

interface Req { id: string; label: string; phone: string; studentId: string }

export default function RequestsPage() {
  const reqs = useApi<Req[]>('/parent/whitelist-requests', 20_000);
  const kids = useApi<{ id: string; fullName: string }[]>('/parent/children');
  const [error, setError] = useState<string | null>(null);
  async function decide(id: string, ok: boolean) {
    try { await api(`/parent/whitelist-requests/${id}/${ok ? 'approve' : 'reject'}`, { method: 'POST' }); reqs.reload(); } catch (e) { setError(errMsg(e)); }
  }
  return (
    <>
      <PageTitle sub="Farzandingiz dars paytida qo'ng'iroq qabul qila oladigan raqamlar">Kontakt so'rovlari</PageTitle>
      <ErrorBox message={error ?? reqs.error} />
      <Card>
        {reqs.data?.length === 0 ? <Empty>Yangi so'rovlar yo'q</Empty> : (
          <Table head={['Farzand', 'Nomi', 'Raqam', '']}>
            {reqs.data?.map((r) => (
              <tr key={r.id}>
                <Td>{kids.data?.find((k) => k.id === r.studentId)?.fullName ?? '—'}</Td><Td>{r.label}</Td><Td>{r.phone}</Td>
                <Td className="space-x-2 text-right"><Button onClick={() => decide(r.id, true)}>Tasdiqlash</Button><Button variant="ghost" onClick={() => decide(r.id, false)}>Rad etish</Button></Td>
              </tr>
            ))}
          </Table>
        )}
      </Card>
    </>
  );
}
