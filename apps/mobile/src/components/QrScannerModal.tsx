import { CameraView, useCameraPermissions, type BarcodeScanningResult } from 'expo-camera';
import React, { useState } from 'react';
import { Modal, StyleSheet, Text, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { buildDemoQr } from '../api/demoStore';
import { Button, COLORS } from './Ui';

interface Props {
  visible: boolean;
  demoMode: boolean;
  onClose: () => void;
  onScanned: (token: string) => Promise<void>;
}

export function QrScannerModal({ visible, demoMode, onClose, onScanned }: Props) {
  const [permission, requestPermission] = useCameraPermissions();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const handleToken = async (data: string) => {
    if (busy) return;
    setBusy(true);
    setError(null);
    try {
      await onScanned(data.trim());
    } catch (e) {
      setError(e instanceof Error ? e.message : 'QR tekshirishda xatolik');
      setBusy(false);
    }
  };

  const onBarcodeScanned = (res: BarcodeScanningResult) => {
    if (res.data) {
      void handleToken(res.data);
    }
  };

  return (
    <Modal visible={visible} animationType="slide" onRequestClose={onClose}>
      <SafeAreaView style={styles.root}>
        <View style={styles.header}>
          <Text style={styles.title}>Dars QR kodini skanerlang</Text>
          <Button title="Yopish" variant="ghost" onPress={onClose} style={styles.closeBtn} />
        </View>

        {!permission ? (
          <View style={styles.center}>
            <Text style={styles.info}>Kamera ruxsati tekshirilmoqda...</Text>
          </View>
        ) : !permission.granted ? (
          <View style={styles.center}>
            <Text style={styles.info}>
              QR kodni skanerlash uchun iOS kamera ruxsati kerak.
            </Text>
            <Button title="Kamera ruxsatini berish" onPress={() => void requestPermission()} />
          </View>
        ) : (
          <View style={styles.cameraWrap}>
            <CameraView
              style={StyleSheet.absoluteFill}
              facing="back"
              barcodeScannerSettings={{ barcodeTypes: ['qr'] }}
              onBarcodeScanned={busy ? undefined : onBarcodeScanned}
            />
            <View style={styles.overlay}>
              <View style={styles.frame} />
              <Text style={styles.hint}>
                O'qituvchi ekranidagi QR kodni ramka ichiga joylang
              </Text>
            </View>
          </View>
        )}

        {error ? <Text style={styles.error}>{error}</Text> : null}

        {demoMode ? (
          <View style={styles.demoFooter}>
            <Text style={styles.demoNote}>
              Bitta iPhone'da sinayotgan bo'lsangiz, sinov QR kodini darhol sinashingiz mumkin:
            </Text>
            <Button
              title="Sinov QR kodi bilan tekshirish"
              variant="secondary"
              loading={busy}
              onPress={() => void handleToken(buildDemoQr().token)}
            />
          </View>
        ) : null}
      </SafeAreaView>
    </Modal>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: COLORS.dark },
  header: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    padding: 16,
  },
  title: { color: '#FFFFFF', fontSize: 17, fontWeight: '700' },
  closeBtn: { paddingVertical: 8, paddingHorizontal: 14, backgroundColor: '#1E293B', borderColor: '#334155' },
  center: { flex: 1, justifyContent: 'center', alignItems: 'center', padding: 24, gap: 16 },
  info: { color: '#E2E8F0', fontSize: 15, textAlign: 'center' },
  cameraWrap: { flex: 1, overflow: 'hidden', borderRadius: 20, margin: 16 },
  overlay: { flex: 1, justifyContent: 'center', alignItems: 'center', backgroundColor: 'rgba(0,0,0,0.28)' },
  frame: { width: 230, height: 230, borderRadius: 20, borderWidth: 3, borderColor: '#60A5FA' },
  hint: { color: '#FFFFFF', marginTop: 18, fontSize: 14, fontWeight: '600', textAlign: 'center', paddingHorizontal: 24 },
  error: { color: '#FCA5A5', textAlign: 'center', paddingHorizontal: 16, paddingBottom: 8, fontWeight: '600' },
  demoFooter: { padding: 16, gap: 8, backgroundColor: '#1E293B' },
  demoNote: { color: '#CBD5E1', fontSize: 12, textAlign: 'center' },
});
