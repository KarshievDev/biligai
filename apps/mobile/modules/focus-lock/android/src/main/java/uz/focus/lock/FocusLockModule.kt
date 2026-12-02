package uz.focus.lock

import android.app.admin.DevicePolicyManager
import android.content.Context
import android.os.SystemClock
import expo.modules.kotlin.modules.Module
import expo.modules.kotlin.modules.ModuleDefinition
import org.json.JSONObject

/**
 * Android FocusLock Expo Module (Device Owner LockTask / Accessibility fallback).
 * TODO(device-test): Real Android qurilmada dpm.isDeviceOwnerApp va AccessibilityService sinovi.
 */
class FocusLockModule : Module() {
  private val prefsName = "focus_lock_prefs"

  override fun definition() = ModuleDefinition {
    Name("FocusLock")

    AsyncFunction("prepare") {
      val ctx = appContext.reactContext ?: return@AsyncFunction mapOf(
        "enforcementMode" to "NONE",
        "capabilities" to emptyMap<String, Any>()
      )
      val dpm = ctx.getSystemService(Context.DEVICE_POLICY_SERVICE) as? DevicePolicyManager
      val isOwner = dpm?.isDeviceOwnerApp(ctx.packageName) == true
      val mode = if (isOwner) "ANDROID_DEVICE_OWNER" else "NONE"
      mapOf(
        "enforcementMode" to mode,
        "capabilities" to mapOf("deviceOwner" to isOwner)
      )
    }

    AsyncFunction("engage") { policyJson: String, signature: String ->
      val ctx = appContext.reactContext
        ?: return@AsyncFunction mapOf("ok" to false, "enforcementMode" to "NONE", "error" to "Context yo'q")
      try {
        val obj = JSONObject(policyJson)
        val remainingMs = obj.optLong("remaining_ms", 0L).coerceAtLeast(0L)
        val unlockElapsed = SystemClock.elapsedRealtime() + remainingMs

        ctx.getSharedPreferences(prefsName, Context.MODE_PRIVATE).edit()
          .putString("policyJson", policyJson)
          .putString("signature", signature)
          .putLong("unlockAtElapsed", unlockElapsed)
          .apply()

        val dpm = ctx.getSystemService(Context.DEVICE_POLICY_SERVICE) as? DevicePolicyManager
        val isOwner = dpm?.isDeviceOwnerApp(ctx.packageName) == true
        // TODO(device-test): Mode A (startLockTask) va Mode B (AccessibilityService + AlarmManager fail-safe) ni yoqish
        val mode = if (isOwner) "ANDROID_DEVICE_OWNER" else "ANDROID_ACCESSIBILITY"
        mapOf("ok" to true, "enforcementMode" to mode)
      } catch (e: Exception) {
        // Fail-safe: xatolik bo'lsa ochiq holatda qoldiramiz
        ctx.getSharedPreferences(prefsName, Context.MODE_PRIVATE).edit().clear().apply()
        mapOf("ok" to false, "enforcementMode" to "NONE", "error" to (e.message ?: "Xatolik"))
      }
    }

    AsyncFunction("disengage") { _: String ->
      val ctx = appContext.reactContext
      ctx?.getSharedPreferences(prefsName, Context.MODE_PRIVATE)?.edit()?.clear()?.apply()
      // TODO(device-test): stopLockTask() va AlarmManager fail-safe taymerini bekor qilish
      mapOf("ok" to true)
    }

    AsyncFunction("getState") {
      val ctx = appContext.reactContext
        ?: return@AsyncFunction mapOf("phase" to "IDLE", "remainingMs" to 0L)
      val prefs = ctx.getSharedPreferences(prefsName, Context.MODE_PRIVATE)
      val unlockAt = prefs.getLong("unlockAtElapsed", 0L)
      val rem = (unlockAt - SystemClock.elapsedRealtime()).coerceAtLeast(0L)
      if (unlockAt == 0L || rem <= 0L) {
        prefs.edit().clear().apply()
        return@AsyncFunction mapOf("phase" to "IDLE", "remainingMs" to 0L)
      }
      mapOf("phase" to "LOCKED", "remainingMs" to rem)
    }

    AsyncFunction("syncTime") { _: Long ->
      // Monotonic SystemClock.elapsedRealtime() ofseti keyingi bosqichda saqlanadi
    }
  }
}
