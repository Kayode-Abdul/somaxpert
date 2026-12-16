/**
 * somaXpert LIMS – Electron main process
 *
 * Runs the bundled PHP 8.3 binary as a local web server (php -S) and points a
 * BrowserWindow at it. This file is written defensively because every failure
 * here (port clash, orphaned php.exe, uncaught JS error) previously forced a rebuild.
 *
 * Hardening summary:
 *  - Global uncaughtException / unhandledRejection handlers -> logged + friendly dialog
 *    (no more raw "A JavaScript error occurred in the main process" popups).
 *  - Port: sticky (same port every launch so cookies/localStorage survive), verified by
 *    BOTH a bind test and a connect test, and automatic retry if PHP fails to bind.
 *  - Orphans: PID file + stale-process cleanup at startup, process-tree kill on quit
 *    (taskkill /T /F on Windows), so php.exe never keeps the port or SQLite locked.
 *  - Readiness probe against Laravel's /up health route, splash window while booting.
 *  - PHP binary resolved from resources/php (extraResources) with vendor fallback (dev).
 *  - Desktop env is forced explicitly so the bundled cloud .env can't leak in
 *    (MySQL, database sessions, queue, Vite dev server, cached config).
 */
const { app, BrowserWindow, dialog, shell, Menu, ipcMain, safeStorage } = require('electron');
const { spawn, spawnSync } = require('child_process');
const path = require('path');
const http = require('http');
const net = require('net');
const fs = require('fs');
const os = require('os');
const crypto = require('crypto');

// ───────────────────────────── constants ─────────────────────────────
const PREFERRED_PORT = 8000;
const PORT_SCAN_LIMIT = 50;           // try 8000..8049
const MAX_BIND_RETRIES = 5;           // respawn PHP on a new port if bind fails
const STARTUP_TIMEOUT_MS = 180000;    // slow Windows PCs + first-run migrations
const SYNC_INTERVAL_MS = 180000;      // 3 min background sync (avoids thrashing single-threaded Windows PHP)
const SUBSCRIPTION_CHECK_MS = 3600000;
const isWin = process.platform === 'win32';
if (isWin) {
    app.setAppUserModelId('com.labcheckhub.somaxpert');
}

// Sanctum tokens accidentally shipped inside v1.9.0 installers (storage/sync_token.txt).
// Any install still carrying them is reset so it can never sync against another lab.
const LEAKED_SYNC_TOKEN_IDS = ['526', '129'];

// ───────────────────────────── state ─────────────────────────────
let mainWindow = null;
let splashWindow = null;
let phpProcess = null;
let phpCommand = null;
let phpEnv = null;
let caBundlePath = null;
let PORT = PREFERRED_PORT;
let serverReady = false;
let startupTimer = null;
let isQuitting = false;
let syncTimer = null;
let subscriptionTimer = null;
let instrumentWatchTimer = null;
let desktopIngestToken = null;
let controlServer = null;
let controlPort = null;
const instrumentSeenFiles = new Map(); // path -> mtimeMs
let syncProcess = null;
let fatalShown = false;

const userData = () => app.getPath('userData');
const logPath = () => path.join(userData(), 'php_server.log');
const pidFile = () => path.join(userData(), 'php_server.pid');
const portFile = () => path.join(userData(), 'last_port');

function log(line) {
    try {
        fs.mkdirSync(userData(), { recursive: true });
        fs.appendFileSync(logPath(), `[${new Date().toISOString()}] ${line}\n`);
    } catch (e) { /* logging must never throw */ }
}

// ───────────────────────────── global error safety net ─────────────────────────────
function showFatal(title, message) {
    if (fatalShown) return;
    fatalShown = true;
    log(`[FATAL] ${title}: ${message}`);
    try {
        if (app.isReady()) {
            const choice = dialog.showMessageBoxSync({
                type: 'error',
                title,
                message: title,
                detail: `${message}\n\nLog file: ${logPath()}`,
                buttons: ['Quit', 'Open Log Folder'],
                defaultId: 0,
                cancelId: 0,
                noLink: true
            });
            if (choice === 1) shell.openPath(userData());
        } else {
            dialog.showErrorBox(title, `${message}\n\nLog file: ${logPath()}`);
        }
    } catch (e) { /* ignore */ }
    shutdown();
    app.exit(1);
}

process.on('uncaughtException', (err) => {
    log(`[UNCAUGHT_EXCEPTION] ${err && err.stack ? err.stack : err}`);
    // Before the UI is up a crash is fatal; afterwards keep the app alive and just log.
    if (!serverReady) {
        showFatal('somaXpert failed to start', err && err.message ? err.message : String(err));
    }
});

process.on('unhandledRejection', (reason) => {
    log(`[UNHANDLED_REJECTION] ${reason && reason.stack ? reason.stack : reason}`);
});

// ───────────────────────────── process helpers ─────────────────────────────
function killTree(pid) {
    if (!pid) return;
    try {
        if (isWin) {
            spawnSync('taskkill', ['/pid', String(pid), '/T', '/F'], { windowsHide: true, timeout: 10000 });
        } else {
            try { process.kill(-pid, 'SIGTERM'); } catch (e) { process.kill(pid, 'SIGTERM'); }
        }
    } catch (e) { /* already gone */ }
}

function isOurPhpProcess(pid) {
    try {
        if (isWin) {
            const r = spawnSync('tasklist', ['/FI', `PID eq ${pid}`, '/FO', 'CSV', '/NH'], { windowsHide: true, timeout: 10000 });
            return /php\.exe/i.test((r.stdout || '').toString());
        }
        const r = spawnSync('ps', ['-p', String(pid), '-o', 'command='], { timeout: 5000 });
        const cmd = (r.stdout || '').toString();
        return /php/.test(cmd) && /server\.php/.test(cmd);
    } catch (e) {
        return false;
    }
}

/** Kill a php server left behind by a crashed/force-closed previous session. */
function cleanupStaleServer() {
    try {
        if (!fs.existsSync(pidFile())) return;
        const pid = parseInt(fs.readFileSync(pidFile(), 'utf8'), 10);
        if (pid && isOurPhpProcess(pid)) {
            log(`[CLEANUP] Killing stale PHP server from previous session (pid ${pid})`);
            killTree(pid);
        }
        fs.unlinkSync(pidFile());
    } catch (e) {
        log(`[CLEANUP] ${e.message}`);
    }
}

function shutdown() {
    if (syncTimer) { clearInterval(syncTimer); syncTimer = null; }
    if (subscriptionTimer) { clearInterval(subscriptionTimer); subscriptionTimer = null; }
    if (instrumentWatchTimer) { clearInterval(instrumentWatchTimer); instrumentWatchTimer = null; }
    if (controlServer) { try { controlServer.close(); } catch (e) { /* ignore */ } controlServer = null; }
    if (syncProcess && syncProcess.exitCode === null) killTree(syncProcess.pid);
    if (phpProcess && phpProcess.exitCode === null) {
        killTree(phpProcess.pid);
    }
    try { fs.unlinkSync(pidFile()); } catch (e) { /* ignore */ }
}

/**
 * Seal a secret at rest using OS-level encryption (Windows DPAPI / macOS Keychain via Electron safeStorage).
 * Transparently migrates any legacy plaintext .txt secret file and deletes it from disk.
 */
function ensureSealedSecret(storagePath, encName, legacyName, generator, fallbackMigrator = null) {
    const encFile = path.join(storagePath, encName);
    const legacyFile = path.join(storagePath, legacyName);
    const canEncrypt = safeStorage && typeof safeStorage.isEncryptionAvailable === 'function' && safeStorage.isEncryptionAvailable();

    // 1. Prefer OS-encrypted .enc file
    if (canEncrypt && fs.existsSync(encFile)) {
        try {
            const buf = fs.readFileSync(encFile);
            const decrypted = safeStorage.decryptString(buf).trim();
            if (decrypted) {
                // Ensure any leftover legacy plaintext file is removed
                if (fs.existsSync(legacyFile)) {
                    try { fs.unlinkSync(legacyFile); } catch (e) { /* ignore */ }
                }
                return decrypted;
            }
        } catch (e) {
            log(`[SECURITY] Could not decrypt ${encName}: ${e.message}`);
        }
    }

    // 2. Migrate existing legacy plaintext file (or optional fallback like bundled .env)
    let value = '';
    try {
        if (fs.existsSync(legacyFile)) {
            value = fs.readFileSync(legacyFile, 'utf8').trim();
        }
    } catch (e) { /* ignore */ }

    if (!value && typeof fallbackMigrator === 'function') {
        try { value = String(fallbackMigrator() || '').trim(); } catch (e) { /* ignore */ }
    }

    if (!value) {
        value = generator();
    }

    // 3. Persist sealed with OS DPAPI / Keychain when available (never plaintext on disk)
    if (canEncrypt) {
        try {
            const sealed = safeStorage.encryptString(value);
            fs.writeFileSync(encFile, sealed, { mode: 0o600 });
            if (fs.existsSync(legacyFile)) {
                try { fs.unlinkSync(legacyFile); } catch (e) { /* ignore */ }
            }
            return value;
        } catch (e) {
            log(`[SECURITY] safeStorage seal failed for ${encName}: ${e.message}`);
        }
    }

    // Fallback (only on Linux environments without a keyring)
    try {
        fs.writeFileSync(legacyFile, value, { encoding: 'utf8', mode: 0o600 });
    } catch (e) {
        log(`[SECURITY] Failed to write ${legacyName}: ${e.message}`);
    }
    return value;
}

function ensureDesktopIngestToken(storagePath) {
    return ensureSealedSecret(
        storagePath,
        'desktop_ingest_token.enc',
        'desktop_ingest_token.txt',
        () => crypto.randomBytes(32).toString('hex')
    );
}

/**
 * Localhost-only control endpoint inside Electron so PHP can request background sync
 * directly through Electron's child_process.spawn() without writing APP_KEY or .cmd files to disk.
 */
function startControlServer() {
    return new Promise((resolve) => {
        const srv = http.createServer((req, res) => {
            const provided = String(req.headers['x-desktop-ingest-token'] || '');
            const expected = String(desktopIngestToken || '');
            const okToken = expected.length > 0
                && provided.length === expected.length
                && crypto.timingSafeEqual(Buffer.from(provided), Buffer.from(expected));

            if (!okToken) {
                res.writeHead(403, { 'Content-Type': 'application/json' });
                res.end(JSON.stringify({ ok: false, error: 'forbidden' }));
                return;
            }

            if (req.method === 'POST' && req.url === '/trigger-sync') {
                if (!isQuitting && !(syncProcess && syncProcess.exitCode === null)) {
                    log('[CONTROL] Triggering immediate background sync:run');
                    syncProcess = runArtisan(['sync:run'], 'SYNC');
                } else {
                    log('[CONTROL] Sync already active; trigger skipped');
                }
                res.writeHead(200, { 'Content-Type': 'application/json' });
                res.end(JSON.stringify({ ok: true }));
                return;
            }

            res.writeHead(404, { 'Content-Type': 'application/json' });
            res.end(JSON.stringify({ ok: false, error: 'not-found' }));
        });

        srv.on('error', (err) => {
            log(`[CONTROL] Failed to start control server: ${err.message}`);
            resolve(null);
        });

        srv.listen(0, '127.0.0.1', () => {
            controlServer = srv;
            controlPort = srv.address().port;
            log(`[CONTROL] Loopback control server listening on 127.0.0.1:${controlPort}`);
            resolve(controlPort);
        });
    });
}

function httpJson(method, urlPath, body) {
    return new Promise((resolve) => {
        const payload = body ? JSON.stringify(body) : null;
        const req = http.request({
            hostname: '127.0.0.1',
            port: PORT,
            path: urlPath,
            method,
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-Desktop-Ingest-Token': desktopIngestToken || '',
                ...(payload ? { 'Content-Length': Buffer.byteLength(payload) } : {}),
            },
            timeout: 20000,
        }, (res) => {
            let data = '';
            res.on('data', (c) => { data += c; });
            res.on('end', () => {
                try {
                    resolve({ status: res.statusCode, json: data ? JSON.parse(data) : null });
                } catch (e) {
                    resolve({ status: res.statusCode, json: null, raw: data });
                }
            });
        });
        req.on('error', (e) => resolve({ status: 0, error: e.message }));
        req.on('timeout', () => { req.destroy(); resolve({ status: 0, error: 'timeout' }); });
        if (payload) req.write(payload);
        req.end();
    });
}

async function pollInstrumentFolders() {
    if (isQuitting || !serverReady || !desktopIngestToken) return;
    const cfg = await httpJson('GET', '/api/instruments/watch-config');
    if (!cfg.json || !Array.isArray(cfg.json.instruments)) return;

    const allowed = new Set(['csv', 'txt', 'astm', 'hl7', 'dat', 'lis']);
    for (const instrument of cfg.json.instruments) {
        const folder = instrument.watch_folder;
        if (!folder || !fs.existsSync(folder)) continue;

        let entries = [];
        try {
            entries = fs.readdirSync(folder);
        } catch (e) {
            log(`[INGEST] Cannot read ${folder}: ${e.message}`);
            continue;
        }

        const processed = instrument.processed_folder
            || path.join(folder, 'processed');
        try { fs.mkdirSync(processed, { recursive: true }); } catch (e) { /* ignore */ }

        for (const name of entries) {
            const full = path.join(folder, name);
            let st;
            try { st = fs.statSync(full); } catch (e) { continue; }
            if (!st.isFile()) continue;
            const ext = path.extname(name).slice(1).toLowerCase();
            if (!allowed.has(ext)) continue;

            const prev = instrumentSeenFiles.get(full);
            if (prev === st.mtimeMs) continue;
            // Skip files still being written (mtime changed within last 2s)
            if (Date.now() - st.mtimeMs < 2000) continue;

            let payload = '';
            try {
                payload = fs.readFileSync(full, 'utf8');
            } catch (e) {
                log(`[INGEST] Read failed ${full}: ${e.message}`);
                continue;
            }
            if (!payload.trim()) {
                instrumentSeenFiles.set(full, st.mtimeMs);
                continue;
            }

            const result = await httpJson('POST', '/api/instruments/desktop-ingest', {
                instrument_id: instrument.id,
                filename: name,
                payload,
            });

            if (result.json && result.json.ok) {
                instrumentSeenFiles.set(full, st.mtimeMs);
                const dest = path.join(processed, name);
                try {
                    if (fs.existsSync(dest)) fs.unlinkSync(dest);
                    fs.renameSync(full, dest);
                    instrumentSeenFiles.delete(full);
                    instrumentSeenFiles.set(dest, st.mtimeMs);
                } catch (e) {
                    log(`[INGEST] Move failed ${name}: ${e.message}`);
                }
                log(`[INGEST] ${instrument.name}: ${name} → ${result.json.parsed_count || 0} row(s)`);
            } else {
                log(`[INGEST] Failed ${name}: ${(result.json && result.json.error) || result.error || result.status}`);
                instrumentSeenFiles.set(full, st.mtimeMs);
            }
        }
    }
}

// ───────────────────────────── port selection ─────────────────────────────
function canBind(port, host) {
    return new Promise((resolve) => {
        const srv = net.createServer();
        srv.once('error', () => resolve(false));
        srv.once('listening', () => srv.close(() => resolve(true)));
        srv.listen({ port, host, exclusive: true });
    });
}

/** True if *something* already answers on the port (covers 0.0.0.0 / ::1 listeners). */
function isAnswering(port) {
    return new Promise((resolve) => {
        const sock = net.connect({ port, host: '127.0.0.1' });
        const done = (v) => { sock.destroy(); resolve(v); };
        sock.setTimeout(400, () => done(false));
        sock.once('connect', () => done(true));
        sock.once('error', () => done(false));
    });
}

async function isPortFree(port) {
    if (await isAnswering(port)) return false;
    return canBind(port, '127.0.0.1');
}

async function pickPort(exclude = new Set()) {
    // Reuse last port so the browser origin (cookies, localStorage, session) stays stable.
    let sticky = null;
    try { sticky = parseInt(fs.readFileSync(portFile(), 'utf8'), 10); } catch (e) { /* first run */ }
    const candidates = [];
    if (sticky && !exclude.has(sticky)) candidates.push(sticky);
    for (let p = PREFERRED_PORT; p < PREFERRED_PORT + PORT_SCAN_LIMIT; p++) {
        if (!exclude.has(p) && p !== sticky) candidates.push(p);
    }
    for (const p of candidates) {
        if (await isPortFree(p)) return p;
    }
    // Last resort: let the OS choose any free port.
    return new Promise((resolve, reject) => {
        const srv = net.createServer();
        srv.once('error', reject);
        srv.listen(0, '127.0.0.1', () => {
            const p = srv.address().port;
            srv.close(() => resolve(p));
        });
    });
}

// ───────────────────────────── filesystem preparation ─────────────────────────────
function ensureDir(dir) {
    if (!fs.existsSync(dir)) fs.mkdirSync(dir, { recursive: true });
}

/**
 * Persist a per-install APP_KEY sealed via Electron safeStorage (Windows DPAPI / macOS Keychain).
 * Migrates once from legacy app_key.txt or leftover install-dir .env, then removes plaintext key files.
 */
function ensureDesktopAppKey(storagePath) {
    return ensureSealedSecret(
        storagePath,
        'app_key.enc',
        'app_key.txt',
        () => 'base64:' + crypto.randomBytes(32).toString('base64'),
        () => {
            const bundledEnv = path.join(__dirname, '.env');
            if (fs.existsSync(bundledEnv)) {
                const match = fs.readFileSync(bundledEnv, 'utf8').match(/^APP_KEY=(.+)$/m);
                if (match && match[1] && match[1].trim() && match[1].trim() !== 'base64:') {
                    return match[1].trim().replace(/^["']|["']$/g, '');
                }
            }
            return '';
        }
    );
}

function prepareUserData() {
    const storagePath = path.join(userData(), 'storage');
    const databasePath = path.join(userData(), 'database.sqlite');
    // Versioned so an app upgrade always regenerates Laravel's package/service manifests.
    const bootstrapCache = path.join(storagePath, 'framework', 'cache', `bootstrap-${app.getVersion()}`);

    [
        path.join(storagePath, 'app', 'public'),
        path.join(storagePath, 'app', 'private'),
        path.join(storagePath, 'framework', 'sessions'),
        path.join(storagePath, 'framework', 'views'),
        path.join(storagePath, 'framework', 'cache', 'data'),
        path.join(storagePath, 'logs'),
        bootstrapCache,
    ].forEach(ensureDir);

    if (!fs.existsSync(databasePath)) {
        fs.writeFileSync(databasePath, '');
    }

    const appKey = ensureDesktopAppKey(storagePath);
    const ingestToken = ensureDesktopIngestToken(storagePath);

    // Purge sync state shipped by mistake in v1.9.0 (developer token + sync horizon).
    try {
        const tokenFile = path.join(storagePath, 'sync_token.txt');
        if (fs.existsSync(tokenFile)) {
            const tokenId = fs.readFileSync(tokenFile, 'utf8').trim().split('|')[0];
            if (LEAKED_SYNC_TOKEN_IDS.includes(tokenId)) {
                log('[SECURITY] Removing bundled developer sync token; user must sign in to the cloud again.');
                ['sync_token.txt', 'last_sync_time.txt', 'pull_checkpoint.json', 'sync_progress.json'].forEach((f) => {
                    try { fs.unlinkSync(path.join(storagePath, f)); } catch (e) { /* ignore */ }
                });
            }
        }
    } catch (e) {
        log(`[SECURITY] Token check failed: ${e.message}`);
    }

    return { storagePath, databasePath, bootstrapCache, appKey, ingestToken };
}

function resolvePhpBinary() {
    const exe = isWin ? 'php.exe' : 'php';
    const osDir = isWin ? 'win' : (process.platform === 'darwin' ? 'mac' : 'linux');
    const candidates = [
        // Packaged: copied via build.extraResources -> <resources>/php/
        path.join(process.resourcesPath || '', 'php', exe),
        // Development / legacy layout
        path.join(__dirname, 'vendor', 'nativephp', 'php-bin', 'bin', osDir, process.arch, exe),
        path.join(__dirname.replace('app.asar', 'app.asar.unpacked'), 'vendor', 'nativephp', 'php-bin', 'bin', osDir, process.arch, exe)
    ];
    for (const c of candidates) {
        if (c && fs.existsSync(c)) {
            if (!isWin) { try { fs.chmodSync(c, 0o755); } catch (e) { /* read-only fs */ } }
            return c;
        }
    }
    return 'php'; // system PHP as last resort (dev machines)
}

function resolveCaBundle() {
    const candidates = [
        path.join(__dirname, 'build', 'certs', 'cacert.pem'),
        path.join(process.resourcesPath || '', 'php', 'cacert.pem'),
        path.join(__dirname, 'vendor', 'nativephp', 'php-bin', 'cacert.pem'),
        path.join(__dirname, 'vendor', 'composer', 'ca-bundle', 'res', 'cacert.pem'),
    ];
    for (const c of candidates) {
        if (c && fs.existsSync(c)) {
            return c;
        }
    }
    return null;
}

function phpCaIniArgs() {
    if (!caBundlePath) return [];
    return ['-d', `curl.cainfo=${caBundlePath}`, '-d', `openssl.cafile=${caBundlePath}`];
}

// ───────────────────────────── pre-flight checks ─────────────────────────────
function preflight() {
    if (isWin) {
        const systemRoot = process.env.SYSTEMROOT || process.env.windir || 'C:\\Windows';
        const hasVc = ['System32', 'SysWOW64'].some((d) => fs.existsSync(path.join(systemRoot, d, 'vcruntime140.dll')));
        if (!hasVc) {
            log('[PREFLIGHT_FAIL] vcruntime140.dll missing');
            showFatal('Missing System Dependency',
                'somaXpert requires the Microsoft Visual C++ Redistributable (2015-2022).\n\n' +
                'Download and install it from:\nhttps://aka.ms/vs/17/release/vc_redist.x64.exe\n\nThen restart somaXpert.');
            return false;
        }
    }

    const test = spawnSync(phpCommand, ['--version'], { timeout: 20000, windowsHide: true, env: phpEnv });
    const out = (test.stdout || '').toString().trim();
    const err = (test.stderr || '').toString().trim();
    log(`[PREFLIGHT] ${phpCommand} --version -> status=${test.status} ${out.split('\n')[0] || ''} ${err}`);
    if (test.error || (test.status !== 0 && test.status !== null)) {
        const detail = (test.error && test.error.message) || err || out || `Exit code ${test.status}`;
        showFatal('LIMS Engine Error',
            `The PHP engine failed to start:\n${detail}\n\n` +
            (isWin
                ? 'Usually caused by a missing Visual C++ Redistributable or antivirus blocking php.exe.\n' +
                'VC++ download: https://aka.ms/vs/17/release/vc_redist.x64.exe'
                : `PHP binary: ${phpCommand}`));
        return false;
    }
    return true;
}

// ───────────────────────────── PHP server ─────────────────────────────
function buildEnv(paths) {
    const base = Object.assign({}, process.env, {
        // NativePHP compatibility flags used throughout the Laravel code base
        NATIVEPHP_RUNNING: 'true',
        NATIVEPHP_STORAGE_PATH: paths.storagePath,
        NATIVEPHP_DATABASE_PATH: paths.databasePath,
        LARAVEL_STORAGE_PATH: paths.storagePath,

        // Force desktop runtime settings (never rely on a shipped cloud .env)
        APP_ENV: 'production',
        APP_DEBUG: 'false',
        APP_NAME: 'somaXpert',
        APP_KEY: paths.appKey || process.env.APP_KEY || '',
        DB_CONNECTION: 'sqlite',
        DB_DATABASE: paths.databasePath,
        SESSION_DRIVER: 'file',
        CACHE_STORE: 'file',
        QUEUE_CONNECTION: 'sync',
        LOG_CHANNEL: 'single',
        LIMS_APP_VERSION: app.getVersion(),
        DESKTOP_INGEST_TOKEN: paths.ingestToken || '',
        // Desktop verifies cloud-issued Ed25519 licenses using the embedded public key; never holds private key.
        LICENSE_SIGNING_PRIVATE_KEY: '',
        SOMAXPERT_CONTROL_PORT: controlPort ? String(controlPort) : '',
        SOMAXPERT_CA_BUNDLE: caBundlePath || '',
        PHP_BINARY: phpCommand,
        // Keep FileEncryptionService / sync helpers aligned with Electron userData
        APPDATA: process.env.APPDATA || (process.platform === 'darwin'
            ? path.join(os.homedir(), 'Library', 'Application Support')
            : userData()),

        // Keep Laravel's manifests/caches out of the (possibly read-only) install folder
        APP_PACKAGES_CACHE: path.join(paths.bootstrapCache, 'packages.php'),
        APP_SERVICES_CACHE: path.join(paths.bootstrapCache, 'services.php'),
        APP_CONFIG_CACHE: path.join(paths.bootstrapCache, 'config.php'),
        APP_ROUTES_CACHE: path.join(paths.bootstrapCache, 'routes-v7.php'),
        APP_EVENTS_CACHE: path.join(paths.bootstrapCache, 'events.php'),

        HOME: process.env.HOME || os.homedir()
    });
    // Multiple PHP workers so a long request (sync, PDF) doesn't freeze the UI.
    // Not supported by the built-in server on Windows.
    if (!isWin) base.PHP_CLI_SERVER_WORKERS = '4';
    return base;
}

function spawnPhpServer(port) {
    return new Promise((resolve) => {
        phpEnv.APP_URL = `http://127.0.0.1:${port}`;
        log(`[SERVER] Starting PHP on 127.0.0.1:${port}`);

        const child = spawn(phpCommand, [
            ...phpCaIniArgs(),
            '-d', 'max_execution_time=180',
            '-d', 'memory_limit=1024M',
            '-S', `127.0.0.1:${port}`,
            '-t', path.join(__dirname, 'public'),
            path.join(__dirname, 'server.php')
        ], {
            detached: !isWin,          // own process group on POSIX so killTree(-pid) works
            stdio: ['ignore', 'pipe', 'pipe'],
            env: phpEnv,
            cwd: __dirname,
            windowsHide: true
        });

        let settled = false;
        const settle = (result) => { if (!settled) { settled = true; resolve(result); } };
        const bindFailure = /(Address already in use|Failed to listen|only one usage of each socket address|Permission denied)/i;

        const onOutput = (prefix) => (data) => {
            const text = data.toString();
            log(`[${prefix}] ${text.trimEnd()}`);
            if (!serverReady && bindFailure.test(text)) settle({ ok: false, reason: 'bind', child });
        };
        child.stdout.on('data', onOutput('STDOUT'));
        child.stderr.on('data', onOutput('STDERR'));

        child.on('error', (err) => {
            log(`[PROCESS_ERROR] ${err.message}`);
            settle({ ok: false, reason: 'spawn', error: err, child });
        });

        child.on('close', (code) => {
            log(`[PROCESS_CLOSE] PHP exited with code ${code}`);
            if (!serverReady) {
                settle({ ok: false, reason: 'exit', code, child });
            } else if (!isQuitting) {
                // Server died while the app was in use: restart it transparently on the same port.
                log('[SERVER] PHP stopped unexpectedly – restarting');
                spawnPhpServer(PORT).then((r) => {
                    if (r.ok) { phpProcess = r.child; writePid(r.child.pid); }
                });
            }
        });

        // If PHP is still alive after a short grace period it has bound successfully.
        setTimeout(() => {
            if (child.exitCode === null) settle({ ok: true, child });
        }, 1500);
    });
}

function writePid(pid) {
    try { fs.writeFileSync(pidFile(), String(pid)); } catch (e) { /* ignore */ }
}

async function startPhpWithRetries() {
    const tried = new Set();
    for (let attempt = 1; attempt <= MAX_BIND_RETRIES; attempt++) {
        PORT = await pickPort(tried);
        tried.add(PORT);
        const result = await spawnPhpServer(PORT);
        if (result.ok) {
            phpProcess = result.child;
            writePid(phpProcess.pid);
            try { fs.writeFileSync(portFile(), String(PORT)); } catch (e) { /* ignore */ }
            return true;
        }
        if (result.child && result.child.exitCode === null) killTree(result.child.pid);
        if (result.reason !== 'bind') {
            const msg = result.reason === 'spawn'
                ? `Failed to launch the PHP engine: ${result.error.message}`
                : `The background service exited unexpectedly (code ${result.code}).`;
            showFatal('LIMS Background Service Error', msg + (isWin
                ? '\n\nCommon causes:\n1. Missing Visual C++ Redistributable (https://aka.ms/vs/17/release/vc_redist.x64.exe)\n' +
                '2. Antivirus blocking php.exe – add somaXpert to the exclusion list.'
                : ''));
            return false;
        }
        log(`[SERVER] Port ${PORT} unavailable, retrying (${attempt}/${MAX_BIND_RETRIES})`);
    }
    showFatal('LIMS Startup Error', `Could not find a free local port (tried ${[...tried].join(', ')}).`);
    return false;
}

/** Poll Laravel's /up route. The first hit also runs pending migrations (public/index.php). */
function waitForServer() {
    return new Promise((resolve) => {
        let firstServerError = null;
        const startedAt = Date.now();
        const probe = () => {
            if (serverReady || isQuitting) return;
            const req = http.get({ host: '127.0.0.1', port: PORT, path: '/up', timeout: 120000 }, (res) => {
                res.resume();
                // Only treat real success as ready. Never open a blank window on 5xx.
                if (res.statusCode >= 200 && res.statusCode < 400) {
                    return resolve(true);
                }
                firstServerError = firstServerError || Date.now();
                log(`[READY] /up returned ${res.statusCode}`);
                if (Date.now() - startedAt > STARTUP_TIMEOUT_MS) {
                    return resolve(false);
                }
                setTimeout(probe, 1000);
            });
            req.on('timeout', () => req.destroy(new Error('probe timeout')));
            req.on('error', () => setTimeout(probe, 300));
        };
        probe();
    });
}

// ───────────────────────────── background workers ─────────────────────────────
function runArtisan(args, tag) {
    const child = spawn(phpCommand, [...phpCaIniArgs(), path.join(__dirname, 'artisan'), ...args], {
        detached: !isWin,
        stdio: ['ignore', 'pipe', 'pipe'],
        env: phpEnv,
        cwd: __dirname,
        windowsHide: true
    });
    child.stdout.on('data', (d) => log(`[${tag}_STDOUT] ${d.toString().trimEnd()}`));
    child.stderr.on('data', (d) => log(`[${tag}_STDERR] ${d.toString().trimEnd()}`));
    child.on('error', (e) => log(`[${tag}_ERROR] ${e.message}`));
    return child;
}

function startBackgroundWorkers() {
    // sync:run is invoked directly (not schedule:run) so windowsHide is honoured on Windows.
    // Never start a new cycle while the previous one is still running.
    syncTimer = setInterval(() => {
        if (isQuitting) return;
        if (syncProcess && syncProcess.exitCode === null) return;
        syncProcess = runArtisan(['sync:run'], 'SYNC');
    }, SYNC_INTERVAL_MS);

    subscriptionTimer = setInterval(() => {
        if (!isQuitting) runArtisan(['subscriptions:check-expiring'], 'SUB');
    }, SUBSCRIPTION_CHECK_MS);
    // NOTE: no queue:work – the desktop runs QUEUE_CONNECTION=sync.

    instrumentWatchTimer = setInterval(() => {
        pollInstrumentFolders().catch((e) => log(`[INGEST] poll error: ${e.message}`));
    }, 30000);
    setTimeout(() => {
        pollInstrumentFolders().catch((e) => log(`[INGEST] poll error: ${e.message}`));
    }, 8000);
}

// ───────────────────────────── windows ─────────────────────────────
function resolveAppIconPath() {
    const candidates = isWin
        ? [
            path.join(__dirname, 'build', 'icon.ico'),
            path.join(__dirname, 'build', 'icon.png'),
            path.join(__dirname, 'public', 'app-icon.png'),
            path.join(__dirname, 'public', 'somaxpert-logo-lone.png'),
        ]
        : [
            path.join(__dirname, 'build', 'icon.png'),
            path.join(__dirname, 'public', 'app-icon.png'),
            path.join(__dirname, 'public', 'somaxpert-logo-lone.png'),
        ];
    for (const candidate of candidates) {
        try {
            if (fs.existsSync(candidate)) return candidate;
        } catch (e) { /* ignore */ }
    }
    return undefined;
}

function createSplash() {
    const iconPath = resolveAppIconPath();
    splashWindow = new BrowserWindow({
        width: 420, height: 280, frame: false, resizable: false, movable: true,
        backgroundColor: '#0f172a', show: true, skipTaskbar: false,
        title: 'somaXpert',
        icon: iconPath,
        webPreferences: { nodeIntegration: false, contextIsolation: true }
    });
    let logoImg = '';
    try {
        if (iconPath && fs.existsSync(iconPath)) {
            const b64 = fs.readFileSync(iconPath).toString('base64');
            logoImg = `<img src="data:image/png;base64,${b64}" alt="somaXpert" style="width:72px;height:72px;object-fit:contain;margin-bottom:14px;border-radius:14px" />`;
        }
    } catch (e) { /* ignore */ }
    const html = `<!doctype html><html><body style="margin:0;height:100vh;display:flex;flex-direction:column;
        align-items:center;justify-content:center;background:linear-gradient(135deg,#0f172a,#1e293b);
        font-family:-apple-system,Segoe UI,Roboto,sans-serif;color:#e2e8f0">
        ${logoImg}
        <div style="font-size:26px;font-weight:700;letter-spacing:.5px">soma<span style="color:#38bdf8">X</span>pert</div>
        <div style="margin-top:6px;font-size:12px;color:#94a3b8">Starting laboratory engine…</div>
        <div style="margin-top:22px;width:180px;height:4px;border-radius:4px;background:#334155;overflow:hidden">
        <div style="width:40%;height:100%;background:#38bdf8;border-radius:4px;animation:s 1.2s ease-in-out infinite"></div></div>
        <style>@keyframes s{0%{transform:translateX(-100%)}100%{transform:translateX(260%)}}</style></body></html>`;
    splashWindow.loadURL('data:text/html;charset=utf-8,' + encodeURIComponent(html));
    splashWindow.on('closed', () => { splashWindow = null; });
}

// Print without Chromium date/time/URL headers that cover letterheaded paper.
ipcMain.handle('print-without-headers', async (_event, opts = {}) => {
    const win = BrowserWindow.getFocusedWindow() || mainWindow;
    if (!win || win.isDestroyed()) {
        return { ok: false, error: 'no-window' };
    }
    const printOptions = {
        silent: false,
        printBackground: true,
        color: true,
        margins: { marginType: 'none' },
        header: '',
        footer: '',
        landscape: Boolean(opts && opts.landscape),
    };
    if (opts && Object.prototype.hasOwnProperty.call(opts, 'pageSize')) {
        if (opts.pageSize) printOptions.pageSize = opts.pageSize;
    } else {
        printOptions.pageSize = 'A4';
    }

    // Ensure the BrowserWindow backing surface and root containers are pure white during
    // printing so the dark startup backgroundColor (#0f172a), dark-mode shell wrappers,
    // or Windows scrollbar gutters never bleed onto the sides of printed results.
    let cssKey = null;
    try {
        win.setBackgroundColor('#ffffff');
        cssKey = await win.webContents.insertCSS(`
            @media print {
                html, html.dark, body, html.dark body, #app, #app > div, main {
                    background: #ffffff !important;
                    background-color: #ffffff !important;
                    background-image: none !important;
                    color-scheme: light !important;
                }
                html, body {
                    margin: 0 !important;
                    padding: 0 !important;
                    width: 100% !important;
                    min-width: 100% !important;
                    overflow: visible !important;
                }
                ::-webkit-scrollbar {
                    display: none !important;
                    width: 0 !important;
                    height: 0 !important;
                }
            }
        `);
        await win.webContents.executeJavaScript(
            'new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(r)))'
        ).catch(() => {});

        return await new Promise((resolve) => {
            win.webContents.print(
                printOptions,
                (success, failureReason) => {
                    resolve({ ok: !!success, error: failureReason || null });
                }
            );
        });
    } finally {
        if (cssKey && !win.isDestroyed()) {
            try { await win.webContents.removeInsertedCSS(cssKey); } catch (e) { /* ignore */ }
        }
    }
});

function buildAppMenu() {
    const isMac = process.platform === 'darwin';
    const template = [
        ...(isMac ? [{
            label: app.name,
            submenu: [
                { role: 'about' }, { type: 'separator' }, { role: 'services' }, { type: 'separator' },
                { role: 'hide' }, { role: 'hideOthers' }, { role: 'unhide' }, { type: 'separator' }, { role: 'quit' }
            ]
        }] : []),
        { role: 'fileMenu' },
        { role: 'editMenu' },
        {
            label: 'View',
            submenu: [
                { role: 'reload' }, { type: 'separator' }, { role: 'resetZoom' }, { role: 'zoomIn' },
                { role: 'zoomOut' }, { type: 'separator' }, { role: 'togglefullscreen' }
            ]
        },
        { role: 'windowMenu' },
        {
            role: 'help',
            submenu: [
                { label: 'Open Logs Folder', click: () => shell.openPath(userData()) },
                { label: 'somaXpert Website', click: () => shell.openExternal('https://somaxpert.com') }
            ]
        }
    ];
    Menu.setApplicationMenu(Menu.buildFromTemplate(template));
}

function isLocalUrl(url) {
    return url.startsWith(`http://127.0.0.1:${PORT}`) || url.startsWith(`http://localhost:${PORT}`);
}

function createWindow() {
    mainWindow = new BrowserWindow({
        width: 1280,
        height: 800,
        minWidth: 1024,
        minHeight: 680,
        show: false, // shown on ready-to-show to avoid a white flash
        backgroundColor: '#0f172a',
        title: 'somaXpert LIMS Client',
        icon: resolveAppIconPath(),
        webPreferences: {
            nodeIntegration: false,
            contextIsolation: true,
            preload: path.join(__dirname, 'preload.cjs'),
        }
    });

    mainWindow.once('ready-to-show', () => {
        if (!mainWindow) return;
        mainWindow.show();
        // Once the initial page has painted, switch the backing surface to white so
        // Chromium printing (including Ctrl+P) never bleeds dark #0f172a side patches.
        mainWindow.setBackgroundColor('#ffffff');
        if (splashWindow) splashWindow.close();
    });

    mainWindow.loadURL(`http://127.0.0.1:${PORT}/desktop-welcome`).catch((e) => log(`[WINDOW] loadURL failed: ${e.message}`));

    // Renderer crashed or page failed to load: log it and offer a reload instead of a dead window.
    mainWindow.webContents.on('render-process-gone', (_e, details) => {
        log(`[RENDERER] gone: ${details.reason}`);
        if (!isQuitting && mainWindow) mainWindow.reload();
    });
    mainWindow.webContents.on('did-fail-load', (_e, code, desc, url, isMainFrame) => {
        if (!isMainFrame || code === -3 /* aborted */) return;
        log(`[WINDOW] did-fail-load ${code} ${desc} ${url}`);
        setTimeout(() => { if (mainWindow && !isQuitting) mainWindow.loadURL(`http://127.0.0.1:${PORT}/desktop-welcome`); }, 2000);
    });

    // Open external links in default system browser
    mainWindow.webContents.on('will-navigate', (event, url) => {
        if (!isLocalUrl(url)) {
            event.preventDefault();
            shell.openExternal(url);
        }
    });

    mainWindow.webContents.setWindowOpenHandler(({ url }) => {
        if (!isLocalUrl(url)) {
            shell.openExternal(url);
            return { action: 'deny' };
        }
        return { action: 'allow' };
    });

    // DevTools only in unpackaged (dev) builds — PHI must not be inspectable on lab PCs
    mainWindow.webContents.on('before-input-event', (event, input) => {
        if ((input.control || input.meta) && input.shift && input.key.toLowerCase() === 'i') {
            event.preventDefault();
            if (!app.isPackaged) {
                mainWindow.webContents.toggleDevTools();
            }
        }
    });

    mainWindow.on('closed', () => {
        mainWindow = null;
    });
}

function startAutoUpdater() {
    if (!app.isPackaged) return; // no app-update.yml in dev -> would throw
    try {
        const { autoUpdater } = require('electron-updater');
        autoUpdater.on('error', (err) => log(`[UPDATER] ${err && err.message ? err.message : err}`));
        autoUpdater.checkForUpdatesAndNotify().catch((err) => log(`[UPDATER] ${err.message}`));
    } catch (e) {
        log(`[UPDATER] disabled: ${e.message}`);
    }
}

// ───────────────────────────── boot sequence ─────────────────────────────
async function boot() {
    buildAppMenu();
    if (process.platform === 'darwin') {
        app.setAboutPanelOptions({
            applicationName: 'somaXpert',
            applicationVersion: app.getVersion(),
            copyright: `© ${new Date().getFullYear()} somaXpert`
        });
    }
    createSplash();

    // Fresh log per launch (keep previous one for support)
    try {
        if (fs.existsSync(logPath())) fs.renameSync(logPath(), logPath() + '.prev');
    } catch (e) { /* ignore */ }
    log(`--- somaXpert ${app.getVersion()} | ${process.platform}/${process.arch} | electron ${process.versions.electron} ---`);

    cleanupStaleServer();
    const paths = prepareUserData();
    desktopIngestToken = paths.ingestToken || null;
    await startControlServer();
    phpCommand = resolvePhpBinary();
    caBundlePath = resolveCaBundle();
    phpEnv = buildEnv(paths);
    // Clean up any legacy plaintext run_sync.cmd written by older builds
    try {
        const legacyCmd = path.join(paths.storagePath, 'framework', 'cache', 'run_sync.cmd');
        if (fs.existsSync(legacyCmd)) fs.unlinkSync(legacyCmd);
    } catch (e) { /* ignore */ }
    log(`[BOOT] PHP: ${phpCommand}`);
    log(`[BOOT] CA bundle: ${caBundlePath || 'system default'}`);
    log(`[BOOT] userData: ${userData()}`);
    log(`[BOOT] Instrument ingest watcher armed`);

    if (!preflight()) return;

    startupTimer = setTimeout(() => {
        if (!serverReady) {
            showFatal('LIMS Startup Timeout',
                `The LIMS background service did not respond within ${STARTUP_TIMEOUT_MS / 1000} seconds (port ${PORT}).\n\n` +
                'Please close any other copy of somaXpert, check that antivirus is not blocking php.exe, then try again.');
        }
    }, STARTUP_TIMEOUT_MS);

    if (!(await startPhpWithRetries())) return;
    const healthy = await waitForServer();
    if (isQuitting) return;
    if (!healthy) {
        clearTimeout(startupTimer);
        showFatal(
            'LIMS Engine Failed',
            `The local laboratory engine is not healthy (HTTP /up on port ${PORT}).\n\n` +
            'Reinstall somaXpert, or send Support the log at:\n' + logPath()
        );
        return;
    }

    serverReady = true;
    clearTimeout(startupTimer);
    log(`[READY] Server ready on port ${PORT}`);

    createWindow();
    startBackgroundWorkers();
    startAutoUpdater();
}

const gotTheLock = app.requestSingleInstanceLock();

if (!gotTheLock) {
    app.quit();
} else {
    app.on('second-instance', () => {
        const win = mainWindow || splashWindow;
        if (win) {
            if (win.isMinimized()) win.restore();
            win.focus();
        }
    });

    app.whenReady().then(boot).catch((err) => {
        showFatal('somaXpert failed to start', err && err.message ? err.message : String(err));
    });

    app.on('window-all-closed', () => {
        if (process.platform !== 'darwin') {
            app.quit();
        }
    });

    // macOS: clicking the Dock icon with no open windows re-creates the main window
    app.on('activate', () => {
        if (BrowserWindow.getAllWindows().length === 0 && serverReady) {
            createWindow();
        }
    });

    app.on('before-quit', () => {
        isQuitting = true;
        shutdown();
    });

    // Belt and braces: Electron can exit without before-quit (e.g. OS shutdown, app.exit)
    process.on('exit', () => {
        isQuitting = true;
        shutdown();
    });
}
