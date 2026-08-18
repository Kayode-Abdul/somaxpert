const { app, BrowserWindow, dialog } = require('electron');
const { spawn, spawnSync } = require('child_process');
const path = require('path');
const http = require('http');
const fs = require('fs');

function copyFolderSync(from, to) {
    if (!fs.existsSync(to)) {
        fs.mkdirSync(to, { recursive: true });
    }
    fs.readdirSync(from).forEach(element => {
        const fromPath = path.join(from, element);
        const toPath = path.join(to, element);
        if (fs.lstatSync(fromPath).isDirectory()) {
            copyFolderSync(fromPath, toPath);
        } else {
            try {
                fs.copyFileSync(fromPath, toPath);
            } catch (e) {
                // ignore write errors
            }
        }
    });
}

let mainWindow;
let phpProcess;
let PORT = 8000;
let serverReady = false;
let timeoutId;

const net = require('net');

function getFreePort(startingPort, callback) {
    const server = net.createServer();
    server.once('error', (err) => {
        if (err.code === 'EADDRINUSE') {
            getFreePort(startingPort + 1, callback);
        } else {
            callback(startingPort);
        }
    });
    server.once('listening', () => {
        const port = server.address().port;
        server.close(() => {
            callback(port);
        });
    });
    server.listen(startingPort, '127.0.0.1');
}

function startPhpServer() {
    const artisanPath = path.join(__dirname, 'artisan');
    const logDir = app.getPath('userData');
    const logPath = path.join(logDir, 'php_server.log');

    // Ensure user data log directory exists
    if (!fs.existsSync(logDir)) {
        fs.mkdirSync(logDir, { recursive: true });
    }

    const storagePath = path.join(logDir, 'storage');
    const databasePath = path.join(logDir, 'database.sqlite');

    // Copy storage folder if it doesn't exist
    if (!fs.existsSync(storagePath)) {
        const sourceStorage = path.join(__dirname, 'storage');
        try {
            copyFolderSync(sourceStorage, storagePath);
        } catch (e) {
            fs.appendFileSync(logPath, `[ERROR] Failed to copy storage folder: ${e.message}\n`);
        }
    }

    // Ensure essential Laravel framework storage directories exist
    const frameworkDirs = [
        path.join(storagePath, 'framework', 'sessions'),
        path.join(storagePath, 'framework', 'views'),
        path.join(storagePath, 'framework', 'cache')
    ];
    frameworkDirs.forEach(dir => {
        if (!fs.existsSync(dir)) {
            fs.mkdirSync(dir, { recursive: true });
        }
    });

    // Ensure database.sqlite exists
    if (!fs.existsSync(databasePath)) {
        try {
            fs.writeFileSync(databasePath, '');
        } catch (e) {
            fs.appendFileSync(logPath, `[ERROR] Failed to create database.sqlite: ${e.message}\n`);
        }
    }

    let phpCommand = 'php';
    const binaryName = process.platform === 'win32' ? 'php.exe' : 'php';
    let vendorPhpPath = path.join(__dirname, 'vendor', 'nativephp', 'electron', 'resources', 'js', 'resources', 'php', binaryName);
    
    if (vendorPhpPath.includes('app.asar')) {
        vendorPhpPath = vendorPhpPath.replace('app.asar', 'app.asar.unpacked');
    }
    
    if (fs.existsSync(vendorPhpPath)) {
        phpCommand = vendorPhpPath;
    }

    // Write startup log header
    fs.writeFileSync(logPath, `--- LIMS PHP Server Startup Log ---\nDate: ${new Date().toISOString()}\nPHP Executable: ${phpCommand}\nArtisan Path: ${artisanPath}\n\n`);

    const env = Object.assign({}, process.env, {
        NATIVEPHP_RUNNING: 'true',
        NATIVEPHP_STORAGE_PATH: storagePath,
        NATIVEPHP_DATABASE_PATH: databasePath,
        DB_CONNECTION: 'sqlite',
        DB_DATABASE: databasePath,
        LARAVEL_STORAGE_PATH: storagePath,
        APP_URL: `http://127.0.0.1:${PORT}`,
        HOME: process.env.HOME || require('os').homedir()
    });

    // Log all critical env vars for debugging
    fs.appendFileSync(logPath, `ENV HOME: ${env.HOME}\n`);
    fs.appendFileSync(logPath, `ENV NATIVEPHP_DATABASE_PATH: ${env.NATIVEPHP_DATABASE_PATH}\n`);
    fs.appendFileSync(logPath, `ENV DB_DATABASE: ${env.DB_DATABASE}\n`);

    // Run migrations
    fs.appendFileSync(logPath, `Running database migrations...\n`);
    try {
        const migrateProcess = spawnSync(phpCommand, [artisanPath, 'migrate', '--force'], {
            env,
            cwd: __dirname,
            timeout: 30000
        });
        fs.appendFileSync(logPath, `Migrations stdout: ${migrateProcess.stdout ? migrateProcess.stdout.toString() : ''}\n`);
        fs.appendFileSync(logPath, `Migrations stderr: ${migrateProcess.stderr ? migrateProcess.stderr.toString() : ''}\n`);
    } catch (e) {
        fs.appendFileSync(logPath, `[ERROR] Migrations process failed: ${e.message}\n`);
    }

    // Spawn PHP built-in server directly (bypasses artisan serve which loses env vars)
    phpProcess = spawn(phpCommand, ['-S', `127.0.0.1:${PORT}`, '-t', path.join(__dirname, 'public'), 'server.php'], {
        detached: true,
        stdio: ['ignore', 'pipe', 'pipe'],
        env,
        cwd: __dirname
    });

    phpProcess.stdout.on('data', (data) => {
        fs.appendFileSync(logPath, `[STDOUT] ${data.toString()}`);
    });

    phpProcess.stderr.on('data', (data) => {
        fs.appendFileSync(logPath, `[STDERR] ${data.toString()}`);
    });

    phpProcess.on('error', (err) => {
        fs.appendFileSync(logPath, `[PROCESS_ERROR] Failed to start PHP server: ${err.message}\n`);
        if (!serverReady) {
            dialog.showErrorBox(
                'LIMS Background Service Error',
                `Failed to launch the background database service: ${err.message}\n\n` +
                `If you are on Windows, please ensure you have the Microsoft Visual C++ Redistributable (2015-2022) installed on your machine.`
            );
            app.quit();
        }
    });

    phpProcess.on('close', (code) => {
        fs.appendFileSync(logPath, `[PROCESS_CLOSE] PHP process exited with code ${code}\n`);
        if (!serverReady) {
            dialog.showErrorBox(
                'LIMS Background Service Terminated',
                `The background database service exited unexpectedly (Code: ${code}).\n\n` +
                `Log file path: ${logPath}\n\n` +
                `If you are running the application on Windows for the first time, you may need to install the Microsoft Visual C++ Redistributable (VC++ 2015-2022).`
            );
            app.quit();
        }
    });

    phpProcess.unref();
}

function checkServerReady(callback) {
    const request = http.request({
        host: '127.0.0.1',
        port: PORT,
        method: 'GET',
        path: '/'
    }, (response) => {
        serverReady = true;
        if (timeoutId) clearTimeout(timeoutId);
        callback(true);
    });

    request.on('error', () => {
        if (!serverReady) {
            setTimeout(() => checkServerReady(callback), 250);
        }
    });

    request.end();
}

function createWindow() {
    mainWindow = new BrowserWindow({
        width: 1280,
        height: 800,
        title: 'somaXpert LIMS Client',
        icon: path.join(__dirname, 'public', 'Soma Xpert Logo lone.png'),
        webPreferences: {
            nodeIntegration: false,
            contextIsolation: true
        }
    });

    mainWindow.loadURL(`http://127.0.0.1:${PORT}/desktop-welcome`);

    // Toggle developer tools with Cmd+Shift+I (macOS) or Ctrl+Shift+I (Windows)
    mainWindow.webContents.on('before-input-event', (event, input) => {
        if ((input.control || input.meta) && input.shift && input.key.toLowerCase() === 'i') {
            mainWindow.webContents.toggleDevTools();
            event.preventDefault();
        }
    });

    mainWindow.on('closed', () => {
        mainWindow = null;
    });
}

app.on('ready', () => {
    getFreePort(8000, (freePort) => {
        PORT = freePort;
        startPhpServer();
        
        // Set 60-second startup timeout
        timeoutId = setTimeout(() => {
            if (!serverReady) {
                dialog.showErrorBox(
                    'LIMS Startup Timeout',
                    `The LIMS desktop background service took too long to respond (60 seconds timeout).\n\n` +
                    `This usually happens if port ${PORT} is occupied by another application or if the PHP executable lacks necessary system dependencies (like Visual C++ Redistributable on Windows).`
                );
                app.quit();
            }
        }, 60000);

        checkServerReady(() => {
            createWindow();
        });
    });
});

app.on('window-all-closed', () => {
    if (process.platform !== 'darwin') {
        app.quit();
    }
});

app.on('quit', () => {
    if (phpProcess) {
        try {
            process.kill(-phpProcess.pid);
        } catch (e) {
            phpProcess.kill();
        }
    }
});
