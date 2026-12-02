const { withAndroidManifest, withEntitlementsPlist } = require('@expo/config-plugins');

/**
 * FocusLock Config Plugin:
 * - iOS: App Group va Family Controls entitlement qo'shadi (EAS Build / Xcode prebuild uchun).
 * - Android: Kiosk / Overlay / Boot / Exact Alarm ruxsatlarini manifestga qo'shadi.
 */
module.exports = function withFocusLock(config) {
  config = withEntitlementsPlist(config, (cfg) => {
    cfg.modResults['com.apple.developer.family-controls'] = true;
    cfg.modResults['com.apple.security.application-groups'] = ['group.uz.focus.srm.mobile'];
    return cfg;
  });

  config = withAndroidManifest(config, (cfg) => {
    const manifest = cfg.modResults.manifest;
    const needed = [
      'android.permission.SYSTEM_ALERT_WINDOW',
      'android.permission.RECEIVE_BOOT_COMPLETED',
      'android.permission.SCHEDULE_EXACT_ALARM',
      'android.permission.ACCESS_NOTIFICATION_POLICY',
      'android.permission.FOREGROUND_SERVICE',
    ];
    manifest['uses-permission'] = manifest['uses-permission'] || [];
    for (const perm of needed) {
      const exists = manifest['uses-permission'].some((p) => p.$?.['android:name'] === perm);
      if (!exists) {
        manifest['uses-permission'].push({ $: { 'android:name': perm } });
      }
    }
    return cfg;
  });

  return config;
};
