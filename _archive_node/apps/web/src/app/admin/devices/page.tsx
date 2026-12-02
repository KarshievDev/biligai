'use client';
import { Card, Empty, ErrorBox, PageTitle, Table, Td, modeBadge } from '@/components/ui';
import { fmtDateTime, useApi } from '@/lib/hooks';

interface D { id: string; userId: string; platform: string; model: string | null; osVersion: string | null; appVersion: string | null; enforcementMode: string; lastSeenAt: string | null; revokedAt: string | null }

export default function DevicesPage() {
  const devices = useApi<D[]>('/admin/devices');
  const users = useApi<{ id: string; fullName: string }[]>('/admin/users?role=STUDENT');
  const name = (id: string) => users.data?.find((u) => u.id === id)?.fullName ?? id.slice(0, 8);
  return (
    <>
      <PageTitle sub="Har bir qurilmaning bloklash darajasi (enforcement mode)">Qurilmalar</PageTitle>
      <Card>
        <ErrorBox message={devices.error} />
        {devices.data?.length === 0 ? <Empty>Qurilmalar hali ro'yxatdan o'tmagan</Empty> : (
          <Table head={['Foydalanuvchi', 'Platforma', 'Model', 'Bloklash darajasi', 'Oxirgi faollik']}>
            {devices.data?.filter((d) => !d.revokedAt).map((d) => (
              <tr key={d.id}><Td>{name(d.userId)}</Td><Td>{d.platform} {d.osVersion}</Td><Td>{d.model ?? '—'}</Td><Td>{modeBadge(d.enforcementMode)}</Td><Td>{d.lastSeenAt ? fmtDateTime(d.lastSeenAt) : '—'}</Td></tr>
            ))}
          </Table>
        )}
      </Card>
    </>
  );
}
