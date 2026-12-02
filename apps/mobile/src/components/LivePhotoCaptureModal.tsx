import { CameraView, useCameraPermissions } from 'expo-camera';
import React, { useRef, useState } from 'react';
import { Modal, StyleSheet, Text, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { Button, COLORS } from './Ui';

interface Props {
  visible: boolean;
  demoMode: boolean;
  onClose: () => void;
  onCaptured: (photoUri: string) => Promise<void>;
}

/**
 * Dars boshlash rasmi qat'iyan faqat jonli kamera orqali olinadi (galereya taqiqlangan).
 */
export function LivePhotoCaptureModal({ visible, demoMode, onClose, onCaptured }: Props) {
  const [permission, requestPermission] = useCameraPermissions();
  const cameraRef = useRef<CameraView | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const capture = async () => {
    if (!cameraRef.current || busy) return;
    setBusy(true);
    setError(null);
    try {
      const pic = await cameraRef.current.takePictureAsync({ quality: 0.72 });
      if (!pic?.uri) throw new Error('Rasm olinmadi');
      await onCaptured(pic.uri);
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Rasm olishda xatolik');
      setBusy(false);
    }
  };

  return (
    <Modal visible={visible} animationType="slide" onRequestClose={onClose}>
      <SafeAreaView style={styles.root}>
        <View style={styles.header}>
          <Text style={styles.title}>Dars boshlash rasmi (jonli)</Text>
          <Button title="Yopish" variant="ghost" onPress={onClose} style={styles.closeBtn} />
        </View>

        {!permission ? (
          <View style={styles.center}>
            <Text style={styles.info}>Kamera ruxsati tekshirilmoqda...</Text>
          </View>
        ) : !permission.granted ? (
          <View style={styles.center}>
            <Text style={styles.info}>
              Darsni boshlash uchun sinf xonasini jonli suratga olish talab qilinadi.
            </Text>
            <Button title="Kamera ruxsatini berish" onPress={() => void requestPermission()} />
          </View>
        ) : (
          <View style={styles.cameraWrap}>
            <CameraView ref={cameraRef} style={StyleSheet.absoluteFill} facing="back" />
          </View>
        )}

        {error ? <Text style={styles.error}>{error}</Text> : null}

        <View style={styles.footer}>
          {permission?.granted ? (
            <Button title="Suratga olish va darsni boshlash" loading={busy} onPress={() => void capture()} />
          ) : null}
          {demoMode ? (
            <Button
              title="Sinov rejimida rasmsiz davom etish"
              variant="secondary"
              loading={busy}
              onPress={() => void onCaptured('demo://live-capture.jpg')}
            />
          ) : null}
        </View>
      </SafeAreaView>
    </Modal>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: COLORS.dark },
  header: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', padding: 16 },
  title: { color: '#FFFFFF', fontSize: 17, fontWeight: '700' },
  closeBtn: { paddingVertical: 8, paddingHorizontal: 14, backgroundColor: '#1E293B', borderColor: '#334155' },
  center: { flex: 1, justifyContent: 'center', alignItems: 'center', padding: 24, gap: 16 },
  info: { color: '#E2E8F0', fontSize: 15, textAlign: 'center' },
  cameraWrap: { flex: 1, overflow: 'hidden', borderRadius: 20, margin: 16 },
  error: { color: '#FCA5A5', textAlign: 'center', paddingHorizontal: 16, fontWeight: '600' },
  footer: { padding: 16, gap: 10 },
});
