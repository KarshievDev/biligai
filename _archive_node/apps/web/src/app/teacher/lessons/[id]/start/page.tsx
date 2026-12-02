'use client';
import { useRouter } from 'next/navigation';
import { useCallback, useEffect, useRef, useState } from 'react';
import { Button, Card, ErrorBox, PageTitle } from '@/components/ui';
import { api } from '@/lib/api';
import { errMsg, fmtTime, useApi } from '@/lib/hooks';

interface Lesson { id: string; plannedStartAt: string; plannedEndAt: string; status: string; group: { name: string } }

/**
 * Majburiy kamera tekshiruvi: faqat getUserMedia (galereyadan yuklash YO'Q).
 * Server tomonda: bir martalik capture nonce (60s), server vaqti va watermark.
 */
export default function StartLessonPage({ params }: { params: { id: string } }) {
  const router = useRouter();
  const lesson = useApi<Lesson>(`/lessons/${params.id}`);
  const videoRef = useRef<HTMLVideoElement>(null);
  const streamRef = useRef<MediaStream | null>(null);
  const [nonce, setNonce] = useState<{ value: string; at: number } | null>(null);
  const [ready, setReady] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const stopCamera = useCallback(() => {
    streamRef.current?.getTracks().forEach((t) => t.stop());
    streamRef.current = null;
    setReady(false);
  }, []);

  const startCamera = useCallback(async () => {
    setError(null);
    if (!navigator.mediaDevices?.getUserMedia) {
      setError('Brauzer kamerani qo\'llab-quvvatlamaydi yoki sayt HTTPS emas.');
      return;
    }
    try {
      const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: { ideal: 1280 } }, audio: false });
      streamRef.current = stream;
      if (videoRef.current) {
        videoRef.current.srcObject = stream;
        await videoRef.current.play();
      }
      const n = await api<{ nonce: string }>(`/lessons/${params.id}/capture-nonce`, { method: 'POST' });
      setNonce({ value: n.nonce, at: Date.now() });
      setReady(true);
    } catch (e) {
      setError(e instanceof DOMException ? 'Kameraga ruxsat berilmadi. Brauzer sozlamalaridan ruxsat bering.' : errMsg(e));
    }
  }, [params.id]);

  useEffect(() => {
    startCamera();
    return stopCamera;
  }, [startCamera, stopCamera]);

  async function capture() {
    const v = videoRef.current;
    if (!v || !nonce) return;
    if (Date.now() - nonce.at > 55_000) {
      // nonce 60s yashaydi: yangisini olamiz
      const n = await api<{ nonce: string }>(`/lessons/${params.id}/capture-nonce`, { method: 'POST' });
      setNonce({ value: n.nonce, at: Date.now() });
      setError('Vaqt tugadi, qayta bosing.');
      return;
    }
    setBusy(true);
    setError(null);
    try {
      const canvas = document.createElement('canvas');
      canvas.width = v.videoWidth;
      canvas.height = v.videoHeight;
      canvas.getContext('2d')!.drawImage(v, 0, 0);
      const blob: Blob | null = await new Promise((r) => canvas.toBlob(r, 'image/jpeg', 0.85));
      if (!blob) throw new Error('Rasm olinmadi');
      const form = new FormData();
      form.append('photo', blob, 'start.jpg');
      form.append('captureNonce', nonce.value);
      form.append('clientMeta', JSON.stringify({ ua: navigator.userAgent, w: canvas.width, h: canvas.height, source: 'web-getUserMedia' }));
      const r = await api<{ sessionId: string }>(`/lessons/${params.id}/sessions/start`, { form });
      stopCamera();
      router.replace(`/teacher/sessions/${r.sessionId}`);
    } catch (e) {
      setError(errMsg(e));
      try {
        const n = await api<{ nonce: string }>(`/lessons/${params.id}/capture-nonce`, { method: 'POST' });
        setNonce({ value: n.nonce, at: Date.now() });
      } catch { /* ignore */ }
    } finally {
      setBusy(false);
    }
  }

  return (
    <>
      <PageTitle sub={lesson.data ? `${fmtTime(lesson.data.plannedStartAt)} – ${fmtTime(lesson.data.plannedEndAt)}` : undefined}>
        Darsni boshlash{lesson.data ? `: ${lesson.data.group.name}` : ''}
      </PageTitle>
      <Card title="1. Sinfxona suratini oling">
        <p className="mb-3 text-sm text-slate-600">Kamera orqali jonli surat olinadi. Galereyadan yuklash mumkin emas; surat serverda vaqt va guruh nomi bilan belgilanadi.</p>
        <ErrorBox message={error ?? lesson.error} />
        <div className="mt-3 overflow-hidden rounded-xl bg-black">
          <video ref={videoRef} playsInline muted className="aspect-video w-full object-cover [transform:scaleX(-1)]" />
        </div>
        <div className="mt-4 flex gap-2">
          <Button onClick={capture} disabled={!ready || busy}>{busy ? 'Yuborilmoqda…' : 'Suratga olish va darsni boshlash'}</Button>
          {!ready && <Button variant="ghost" onClick={startCamera}>Kamerani qayta yoqish</Button>}
        </div>
      </Card>
    </>
  );
}
