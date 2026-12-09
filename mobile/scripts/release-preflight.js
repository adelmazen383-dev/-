#!/usr/bin/env node
/**
 * Thiqa Joint Apple App Store + Google Play Store Release Preflight Checker.
 * Run via: `npm run release:check`
 */
const { execSync } = require('child_process');
const fs = require('fs');
const path = require('path');

const mobileRoot = path.resolve(__dirname, '..');

function run(label, cmd) {
  process.stdout.write(`\n[CHECK] ${label}...\n`);
  execSync(cmd, { cwd: mobileRoot, stdio: 'inherit' });
}

function assertFile(relPath) {
  const full = path.join(mobileRoot, relPath);
  if (!fs.existsSync(full)) {
    throw new Error(`Missing required release artifact: ${relPath}`);
  }
  return full;
}

try {
  // 1. Strict TypeScript check
  run('TypeScript strict typecheck', 'npm run typecheck');

  // 2. Full Jest suite (includes Secret Leak Guard + Apple App Store + Google Play Store guards)
  run('Jest unit, security, Apple & Google Play guards', 'npm test -- --verbose');

  // 3. Verify Expo config resolves cleanly (cross-platform)
  process.stdout.write('\n[CHECK] Expo public config resolution...\n');
  execSync('npx expo config --type public', { cwd: mobileRoot, stdio: 'pipe' });
  console.log('Expo public config resolved cleanly.');

  // 4. Verify required store graphic assets exist
  assertFile('assets/icon.png');
  assertFile('assets/adaptive-icon.png');
  assertFile('assets/splash-icon.png');
  assertFile('assets/notification-icon.png');
  assertFile('store-assets/google-play/play-icon-512x512.png');
  assertFile('store-assets/google-play/feature-graphic-1024x500.png');
  assertFile('store-assets/STORE_LISTING_AR_EN.md');
  assertFile('eas.json');

  console.log('\n============================================================');
  console.log('  THIQA MOBILE RELEASE PREFLIGHT: ALL CHECKS PASSED (100%)');
  console.log('  Ready for Apple App Store (iOS) & Google Play (Android)');
  console.log('============================================================\n');
  console.log('Next build commands (using your Expo / Apple / Google accounts):');
  console.log('  1) eas login && eas init');
  console.log('  2) npm run build:both         (builds iOS IPA + Android AAB)');
  console.log('  3) npm run build:android:apk  (optional direct-install QA APK)');
  console.log('  4) eas submit --platform all --profile production\n');
} catch (err) {
  console.error('\n[PREFLIGHT FAILED]', err.message || err);
  process.exit(1);
}
