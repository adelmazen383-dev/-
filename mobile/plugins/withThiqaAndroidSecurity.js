const { withAndroidManifest } = require('expo/config-plugins');

/**
 * Enforces `android:usesCleartextTraffic="false"` in AndroidManifest.xml so all
 * production network traffic uses encrypted HTTPS (matching iOS ATS `NSAllowsArbitraryLoads: false`).
 */
function withThiqaAndroidSecurity(config) {
  return withAndroidManifest(config, (mod) => {
    const app = mod.modResults?.manifest?.application?.[0];
    if (app && app.$) {
      app.$['android:usesCleartextTraffic'] = 'false';
    }
    return mod;
  });
}

module.exports = withThiqaAndroidSecurity;
