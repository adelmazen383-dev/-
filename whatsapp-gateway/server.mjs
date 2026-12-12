import http from 'node:http';
import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import {
    makeWASocket,
    Browsers,
    DisconnectReason,
    fetchLatestBaileysVersion,
    makeCacheableSignalKeyStore,
    useMultiFileAuthState,
} from '@whiskeysockets/baileys';
import QRCode from 'qrcode';
import pino from 'pino';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);

const HOST = process.env.WHATSAPP_GATEWAY_HOST || '127.0.0.1';
const PORT = Number(process.env.WHATSAPP_GATEWAY_PORT || 3001);
const AUTH_DIR = path.join(__dirname, 'auth_info');
const SECRET_FILE = path.join(__dirname, '.gateway-secret');

const logger = pino({ level: process.env.WA_LOG_LEVEL || 'warn' });

function ensureSecret() {
    if (process.env.WHATSAPP_BRIDGE_SECRET && process.env.WHATSAPP_BRIDGE_SECRET.trim() !== '') {
        return process.env.WHATSAPP_BRIDGE_SECRET.trim();
    }
    if (fs.existsSync(SECRET_FILE)) {
        const existing = fs.readFileSync(SECRET_FILE, 'utf8').trim();
        if (existing.length >= 16) {
            return existing;
        }
    }
    const generated = crypto.randomBytes(32).toString('hex');
    fs.writeFileSync(SECRET_FILE, generated, { mode: 0o600 });
    return generated;
}

function getActiveSecret() {
    if (process.env.WHATSAPP_BRIDGE_SECRET && process.env.WHATSAPP_BRIDGE_SECRET.trim() !== '') {
        return process.env.WHATSAPP_BRIDGE_SECRET.trim();
    }
    if (fs.existsSync(SECRET_FILE)) {
        const val = fs.readFileSync(SECRET_FILE, 'utf8').trim();
        if (val.length >= 16) {
            return val;
        }
    }
    return ensureSecret();
}

function verifySecret(provided) {
    const expected = getActiveSecret();
    if (typeof provided !== 'string' || provided.length === 0) {
        return false;
    }
    const a = Buffer.from(provided, 'utf8');
    const b = Buffer.from(expected, 'utf8');
    if (a.length !== b.length) {
        return false;
    }
    return crypto.timingSafeEqual(a, b);
}

// ─── Gateway Runtime State ──────────────────────────────────────────────────
let sock = null;
let state = 'disconnected'; // disconnected | connecting | qr_ready | connected
let qrDataUrl = null;
let qrUpdatedAt = null;
let connectedPhone = null;
let connectedName = null;
let lastError = null;
let reconnectTimer = null;
let isStarting = false;

function clearReconnectTimer() {
    if (reconnectTimer) {
        clearTimeout(reconnectTimer);
        reconnectTimer = null;
    }
}

function removeAuthFolder() {
    try {
        if (fs.existsSync(AUTH_DIR)) {
            fs.rmSync(AUTH_DIR, { recursive: true, force: true });
        }
    } catch (err) {
        console.error('[WA-Gateway] Failed clearing auth_info:', err.message);
    }
}

async function startSocket() {
    if (isStarting) {
        return;
    }
    isStarting = true;
    clearReconnectTimer();

    try {
        if (sock) {
            try {
                sock.ev.removeAllListeners();
                sock.end?.();
            } catch (_) {
                // ignore cleanup errors
            }
            sock = null;
        }

        state = 'connecting';
        lastError = null;
        qrDataUrl = null;

        fs.mkdirSync(AUTH_DIR, { recursive: true });
        const { state: authState, saveCreds } = await useMultiFileAuthState(AUTH_DIR);

        let version;
        try {
            const latest = await fetchLatestBaileysVersion();
            version = latest.version;
        } catch (_) {
            version = [2, 3000, 1015901307];
        }

        const nextSock = makeWASocket({
            version,
            auth: {
                creds: authState.creds,
                keys: makeCacheableSignalKeyStore(authState.keys, logger),
            },
            logger,
            browser: Browsers.ubuntu('Chrome'),
            markOnlineOnConnect: false,
            syncFullHistory: false,
            connectTimeoutMs: 30000,
            defaultQueryTimeoutMs: 20000,
        });

        sock = nextSock;

        nextSock.ev.on('creds.update', saveCreds);

        nextSock.ev.on('connection.update', async (update) => {
            if (sock !== nextSock) {
                return; // stale socket event
            }

            const { connection, lastDisconnect, qr } = update;

            if (qr) {
                try {
                    qrDataUrl = await QRCode.toDataURL(qr, {
                        width: 300,
                        margin: 2,
                        color: { dark: '#064e3b', light: '#ffffff' },
                    });
                    qrUpdatedAt = new Date().toISOString();
                    state = 'qr_ready';
                    lastError = null;
                    console.log('[WA-Gateway] QR ready — open Admin -> WhatsApp Settings to scan.');
                } catch (qrErr) {
                    lastError = 'QR generation failed: ' + qrErr.message;
                }
            }

            if (connection === 'open') {
                state = 'connected';
                qrDataUrl = null;
                qrUpdatedAt = null;
                lastError = null;
                const rawJid = nextSock.user?.id || '';
                connectedPhone = rawJid.split(':')[0].split('@')[0] || null;
                connectedName = nextSock.user?.name || null;
                console.log(`[WA-Gateway] Connected as +${connectedPhone || 'unknown'} (${connectedName || 'Admin'})`);
            }

            if (connection === 'close') {
                const statusCode = lastDisconnect?.error?.output?.statusCode;
                const errMsg = lastDisconnect?.error?.message || '';
                const loggedOut = statusCode === DisconnectReason.loggedOut || statusCode === 401;

                connectedPhone = null;
                connectedName = null;
                qrDataUrl = null;

                if (loggedOut) {
                    state = 'disconnected';
                    lastError = 'تم تسجيل الخروج من واتساب. اضغط «توليد رمز QR جديد» لإعادة الربط.';
                    removeAuthFolder();
                    console.log('[WA-Gateway] Logged out by WhatsApp; cleared saved session.');
                } else {
                    state = 'connecting';
                    lastError = errMsg || 'انقطع الاتصال مؤقتاً، جارٍ إعادة الاتصال تلقائياً...';
                    console.log(`[WA-Gateway] Disconnected (code=${statusCode}). Reconnecting in 4s...`);
                    clearReconnectTimer();
                    reconnectTimer = setTimeout(() => {
                        startSocket().catch((e) => {
                            lastError = e.message;
                            state = 'disconnected';
                        });
                    }, 4000);
                }
            }
        });
    } catch (err) {
        state = 'disconnected';
        lastError = err.message || 'تعذر بدء اتصال واتساب.';
        console.error('[WA-Gateway] Startup error:', err);
    } finally {
        isStarting = false;
    }
}

async function logoutSocket() {
    clearReconnectTimer();
    try {
        if (sock) {
            await sock.logout().catch(() => {});
            sock.ev.removeAllListeners();
            sock.end?.();
            sock = null;
        }
    } catch (_) {
        // ignore
    }
    removeAuthFolder();
    state = 'disconnected';
    qrDataUrl = null;
    qrUpdatedAt = null;
    connectedPhone = null;
    connectedName = null;
    lastError = null;
}

function normalizeDigits(raw) {
    return String(raw || '').replace(/[^0-9]/g, '');
}

async function sendTextMessage(toRaw, text) {
    if (state !== 'connected' || !sock) {
        const err = new Error('بوابة الواتساب المدمجة غير متصلة حالياً. يرجى مسح رمز QR من صفحة إعدادات الواتساب أولاً.');
        err.statusCode = 503;
        throw err;
    }

    const digits = normalizeDigits(toRaw);
    if (digits.length < 9 || digits.length > 16) {
        const err = new Error('رقم واتساب العميل غير صالح.');
        err.statusCode = 422;
        throw err;
    }

    if (typeof text !== 'string' || text.trim() === '') {
        const err = new Error('نص الرسالة فارغ.');
        err.statusCode = 422;
        throw err;
    }

    let targetJid = `${digits}@s.whatsapp.net`;

    // Verify WhatsApp registration & resolve canonical JID when possible
    try {
        const results = await sock.onWhatsApp(digits);
        if (Array.isArray(results) && results.length > 0) {
            const first = results[0];
            if (first.exists === false) {
                const err = new Error(`الرقم (+${digits}) غير مسجل على تطبيق واتساب.`);
                err.statusCode = 422;
                throw err;
            }
            if (first.jid) {
                targetJid = first.jid;
            }
        }
    } catch (checkErr) {
        if (checkErr.statusCode === 422) {
            throw checkErr;
        }
        // If onWhatsApp query temporarily fails, proceed with direct standard JID
    }

    const sent = await sock.sendMessage(targetJid, { text: text.trim() });

    return {
        ok: true,
        message_id: sent?.key?.id || null,
        to: digits,
        jid: targetJid,
    };
}

// ─── Minimal Hardened Local HTTP Server ─────────────────────────────────────
function readJsonBody(req) {
    return new Promise((resolve, reject) => {
        const chunks = [];
        let totalBytes = 0;
        req.on('data', (chunk) => {
            totalBytes += chunk.length;
            if (totalBytes > 64 * 1024) {
                reject(new Error('Payload too large'));
                req.destroy();
                return;
            }
            chunks.push(chunk);
        });
        req.on('end', () => {
            if (chunks.length === 0) {
                resolve({});
                return;
            }
            try {
                resolve(JSON.parse(Buffer.concat(chunks).toString('utf8')));
            } catch (_) {
                reject(new Error('Invalid JSON payload'));
            }
        });
        req.on('error', reject);
    });
}

function sendJson(res, statusCode, data) {
    const body = JSON.stringify(data);
    res.writeHead(statusCode, {
        'Content-Type': 'application/json; charset=utf-8',
        'Content-Length': Buffer.byteLength(body),
        'Cache-Control': 'no-store',
    });
    res.end(body);
}

const server = http.createServer(async (req, res) => {
    const urlPath = (req.url || '/').split('?')[0];

    if (req.method === 'GET' && urlPath === '/health') {
        return sendJson(res, 200, { ok: true, state });
    }

    const providedSecret = req.headers['x-gateway-secret'];
    if (!verifySecret(typeof providedSecret === 'string' ? providedSecret : '')) {
        return sendJson(res, 401, { ok: false, error: 'Unauthorized gateway secret.' });
    }

    try {
        if (req.method === 'GET' && urlPath === '/status') {
            return sendJson(res, 200, {
                ok: true,
                state,
                qr_data_url: qrDataUrl,
                qr_updated_at: qrUpdatedAt,
                connected_phone: connectedPhone,
                connected_name: connectedName,
                last_error: lastError,
            });
        }

        if (req.method === 'POST' && urlPath === '/connect') {
            if (state !== 'connected') {
                await startSocket();
            }
            return sendJson(res, 200, {
                ok: true,
                state,
                qr_data_url: qrDataUrl,
                connected_phone: connectedPhone,
                connected_name: connectedName,
                last_error: lastError,
            });
        }

        if (req.method === 'POST' && urlPath === '/logout') {
            await logoutSocket();
            return sendJson(res, 200, { ok: true, state });
        }

        if (req.method === 'POST' && urlPath === '/send') {
            const body = await readJsonBody(req);
            const result = await sendTextMessage(body.to || body.phone, body.message || body.text || body.body);
            return sendJson(res, 200, result);
        }

        return sendJson(res, 404, { ok: false, error: 'Not found' });
    } catch (err) {
        console.error('[WA-Gateway] HTTP handler error:', err);
        const status = err.statusCode || 500;
        return sendJson(res, status, {
            ok: false,
            error: err.message || 'Internal gateway error',
        });
    }
});

ensureSecret();

server.listen(PORT, HOST, () => {
    console.log(`[WA-Gateway] Listening strictly on http://${HOST}:${PORT}`);
    // Auto-start connection if credentials already exist OR immediately generate first QR
    startSocket().catch((err) => {
        lastError = err.message;
        state = 'disconnected';
    });
});

process.on('SIGINT', () => {
    clearReconnectTimer();
    server.close(() => process.exit(0));
});
process.on('SIGTERM', () => {
    clearReconnectTimer();
    server.close(() => process.exit(0));
});
