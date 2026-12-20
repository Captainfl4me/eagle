import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const databasePath = process.env.EAGLE_BROWSER_DB || '/tmp/eagle-browser.sqlite';

export default async function globalSetup() {
    fs.rmSync(databasePath, { force: true });
    fs.closeSync(fs.openSync(databasePath, 'a'));
    execFileSync('php', ['tests/Browser/seed.php'], {
        cwd: root,
        env: {
            ...process.env,
            DB_DATABASE: databasePath,
            APP_ENV: 'local',
            SESSION_DRIVER: 'file',
            CACHE_STORE: 'array',
            QUEUE_CONNECTION: 'sync',
        },
        stdio: 'inherit',
    });
}
