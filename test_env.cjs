const { spawnSync } = require('child_process');
const result = spawnSync('php', ['artisan', 'tinker', '--execute', 'var_dump(env("NATIVEPHP_RUNNING"));'], {
    env: { ...process.env, NATIVEPHP_RUNNING: 'true' }
});
console.log(result.stdout.toString());
console.log(result.stderr.toString());
