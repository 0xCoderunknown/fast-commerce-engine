/**
 * 📦 RELEASE PACKAGER (0-Dependency)
 *
 * Copies production plugin files into build/woocommerce-whatsapp-commerce/
 * and packages build/woocommerce-whatsapp-commerce.zip for 1-click WordPress upload.
 *
 * Usage: npm run build
 */
const fs = require('fs');
const path = require('path');
const { execSync } = require('child_process');

const ROOT_DIR = path.resolve(__dirname, '..');
const BUILD_DIR = path.join(ROOT_DIR, 'build');
const PLUGIN_SLUG = 'woocommerce-whatsapp-commerce';
const STAGE_DIR = path.join(BUILD_DIR, PLUGIN_SLUG);
const ZIP_PATH = path.join(BUILD_DIR, `${PLUGIN_SLUG}.zip`);

const INCLUDE_DIRS = ['assets', 'backend', 'core', 'frontend', 'integrations', 'modules'];
const INCLUDE_FILES = [
    'woocommerce-whatsapp-commerce.php',
    'features.php',
    'uninstall.php',
    'README.md',
    'LICENSE'
];

function copyRecursive(src, dest) {
    if (!fs.existsSync(src)) return;
    const stat = fs.statSync(src);
    if (stat.isDirectory()) {
        fs.mkdirSync(dest, { recursive: true });
        for (const entry of fs.readdirSync(src)) {
            if (entry.startsWith('.') || entry === 'node_modules') continue;
            copyRecursive(path.join(src, entry), path.join(dest, entry));
        }
    } else {
        fs.mkdirSync(path.dirname(dest), { recursive: true });
        fs.copyFileSync(src, dest);
    }
}

function buildZip() {
    if (fs.existsSync(STAGE_DIR)) {
        fs.rmSync(STAGE_DIR, { recursive: true, force: true });
    }
    if (fs.existsSync(ZIP_PATH)) {
        fs.rmSync(ZIP_PATH, { force: true });
    }
    fs.mkdirSync(STAGE_DIR, { recursive: true });

    for (const dir of INCLUDE_DIRS) {
        copyRecursive(path.join(ROOT_DIR, dir), path.join(STAGE_DIR, dir));
    }
    for (const file of INCLUDE_FILES) {
        copyRecursive(path.join(ROOT_DIR, file), path.join(STAGE_DIR, file));
    }

    if (process.platform === 'win32') {
        execSync(
            `powershell -NoProfile -Command "Compress-Archive -Path '${STAGE_DIR}' -DestinationPath '${ZIP_PATH}' -Force"`,
            { stdio: 'inherit' }
        );
    } else {
        execSync(`cd "${BUILD_DIR}" && zip -rq "${ZIP_PATH}" "${PLUGIN_SLUG}"`, { stdio: 'inherit' });
    }

    console.log(`✅ Built production ZIP: ${ZIP_PATH}`);
}

buildZip();
