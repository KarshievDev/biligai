import ExpoModulesCore
import Foundation
import CryptoKit

#if canImport(FamilyControls) && canImport(ManagedSettings) && canImport(DeviceActivity)
import FamilyControls
import ManagedSettings
import DeviceActivity
#endif

/**
 * iOS FocusLock Expo Module (Screen Time API / FamilyControls).
 * Eslatma: FamilyControls entitlement Apple'dan alohida tasdiq va real iPhone qurilma talab qiladi.
 */
public class FocusLockModule: Module {
  private let suiteName = "group.uz.focus.srm.mobile"
  private let lockKey = "focus_lock_state_v1"

  public func definition() -> ModuleDefinition {
    Name("FocusLock")

    AsyncFunction("prepare") { () -> [String: Any] in
      var mode = "NONE"
      var authorized = false
      #if canImport(FamilyControls)
      if #available(iOS 16.0, *) {
        // TODO(device-test): real iPhone'da FamilyControls ruxsatini sinash
        authorized = AuthorizationCenter.shared.authorizationStatus == .approved
        mode = authorized ? "IOS_SCREENTIME" : "NONE"
      }
      #endif
      return [
        "enforcementMode": mode,
        "capabilities": ["familyControlsAuthorized": authorized]
      ]
    }

    AsyncFunction("engage") { (policyJson: String, signature: String) -> [String: Any] in
      guard let data = policyJson.data(using: .utf8),
            let obj = try? JSONSerialization.jsonObject(with: data) as? [String: Any],
            let remainingMs = obj["remaining_ms"] as? Double else {
        return ["ok": false, "enforcementMode": "NONE", "error": "Policy JSON yaroqsiz"]
      }

      let unlockAt = Date().addingTimeInterval(max(0, remainingMs / 1000.0))
      UserDefaults(suiteName: self.suiteName)?.set([
        "policyJson": policyJson,
        "signature": signature,
        "unlockAtMs": unlockAt.timeIntervalSince1970 * 1000.0
      ], forKey: self.lockKey)

      #if canImport(ManagedSettings) && canImport(DeviceActivity)
      if #available(iOS 16.0, *) {
        do {
          // TODO(device-test): ManagedSettingsStore va DeviceActivityMonitorExtension bilan real iPhone'da tekshirish
          let store = ManagedSettingsStore()
          store.shield.applicationCategories = .all(except: [])
          store.shield.webDomainCategories = .all()

          let cal = Calendar.current
          let startComp = cal.dateComponents([.hour, .minute, .second], from: Date())
          let endComp = cal.dateComponents([.hour, .minute, .second], from: unlockAt)
          let schedule = DeviceActivitySchedule(intervalStart: startComp, intervalEnd: endComp, repeats: false)
          try DeviceActivityCenter().startMonitoring(DeviceActivityName("focus.lesson"), during: schedule)
          return ["ok": true, "enforcementMode": "IOS_SCREENTIME"]
        } catch {
          // Fail-safe: xato bo'lsa barcha cheklovlarni darhol tozalaymiz
          ManagedSettingsStore().clearAllSettings()
          return ["ok": false, "enforcementMode": "NONE", "error": error.localizedDescription]
        }
      }
      #endif
      return ["ok": false, "enforcementMode": "NONE", "error": "iOS 16+ FamilyControls talab qilinadi"]
    }

    AsyncFunction("disengage") { (_: String) -> [String: Any] in
      #if canImport(ManagedSettings) && canImport(DeviceActivity)
      if #available(iOS 16.0, *) {
        ManagedSettingsStore().clearAllSettings()
        DeviceActivityCenter().stopMonitoring([DeviceActivityName("focus.lesson")])
      }
      #endif
      UserDefaults(suiteName: self.suiteName)?.removeObject(forKey: self.lockKey)
      return ["ok": true]
    }

    AsyncFunction("getState") { () -> [String: Any] in
      guard let dict = UserDefaults(suiteName: self.suiteName)?.dictionary(forKey: self.lockKey),
            let unlockAtMs = dict["unlockAtMs"] as? Double else {
        return ["phase": "IDLE", "remainingMs": 0]
      }
      let rem = max(0, unlockAtMs - Date().timeIntervalSince1970 * 1000.0)
      if rem <= 0 {
        #if canImport(ManagedSettings)
        if #available(iOS 16.0, *) {
          ManagedSettingsStore().clearAllSettings()
        }
        #endif
        UserDefaults(suiteName: self.suiteName)?.removeObject(forKey: self.lockKey)
        return ["phase": "IDLE", "remainingMs": 0]
      }
      return ["phase": "LOCKED", "remainingMs": rem]
    }

    AsyncFunction("syncTime") { (_: Double) in
      // TODO(device-test): kern.boottime + systemUptime bilan server offset saqlash
    }
  }
}
