const { spawn } = require('child_process');
const phpServerProcess = spawn('php', ['artisan', 'serve', '--host=127.0.0.1', '--port=8115'], {
    env: { ...process.env, NATIVEPHP_RUNNING: 'true', MY_VAR: 'hello' }
});
setTimeout(() => {
    const curl = spawn('curl', ['http://127.0.0.1:8115/db-test-2']);
    curl.stdout.on('data', data => console.log(data.toString()));
    curl.stderr.on('data', data => console.log(data.toString()));
    curl.on('close', () => {
        phpServerProcess.kill();
    });
}, 3000);
