// Sets the standalone app's version (tauri/src-tauri/tauri.conf.json) from a release tag app-v<version>; the
// Android version code follows from it. Usage, from desktop/standalone/tauri: node ../scripts/set-app-version.mjs 0.2.0
// Plain x.y.z only: Windows installers (MSI) take no pre-release label.
import { readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const version = process.argv[2] ?? '';
if (!/^\d+\.\d+\.\d+$/.test(version)) {
  console.error(`Not a plain x.y.z version: "${version}"`);
  process.exit(1);
}
const file = fileURLToPath(new URL('../tauri/src-tauri/tauri.conf.json', import.meta.url));
const config = JSON.parse(readFileSync(file, 'utf8'));
config.version = version;
writeFileSync(file, `${JSON.stringify(config, null, 2)}\n`);
console.log(`Version ${version}`);
