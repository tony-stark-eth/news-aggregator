// Release job of .github/workflows/standalone.yml: collects the downloaded build artifacts into <out>/assets (names
// without spaces, which GitHub would turn into dots), copies the installers without the version into <out>/latest
// (the README links them on the fixed release app-updates), writes <out>/latest.json for the Tauri updater and
// <out>/NOTES.md. Usage: node release-files.mjs <artifacts dir> <out dir> <tag app-vX.Y.Z> <owner/repo>
import { copyFileSync, mkdirSync, readdirSync, readFileSync, statSync, writeFileSync } from 'node:fs';
import { basename, join } from 'node:path';

const [source, out, tag, repository] = process.argv.slice(2);
if (!source || !out || !/^app-v\d+\.\d+\.\d+$/.test(tag ?? '') || !/^[\w.-]+\/[\w.-]+$/.test(repository ?? '')) {
  console.error('Usage: node release-files.mjs <artifacts dir> <out dir> <tag app-vX.Y.Z> <owner/repo>');
  process.exit(1);
}
const version = tag.slice('app-v'.length);

const files = (dir) =>
  readdirSync(dir).flatMap((name) => {
    const path = join(dir, name);
    return statSync(path).isDirectory() ? files(path) : [path];
  });

// The macOS updater archive is named after the app only; give it the version and architecture like the others
const assetName = (path) =>
  basename(path)
    .replace(/^(.*)\.app\.tar\.gz(\.sig)?$/, `$1_${version}_aarch64.app.tar.gz$2`)
    .replaceAll(' ', '-');

const assets = join(out, 'assets');
mkdirSync(assets, { recursive: true });
const names = [];
for (const path of files(source)) {
  const name = assetName(path);
  if (names.includes(name)) {
    console.error(`Two artifacts named ${name}`);
    process.exit(1);
  }
  copyFileSync(path, join(assets, name));
  names.push(name);
}

// The installers once more without the version, so a link to them on the fixed release app-updates always gets the
// newest build: News-Aggregator-Standalone_arm64.apk, _x64-setup.exe, _x64_en-US.msi, _aarch64.dmg, _amd64.AppImage,
// _amd64.deb
const installerFiles = ['.apk', '-setup.exe', '.msi', '.dmg', '.AppImage', '.deb'];
const latest = join(out, 'latest');
mkdirSync(latest, { recursive: true });
for (const suffix of installerFiles) {
  const name = names.find((candidate) => candidate.endsWith(suffix));
  if (!name || !name.includes(`_${version}_`)) {
    console.error(`No ${suffix} file with the version ${version} in its name`);
    process.exit(1);
  }
  copyFileSync(join(assets, name), join(latest, name.replace(`_${version}_`, '_')));
}

// The updater's platform keys (https://v2.tauri.app/plugin/updater/): which file installs the update on each
const updaters = {
  'linux-x86_64': (name) => name.endsWith('.AppImage'),
  'windows-x86_64': (name) => name.endsWith('-setup.exe'),
  'darwin-aarch64': (name) => name.endsWith('.app.tar.gz'),
};
const platforms = {};
for (const [platform, matches] of Object.entries(updaters)) {
  const name = names.find(matches);
  if (!name || !names.includes(`${name}.sig`)) {
    console.error(`No signed updater file for ${platform}`);
    process.exit(1);
  }
  platforms[platform] = {
    signature: readFileSync(join(assets, `${name}.sig`), 'utf8').trim(),
    url: `https://github.com/${repository}/releases/download/${tag}/${name}`,
  };
}
// An installed app looks for {os}-{arch}-{installer} first, then {os}-{arch}: an MSI installation must get the MSI,
// not the NSIS setup (https://v2.tauri.app/plugin/updater/)
const installers = {
  'windows-x86_64-msi': (name) => name.endsWith('.msi'),
  'windows-x86_64-nsis': (name) => name.endsWith('-setup.exe'),
  'linux-x86_64-appimage': (name) => name.endsWith('.AppImage'),
  'darwin-aarch64-app': (name) => name.endsWith('.app.tar.gz'),
};
for (const [platform, matches] of Object.entries(installers)) {
  const name = names.find(matches);
  if (name && names.includes(`${name}.sig`)) {
    platforms[platform] = {
      signature: readFileSync(join(assets, `${name}.sig`), 'utf8').trim(),
      url: `https://github.com/${repository}/releases/download/${tag}/${name}`,
    };
  } else if (platform === 'windows-x86_64-msi') {
    console.error('No signed MSI: an MSI installation would get the NSIS setup');
    process.exit(1);
  }
}
const releaseUrl = `https://github.com/${repository}/releases/tag/${tag}`;
writeFileSync(
  join(out, 'latest.json'),
  `${JSON.stringify({ version, notes: `Release notes: ${releaseUrl}`, pub_date: new Date().toISOString(), platforms }, null, 2)}\n`,
);

const pick = (test) => names.filter(test).map((name) => `\`${name}\``).join(', ') || '(none)';
writeFileSync(
  join(out, 'NOTES.md'),
  `News Aggregator without a server: the whole app runs on your device (PHP in WebAssembly, SQLite), nothing to host.

| Platform | Download |
| --- | --- |
| Android (arm64) | ${pick((n) => n.endsWith('.apk'))} |
| Windows | ${pick((n) => n.endsWith('-setup.exe') || n.endsWith('.msi'))} |
| macOS (Apple silicon) | ${pick((n) => n.endsWith('.dmg'))} |
| Linux | ${pick((n) => n.endsWith('.AppImage') || n.endsWith('.deb'))} |

The Windows and macOS builds are not signed for the operating system: Windows SmartScreen asks to confirm ("More info", "Run anyway"), macOS needs right-click → Open the first time. The \`.sig\` files and \`latest.json\` are for the app's updater. Demo login: \`demo@localhost\` / \`standalone-demo\`.
`,
);
console.log(`${names.length} files, updater for ${Object.keys(platforms).join(', ')}`);
