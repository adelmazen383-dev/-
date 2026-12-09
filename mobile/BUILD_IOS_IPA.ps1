# Thiqa Mobile — Clean 1.8 MB Interactive iOS App Store IPA Builder (Apple Developer Login)
$ErrorActionPreference = "Stop"

$mobile = $PSScriptRoot
$clean  = Join-Path $env:TEMP "thiqa_eas_ios_stage"
if (Test-Path $clean) {
    $nmOld = Join-Path $clean "node_modules"
    if (Test-Path $nmOld) { cmd /c rmdir "$nmOld" }
    Remove-Item $clean -Recurse -Force
}
New-Item -ItemType Directory -Path $clean -Force | Out-Null

$items = @("app","src","assets","plugins","app.config.ts","eas.json","package.json","package-lock.json","tsconfig.json",".npmrc",".easignore")
foreach ($it in $items) {
    Copy-Item (Join-Path $mobile $it) (Join-Path $clean $it) -Recurse -Force
}
cmd /c mklink /J "$(Join-Path $clean 'node_modules')" "$(Join-Path $mobile 'node_modules')" | Out-Null

Set-Location $clean
$env:EAS_NO_VCS = "1"
$env:EAS_BUILD_NO_EXPO_GO_WARNING = "true"

Write-Host "============================================================" -ForegroundColor Green
Write-Host "  THIQA iOS PRODUCTION IPA BUILD (Apple App Store)" -ForegroundColor Green
Write-Host "  Sign in with your Apple Developer account when prompted." -ForegroundColor Yellow
Write-Host "============================================================" -ForegroundColor Green

npx --yes eas-cli build --platform ios --profile production
