// The PGlite "class" handed to php-wasm. pdo_pglite calls `new PGlite(dsnPath)` without options on every
// PDO connect and `close()` when PHP releases the handle. PGlite is single-connection and `memory://` is per
// instance, so each data dir maps to one shared, never-closed instance that has pgvector loaded.
import { PGlite } from '@electric-sql/pglite';
import { vector } from '@electric-sql/pglite-pgvector';

const instances = new Map();
const int8Parser = (v) => (/^-?\d{1,10}$/.test(v) && Math.abs(Number(v)) <= 2147483647 ? Number(v) : v);

// `dataDir` (e.g. 'memory://' or a directory in Node, 'idb://news' in a browser) replaces whatever the PDO DSN
// names; without it the DSN's path is used.
export function sharedPGlite({ dataDir, ...options } = {}) {
  return function SharedPGlite(dsnDataDir) {
    const key = dataDir ?? dsnDataDir ?? 'memory://';
    if (!instances.has(key)) {
      const db = new PGlite(key, { extensions: { vector }, ...options });
      // pdo_pglite closes the instance when PDO goes away (end of each request).
      db.close = async () => {};
      // php-wasm is wasm32 (PHP_INT_SIZE 4) and pdo_pglite returns every int8 as a string, so COUNT(*) arrives
      // as "3" and `: int` return types fail. Like pdo_sqlite on 32-bit: an int if it fits, else the string.
      const query = db.query.bind(db);
      db.query = (sql, params, options) => query(sql, params, options?.parsers
        ? { ...options, parsers: { ...options.parsers, 20: int8Parser } }
        : options);
      instances.set(key, db);
    }
    return instances.get(key);
  };
}

export const pgliteInstances = instances;
