# Thiqa Self-Hosted WhatsApp Gateway (`whatsapp-gateway`)

Free, zero-subscription WhatsApp bridge powered by **Baileys v7** (`@whiskeysockets/baileys`) that lets Laravel automatically send confidential 6-digit attendance verification codes directly to Saudi customers' WhatsApp numbers right when an invoice is issued.

## Security
- Listens strictly on `127.0.0.1:3001` (never exposed publicly).
- Authenticates every request via `X-Gateway-Secret` (auto-generated into `.gateway-secret` and auto-read by Laravel).
- Session files (`auth_info/`) and `.gateway-secret` are git-ignored.

## 1. Local Testing (Windows / macOS / Linux)
```bash
cd whatsapp-gateway
npm install
npm start
```
Then open Admin Panel -> **إعدادات الواتساب والتحقق** (`/admin/service-providers/whatsapp-settings`), and scan the live QR code once from the Admin's WhatsApp phone (**Linked Devices -> Link a Device**).

## 2. Production VPS Deployment (PM2 + Laravel Scheduler — Runs 24/7)
```bash
# 1. Run additive migrations and refresh caches
php artisan migrate --force
php artisan optimize:clear
php artisan config:cache
php artisan route:cache

# 2. Install & run WhatsApp Gateway 24/7 via PM2
cd whatsapp-gateway
npm install --omit=dev
npm install -g pm2
pm2 start ecosystem.config.cjs
pm2 save
pm2 startup
```

### Ensure Laravel Scheduler Cron Is Active (for Auto-Retries & Health Alerts)
```cron
* * * * * cd /path/to/thiqa && php artisan schedule:run >> /dev/null 2>&1
```
This automatically runs:
- `whatsapp:retry-attendance-codes` (every minute — retries transient failures up to 3 times: 30s -> 2m -> 5m)
- `whatsapp:monitor-health` (every 5 minutes — checks gateway status and alerts admins by email if disconnected)

### Useful PM2 Commands
- `pm2 status`
- `pm2 logs thiqa-whatsapp-gateway`
- `pm2 restart thiqa-whatsapp-gateway`
