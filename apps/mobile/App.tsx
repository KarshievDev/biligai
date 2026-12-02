import { StatusBar } from 'expo-status-bar';
import React, { useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { SafeAreaProvider, SafeAreaView } from 'react-native-safe-area-context';
import { COLORS, Loader } from './src/components/Ui';
import { AdminScreen } from './src/screens/AdminScreen';
import { LearnerScreen } from './src/screens/LearnerScreen';
import { LoginScreen } from './src/screens/LoginScreen';
import { ParentScreen } from './src/screens/ParentScreen';
import { RegisterScreen } from './src/screens/RegisterScreen';
import { StudentScreen } from './src/screens/StudentScreen';
import { TeacherScreen } from './src/screens/TeacherScreen';
import { TeacherWebNoticeScreen } from './src/screens/TeacherWebNoticeScreen';
import { AuthProvider, useAuth } from './src/state/AuthContext';

function RootNavigator() {
  const { ready, user, linkedFrom, leaveLinked } = useAuth();
  const [registering, setRegistering] = useState(false);

  if (!ready) {
    return <Loader brand text="Ilova ochilmoqda…" />;
  }

  if (!user) {
    return registering ? (
      <RegisterScreen onBack={() => setRegistering(false)} />
    ) : (
      <LoginScreen onRegister={() => setRegistering(true)} />
    );
  }

  if (user.role === 'LEARNER') {
    return <LearnerScreen />;
  }

  let screen: React.ReactNode;
  if (user.role === 'ADMIN') {
    screen = <AdminScreen />;
  } else if (user.role === 'TEACHER') {
    // Markazga bog'lanmagan o'qituvchi: boshqaruv veb-panelda
    screen = user.centerId ? <TeacherScreen /> : <TeacherWebNoticeScreen />;
  } else if (user.role === 'PARENT') {
    screen = <ParentScreen />;
  } else {
    screen = <StudentScreen />;
  }

  // Darsxonam orqali kirilgan markaz hisobi: mustaqil hisobga qaytish paneli
  if (linkedFrom) {
    return (
      <SafeAreaView style={styles.linkedRoot} edges={['top']}>
        <Pressable onPress={() => void leaveLinked()} style={styles.linkedBar}>
          <Text style={styles.linkedText}>← Darsxonamga qaytish</Text>
        </Pressable>
        <View style={styles.flex}>{screen}</View>
      </SafeAreaView>
    );
  }
  return <>{screen}</>;
}

export default function App() {
  return (
    <SafeAreaProvider>
      <AuthProvider>
        <StatusBar style="dark" />
        <RootNavigator />
      </AuthProvider>
    </SafeAreaProvider>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1 },
  linkedRoot: { flex: 1, backgroundColor: COLORS.primary },
  linkedBar: { paddingVertical: 10, paddingHorizontal: 16, backgroundColor: COLORS.primary },
  linkedText: { color: '#FFFFFF', fontWeight: '700', fontSize: 14 },
});
