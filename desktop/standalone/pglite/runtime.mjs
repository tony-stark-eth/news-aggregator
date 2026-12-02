// Boots seanmorris php-cgi-wasm 8.5 with the extensions the app needs, a shared PGlite (pgvector) behind
// pdo_pglite, and the app bundle copied into MEMFS at /app.
import { PhpCgiNode } from 'php-cgi-wasm/PhpCgiNode';
import libxml from 'php-wasm-libxml';
import mbstring from 'php-wasm-mbstring';
import iconv from 'php-wasm-iconv';
import intl from 'php-wasm-intl';
import dom from 'php-wasm-dom';
import xml from 'php-wasm-xml';
import simplexml from 'php-wasm-simplexml';
import xmlwriter from 'php-wasm-xmlwriter';
import xmlreader from 'php-wasm-xmlreader';
import zlib from 'php-wasm-zlib';
import libzip from 'php-wasm-libzip';
import openssl from 'php-wasm-openssl';
import sqlite from 'php-wasm-sqlite';
import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { sharedPGlite } from './pglite-class.mjs';

export const sharedLibs = [libxml, mbstring, iconv, intl, dom, xml, simplexml, xmlwriter, xmlreader, zlib, libzip, openssl, sqlite];

// appDir is copied to /app; extraFiles ({vfsPath: contents}) are written after it. php-cgi-wasm re-instantiates
// the runtime (empty MEMFS) after every request that exits non-zero (a PHP fatal error), so both are written
// again after each refresh.
export async function createPhp({ dataDir = 'memory://', ini = '', appDir, extraFiles = {} } = {}) {
  const php = new PhpCgiNode({
    version: '8.5',
    docroot: '/app/public',
    prefix: '/',
    entrypoint: 'index.php',
    sharedLibs,
    PGlite: sharedPGlite({ dataDir }),
    ini: `memory_limit=512M
opcache.enable=1
opcache.enable_cli=1
display_errors=0
log_errors=1
error_log=/tmp/php-error.log
${ini}`,
  });
  const load = (bin) => {
    const t = performance.now();
    const files = appDir ? copyTree(bin.FS, appDir, '/app') : 0;
    for (const [path, data] of Object.entries(extraFiles)) bin.FS.writeFile(path, data);
    return { files, ms: Math.round(performance.now() - t) };
  };
  const refresh = php.refresh.bind(php);
  php.refresh = () => (php.binary = refresh().then((bin) => {
    const { ms } = load(bin);
    console.warn(`runtime refreshed after a failed request; app files copied again in ${ms} ms`);
    return bin;
  }));
  const bin = await php.binary;
  const loaded = load(bin);
  return { php, bin, loaded };
}

export function copyTree(FS, hostDir, vfsDir) {
  let n = 0;
  const walk = (src, dst) => {
    try { FS.mkdir(dst); } catch {}
    for (const e of readdirSync(src, { withFileTypes: true })) {
      const s = join(src, e.name);
      const d = `${dst}/${e.name}`;
      if (e.isDirectory()) walk(s, d);
      else if (e.isFile()) { FS.writeFile(d, readFileSync(s)); n++; }
    }
  };
  walk(hostDir, vfsDir);
  return n;
}
