'use client';
import QRCode from 'qrcode';
import { useCallback, useEffect, useRef, useState } from 'react';
import { Badge, Button, Card, ErrorBox, PageTitle, Table, Td, attendanceBadge, lockBadge, modeBadge } from '@/components/ui';
import { api } from '@/lib/api';
import { useSocketEvents } from '@/lib/socket';
import { errMsg, fmtTime, useApi } from '@/lib/hooks';

interface Student {
  studentId: string; fullName: string; attendance: string | null; lockId: string | null;
  lockStatus: string | null; enforcementMode: string | null; tamperCount: number; lastHeartbeatAt: string | null;
}
interface Monitor {
  session: { id: string; status: 'LIVE' | 'ENDED'; startedAt: string; plannedEndAt: string; lessonId: string };
  students: Student[];
}
interface Qr { token: string; expiresAt: number; serverTimeMs: number }

function useCountdown(targetMs: number | null, offsetMs: number) {
  const [left, setLeft] = useState(0);
  useEffect(() => {
    if (!targetMs) return;
    const tick = () => setLeft(Math.max(0, targetMs - (Date.now() + offsetMs)));
    tick();
    const t = setInterval(tick, 500);
    return () => clearInterval(t);
  }, [targetMs, offsetMs]);
  return left;
}

export default function SessionPage({ params }: { params: { id: string } }) {
  const id = params.id;
  const mon = useApi<Monitor>(`/lessons/sessions/${id}`, 15_000);
  const [qr, setQr] = useState<Qr | null>(null);
  const [offset, setOffset] = useState(0); // server - klient soat farqi (faqat ko'rsatish uchun)
  const canvasRef = useRef<HTMLCanvasElement>(null);
  const [error, setError] = useState<string | null>(null);
  const [alerts, setAlerts] = useState<string[]>([]);
  const live = mon.data?.session.status === 'LIVE';

  const applyQr = useCallback((q: Qr | null) => {
    if (!q) return;
    setQr(q);
    setOffset(q.serverTimeMs - Date.now());
  }, []);

  // Zaxira: WS uzilsa ham QR yangilanishi uchun
  useEffect(() => {
    if (!live) return;
    const pull = () => api<Qr | null>(`/lessons/sessions/${id}/qr`).then(applyQr).catch(() => undefined);
    pull();
    const t = setInterval(pull, 10_000);
    return () => clearInterval(t);
  }, [live, id, applyQr]);

  useEffect(() => {
    if (qr && canvasRef.current) QRCode.toCanvas(canvasRef.current, qr.token, { width: 360, margin: 2, errorCorrectionLevel: 'M' });
  }, [qr]);

  useSocketEvents(
    {
      'qr.tick': (q: Qr) => applyQr(q),
      'student.scanned': () => mon.reload(),
      'student.locked': () => mon.reload(),
      'student.unlocked': () => mon.reload(),
      'attendance.updated': () => mon.reload(),
      'lesson.ended': () => mon.reload(),
      'student.tamper': (p: { studentId: string; type: string }) => {
        const name = mon.data?.students.find((s) => s.studentId === p.studentId)?.fullName ?? p.studentId.slice(0, 6);
        setAlerts((a) => [`${fmtTime(new Date())} — ${name}: ${p.type}`, ...a].slice(0, 8));
        mon.reload();
      },
    },
    (s) => s.emit('session.join', { sessionId: id }),
  );

  const qrLeft = useCountdown(qr?.expiresAt ?? null, offset);
  const endLeft = useCountdown(mon.data ? new Date(mon.data.session.plannedEndAt).getTime() : null, offset);
  const mmss = (ms: number) => `${Math.floor(ms / 60000)}:${String(Math.floor((ms % 60000) / 1000)).padStart(2, '0')}`;

  async function end() {
    if (!confirm('Darsni tugatish? Barcha o\'quvchilar telefoni blokdan chiqadi.')) return;
    try { await api(`/lessons/sessions/${id}/end`, { method: 'POST' }); mon.reload(); } catch (e) { setError(errMsg(e)); }
  }
  async function overrideOne(s: Student) {
    const reason = prompt(`${s.fullName} telefonini muddatidan oldin ochish sababi:`);
    if (!reason?.trim() || !s.lockId) return;
    try { await api(`/lock/sessions/${s.lockId}/override`, { body: { reason } }); mon.reload(); } catch (e) { setError(errMsg(e)); }
  }
  async function overrideAll() {
    const reason = prompt('Butun guruhni muddatidan oldin blokdan chiqarish sababi:');
    if (!reason?.trim()) return;
    try { await api(`/lessons/sessions/${id}/override`, { body: { reason } }); mon.reload(); } catch (e) { setError(errMsg(e)); }
  }
  async function mark(studentId: string, status: string) {
    if (!mon.data) return;
    try { await api(`/lessons/${mon.data.session.lessonId}/attendance`, { method: 'PUT', body: { items: [{ studentId, status }] } }); mon.reload(); } catch (e) { setError(errMsg(e)); }
  }
  async function showOfflineCode(s: Student) {
    if (!s.lockId) return;
    try {
      const r = await api<{ code: string; validForMs: number }>(`/lock/${s.lockId}/offline-code`);
      alert(`Offline ochish kodi (${s.fullName}):\n\n${r.code}\n\nTaxminan ${Math.round(r.validForMs / 60000)} daqiqa amal qiladi.`);
    } catch (e) { setError(errMsg(e)); }
  }

  const students = mon.data?.students ?? [];
  const locked = students.filter((s) => s.lockStatus === 'LOCKED').length;

  return (
    <>
      <PageTitle sub={live ? `Dars tugashiga: ${mmss(endLeft)}` : 'Dars yakunlangan'}>Jonli dars</PageTitle>
      <ErrorBox message={error ?? mon.error} />
      <div className="grid gap-4 lg:grid-cols-[400px_1fr]">
        <div className="space-y-4">
          {live ? (
            <Card title="QR kod">
              <div className="flex flex-col items-center gap-2">
                <canvas ref={canvasRef} className="max-w-full rounded-lg ring-1 ring-slate-200" />
                <div className="h-1.5 w-full overflow-hidden rounded bg-slate-100"><div className="h-full bg-brand-500 transition-all" style={{ width: `${Math.min(100, (qrLeft / 20000) * 100)}%` }} /></div>
                <p className="text-xs text-slate-500">Har 20 soniyada yangilanadi · {Math.ceil(qrLeft / 1000)} s</p>
                <p className="text-xs text-slate-400">Proyektor/ekranga chiqaring. Skrinshot tez eskiradi.</p>
              </div>
            </Card>
          ) : <Card><Badge tone="slate">Yakunlangan</Badge></Card>}
          {live && (
            <Card title="Boshqaruv">
              <div className="flex flex-wrap gap-2">
                <Button variant="danger" onClick={end}>Darsni tugatish</Button>
                <Button variant="ghost" onClick={overrideAll}>Hammasini ochish</Button>
              </div>
            </Card>
          )}
          {alerts.length > 0 && (
            <Card title="Ogohlantirishlar">
              <ul className="space-y-1 text-xs text-amber-800">{alerts.map((a, i) => <li key={i}>{a}</li>)}</ul>
            </Card>
          )}
        </div>

        <Card title={`O'quvchilar · ${locked}/${students.length} bloklangan`}>
          <Table head={['O\'quvchi', 'Davomat', 'Telefon', 'Daraja', '']}>
            {students.map((s) => (
              <tr key={s.studentId}>
                <Td className="font-medium">{s.fullName}{s.tamperCount > 0 && <span className="ml-2"><Badge tone="amber">⚠ {s.tamperCount}</Badge></span>}</Td>
                <Td>{attendanceBadge(s.attendance)}</Td>
                <Td>{lockBadge(s.lockStatus)}</Td>
                <Td>{modeBadge(s.enforcementMode)}</Td>
                <Td className="space-x-1 text-right">
                  {live && (
                    <>
                      <select className="rounded border border-slate-300 px-1 py-1 text-xs" value="" onChange={(e) => e.target.value && mark(s.studentId, e.target.value)}>
                        <option value="">Belgilash</option><option value="PRESENT">Keldi</option><option value="LATE">Kechikdi</option><option value="ABSENT">Kelmadi</option>
                      </select>
                      {s.lockStatus === 'LOCKED' && <Button variant="ghost" className="!px-2 !py-1 text-xs" onClick={() => overrideOne(s)}>Ochish</Button>}
                      {s.lockStatus === 'LOCKED' && <Button variant="ghost" className="!px-2 !py-1 text-xs" onClick={() => showOfflineCode(s)}>Kod</Button>}
                    </>
                  )}
                </Td>
              </tr>
            ))}
          </Table>
        </Card>
      </div>
    </>
  );
}
