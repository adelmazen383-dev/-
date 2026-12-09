# Thiqa Mobile — One-Click Build & Store Links Generator (Android APK + Google Play AAB + Apple iOS IPA)
$ErrorActionPreference = "Stop"
Set-Location $PSScriptRoot

Write-Host "============================================================" -ForegroundColor Green
Write-Host "  THIQA MOBILE — APPLE APP STORE & GOOGLE PLAY BUILDER" -ForegroundColor Green
Write-Host "============================================================" -ForegroundColor Green

# 1. Verify preflight
Write-Host "`n[1/5] Running release preflight checks..." -ForegroundColor Cyan
npm run release:check
if ($LASTEXITCODE -ne 0) { throw "Release preflight failed." }

# 2. Check EAS Login
Write-Host "`n[2/5] Checking Expo EAS authentication..." -ForegroundColor Cyan
$who = ""
try { $who = (npx --yes eas-cli whoami 2>$null | Out-String).Trim() } catch {}
if ([string]::IsNullOrWhiteSpace($who) -or $who -match "Not logged in") {
    Write-Host "Please sign in with your Expo account (https://expo.dev):" -ForegroundColor Yellow
    npx --yes eas-cli login
    if ($LASTEXITCODE -ne 0) { throw "EAS login cancelled or failed." }
} else {
    Write-Host "Signed in to Expo as: $who" -ForegroundColor Green
}

# 3. Ensure EAS project is initialized
Write-Host "`n[3/5] Ensuring EAS project is linked..." -ForegroundColor Cyan
$envFile = Join-Path $PSScriptRoot ".env"
if (-not (Test-Path $envFile)) {
    Copy-Item (Join-Path $PSScriptRoot ".env.example") $envFile
}
$envText = Get-Content $envFile -Raw
if ($envText -notmatch "EXPO_PUBLIC_EAS_PROJECT_ID=[0-9a-fA-F-]{10,}") {
    Write-Host "Linking project to your Expo account (eas init)..." -ForegroundColor Yellow
    npx --yes eas-cli init
}

# 4. Trigger Cloud Builds (Android APK, Google Play AAB, Apple iOS IPA)
Write-Host "`n[4/5] Building Android Testing APK (direct install)..." -ForegroundColor Cyan
npx --yes eas-cli build --platform android --profile preview-apk --non-interactive --no-wait

Write-Host "`nBuilding Google Play Production AAB + Apple App Store Production IPA..." -ForegroundColor Cyan
Write-Host "(Note: First iOS build will prompt for your Apple Developer login to auto-manage signing certs.)" -ForegroundColor Yellow
npx --yes eas-cli build --platform android --profile production --no-wait
npx --yes eas-cli build --platform ios --profile production --no-wait

# 5. Fetch & save build dashboard links
Write-Host "`n[5/5] Fetching live build download links..." -ForegroundColor Cyan
$listOut = npx --yes eas-cli build:list --limit 5 | Out-String
$linksFile = Join-Path $PSScriptRoot "BUILD_LINKS.txt"
Set-Content -Path $linksFile -Value $listOut -Encoding UTF8

Write-Host "`n============================================================" -ForegroundColor Green
Write-Host "  ALL BUILDS QUEUED ON EXPO CLOUD!" -ForegroundColor Green
Write-Host "  Build status & download links saved to: mobile\BUILD_LINKS.txt" -ForegroundColor Green
Write-Host "  When finished, submit to BOTH stores with: npm run submit:both" -ForegroundColor Green
Write-Host "============================================================`n" -ForegroundColor Green
Write-Host $listOut
