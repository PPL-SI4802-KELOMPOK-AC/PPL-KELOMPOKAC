import { spawnSync } from 'node:child_process';
import { existsSync, lstatSync, mkdtempSync, readdirSync, realpathSync, renameSync, rmdirSync, unlinkSync } from 'node:fs';
import { delimiter, dirname, join, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const explorer = dirname(fileURLToPath(import.meta.url));
const root = dirname(explorer);
const windows = process.platform === 'win32';

function pythonCandidates() {
    if (process.env.TERANGDESA_PYTHON) {
        return [[process.env.TERANGDESA_PYTHON]];
    }
    if (!windows) return [['python3'], ['python']];

    // WindowsApps may contain a Store alias instead of a working interpreter.
    const candidates = (process.env.PATH || '').split(delimiter)
        .filter(directory => directory && !/\\WindowsApps(?:\\|$)/i.test(directory))
        .map(directory => [join(directory, 'python.exe')]);
    const local = process.env.LOCALAPPDATA;
    if (local) {
        for (const directory of [join(local, 'Python'), join(local, 'Programs', 'Python')]) {
            if (!existsSync(directory)) continue;
            for (const entry of readdirSync(directory, { withFileTypes: true })) {
                if (entry.isDirectory() && /^python/i.test(entry.name)) {
                    candidates.push([join(directory, entry.name, 'python.exe')]);
                }
            }
        }
    }
    candidates.push(['py', '-3']);
    return candidates;
}

function findPython() {
    for (const [command, ...args] of pythonCandidates()) {
        if (windows && command.includes('\\') && !existsSync(command)) continue;
        const result = spawnSync(command, [...args, '-c',
            'import sys; sys.exit(1) if sys.version_info < (3, 10) else print(sys.executable)'], {
            cwd: root, encoding: 'utf8', timeout: 5000, windowsHide: true,
        });
        if (result.status === 0 && result.stdout.trim()) return result.stdout.trim();
    }
    throw new Error('Python 3.10+ tidak ditemukan. Pasang Python atau isi TERANGDESA_PYTHON dengan path python.exe.');
}

function runPython(script, args, extraEnv = {}) {
    const python = findPython();
    console.log(`Python: ${python}`);
    const result = spawnSync(python, [join(root, script), ...args], {
        cwd: root, stdio: 'inherit', windowsHide: true,
        env: { ...process.env, ...extraEnv },
    });
    if (result.error) throw result.error;
    return result.status ?? 1;
}

function samePath(left, right) {
    return windows ? left.toLowerCase() === right.toLowerCase() : left === right;
}

function assertDirectory(directory) {
    const info = lstatSync(directory);
    if (!info.isDirectory() || info.isSymbolicLink() || !samePath(realpathSync.native(directory), directory)) {
        throw new Error(`Direktori laporan tidak aman: ${directory}`);
    }
}

function assertReportFile(file, required = false) {
    const info = lstatSync(file, { throwIfNoEntry: false });
    if (!info && !required) return;
    if (!info?.isFile() || info.isSymbolicLink() || info.nlink !== 1 || !samePath(realpathSync.native(file), file)) {
        throw new Error(`File laporan tidak aman: ${file}`);
    }
}

function runSmell(args) {
    const options = [];
    let hasOutput = false;
    for (let index = 0; index < args.length; index++) {
        const arg = args[index];
        if (arg === '--scope') {
            if (index + 1 >= args.length) throw new Error('Nilai --scope wajib diisi.');
            options.push(arg, args[++index]);
        } else if (arg.startsWith('--scope=') || ['--list-scopes', '--help', '-h'].includes(arg)) {
            options.push(arg);
        } else if (!hasOutput && !arg.startsWith('-') && !arg.split(/[\\/]/).includes('..') && samePath(resolve(root, arg), explorer)) {
            hasOutput = true;
        } else {
            throw new Error('Lokasi laporan Code Smell tetap code-smell-explorer/. Gunakan --scope atau --list-scopes.');
        }
    }

    assertDirectory(explorer);
    const script = 'code-smell-explorer/analyzer/build.py';
    if (options.some(arg => ['--list-scopes', '--help', '-h'].includes(arg))) {
        return runPython(script, options, { SRC_ROOT: root });
    }

    const files = ['data.js', 'sources.js'];
    for (const name of files) assertReportFile(join(explorer, name));
    const temporary = mkdtempSync(join(explorer, '.report-'));
    try {
        const status = runPython(script, [temporary, ...options], { SRC_ROOT: root });
        if (status !== 0) return status;
        assertDirectory(explorer);
        assertDirectory(temporary);
        for (const name of files) {
            assertReportFile(join(temporary, name), true);
            assertReportFile(join(explorer, name));
        }
        for (const name of files) renameSync(join(temporary, name), join(explorer, name));
        return 0;
    } finally {
        assertDirectory(temporary);
        for (const name of files) {
            const file = join(temporary, name);
            if (lstatSync(file, { throwIfNoEntry: false })) unlinkSync(file);
        }
        rmdirSync(temporary);
    }
}

function openReport() {
    const report = join(explorer, 'index.html');
    assertDirectory(explorer);
    for (const file of [report, join(explorer, 'data.js'), join(explorer, 'sources.js')]) {
        if (!existsSync(file)) throw new Error('Laporan belum lengkap. Jalankan npm run smell terlebih dahulu.');
        assertReportFile(file, true);
    }
    const url = pathToFileURL(report).href;
    if (!windows) throw new Error(`Buka ${url} di browser lokal.`);

    const installations = [process.env.ProgramFiles, process.env['ProgramFiles(x86)'], process.env.LOCALAPPDATA]
        .filter(Boolean);
    const browsers = ['Google/Chrome/Application/chrome.exe', 'Microsoft/Edge/Application/msedge.exe']
        .flatMap(relative => installations.map(directory => join(directory, relative)));
    const browser = browsers.find(existsSync);
    const command = browser
        ? 'Start-Process -FilePath $env:CSE_BROWSER -ArgumentList @(\'--new-tab\', $env:CSE_URL) -WindowStyle Normal -ErrorAction Stop'
        : 'Start-Process -FilePath $env:CSE_REPORT -WindowStyle Normal -ErrorAction Stop';
    const result = spawnSync('powershell.exe', ['-NoProfile', '-NonInteractive', '-Command', command], {
        env: { ...process.env, CSE_BROWSER: browser || '', CSE_URL: url, CSE_REPORT: report },
        cwd: root, stdio: 'inherit', windowsHide: true,
    });
    if (result.error) throw result.error;
    if (result.status !== 0) throw new Error(`Browser gagal dibuka. Buka ${url} secara langsung.`);
    console.log(`Membuka laporan: ${url}`);
}

try {
    if (process.env.npm_package_json && !samePath(resolve(dirname(process.env.npm_package_json)), root)) {
        throw new Error('Lokasi launcher berbeda dari root paket npm.');
    }
    const [action, ...args] = process.argv.slice(2);
    switch (action) {
        case 'smell':
            process.exitCode = runSmell(args);
            break;
        case 'open':
            openReport();
            break;
        case 'trivy':
            assertDirectory(join(root, 'trivy'));
            process.exitCode = runPython('trivy/run.py', [
                'fs', '--timeout', '30m', '--scanners', 'vuln,misconfig,secret',
                '--skip-dirs', '.git,vendor,node_modules,storage,public/build,public/storage,.phpunit.cache,test-results',
                '--skip-files', 'code-smell-explorer/data.js,code-smell-explorer/sources.js,trivy/report.json',
                '.', ...args,
            ]);
            break;
        default:
            throw new Error(`Perintah audit tidak dikenal: ${action}`);
    }
} catch (error) {
    console.error(error.message);
    process.exitCode = 1;
}
