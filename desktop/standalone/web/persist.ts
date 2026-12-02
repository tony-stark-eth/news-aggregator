// Keeps the app's mutable files (SQLite database, Loupe search index, PHP sessions) and the cookies of the worker's
// cookie store in IndexedDB, so the standalone app keeps its data across starts. MEMFS stays the working copy: the
// store is filled from it after each request (only files whose mtime or size changed) and written back on boot.
// OPFS would be cheaper but is missing on Tauri's app:// scheme (WebKitGTK), IndexedDB works everywhere.
import { HttpCookieStore, type PHP } from '@php-wasm/universal';

/** Paths below /app/var that hold state; cache and logs are rebuilt by PHP. */
export const PERSISTED = ['/app/var/data.db', '/app/var/loupe', '/app/var/sessions'];
const DB_NAME = 'news-aggregator-standalone';
const FILES = 'files';
const META = 'meta';

type Stat = { mtime: Date; size: number };
type Fs = { stat(path: string): Stat };

function request<T>(req: IDBRequest<T>): Promise<T> {
  return new Promise((resolve, reject) => { req.onsuccess = () => resolve(req.result); req.onerror = () => reject(req.error); });
}

function done(tx: IDBTransaction): Promise<void> {
  return new Promise((resolve, reject) => { tx.oncomplete = () => resolve(); tx.onerror = () => reject(tx.error); tx.onabort = () => reject(tx.error); });
}

async function open(): Promise<IDBDatabase> {
  const req = indexedDB.open(DB_NAME, 1);
  req.onupgradeneeded = () => { req.result.createObjectStore(FILES); req.result.createObjectStore(META); };
  return request(req);
}

/** The Emscripten module behind a PHP instance (its FS has stat(), PHP's API does not). */
function fsOf(php: PHP): Fs {
  const module = Object.getOwnPropertySymbols(php)
    .map((symbol) => (php as unknown as Record<symbol, { FS?: Fs }>)[symbol])
    .find((value) => typeof value?.FS?.stat === 'function');
  if (!module?.FS) throw new Error('no Emscripten FS on the PHP instance');
  return module.FS;
}

function walk(php: PHP, path: string, out: string[]): string[] {
  if (php.isDir(path)) {
    for (const name of php.listFiles(path)) walk(php, `${path}/${name}`, out);
  } else if (php.isFile(path)) {
    out.push(path);
  }
  return out;
}

async function sha256(bytes: Uint8Array): Promise<string> {
  const digest = new Uint8Array(await crypto.subtle.digest('SHA-256', bytes));
  return Array.from(digest, (b) => b.toString(16).padStart(2, '0')).join('');
}

/** Cookie store of the request handler that writes each change through to IndexedDB. */
class PersistentCookieStore extends HttpCookieStore {
  constructor(private readonly save: (cookies: Record<string, string>) => void) { super(); }

  override rememberCookiesFromResponseHeaders(headers: Record<string, string[]>): void {
    const before = JSON.stringify(this.cookies);
    super.rememberCookiesFromResponseHeaders(headers);
    if (JSON.stringify(this.cookies) !== before) this.save({ ...this.cookies });
  }
}

export type Restored = 'fresh' | 'restored' | 'discarded';

export class Persistence {
  readonly cookieStore: PersistentCookieStore;
  private readonly fs: Fs;
  private seen = new Map<string, string>();
  private queue: Promise<void> = Promise.resolve();
  saves = 0;
  savedBytes = 0;

  private constructor(private readonly php: PHP, private readonly db: IDBDatabase) {
    this.fs = fsOf(php);
    this.cookieStore = new PersistentCookieStore((cookies) => {
      this.queue = this.queue.then(async () => {
        const tx = this.db.transaction(META, 'readwrite');
        tx.objectStore(META).put(cookies, 'cookies');
        await done(tx);
      }).catch((error: unknown) => console.error('[standalone] saving cookies failed', error));
    });
  }

  /** Puts the stored files over the unpacked bundle. The stored state belongs to the bundle whose database it
   * started from: a new bundle (other schema, other seed) starts fresh, as there are no migrations between them yet. */
  static async boot(php: PHP): Promise<{ persistence: Persistence; restored: Restored; files: number }> {
    const db = await open();
    const self = new Persistence(php, db);
    const base = await sha256(php.readFileAsBuffer(PERSISTED[0]));
    const tx = db.transaction([FILES, META], 'readonly');
    const [storedBase, keys, cookies] = await Promise.all([
      request(tx.objectStore(META).get('base') as IDBRequest<string | undefined>),
      request(tx.objectStore(FILES).getAllKeys() as IDBRequest<string[]>),
      request(tx.objectStore(META).get('cookies') as IDBRequest<Record<string, string> | undefined>),
    ]);

    let restored: Restored = storedBase === undefined ? 'fresh' : storedBase === base ? 'restored' : 'discarded';
    if (restored === 'restored') {
      const read = db.transaction(FILES, 'readonly').objectStore(FILES);
      const files = await Promise.all(keys.map((key) => request(read.get(key) as IDBRequest<Uint8Array>).then((data) => [key, data] as const)));
      for (const path of PERSISTED) {
        if (php.isDir(path)) php.rmdir(path, { recursive: true });
        else if (php.isFile(path)) php.unlink(path);
      }
      for (const [path, data] of files) {
        php.mkdir(path.slice(0, path.lastIndexOf('/')));
        php.writeFile(path, data);
      }
      if (cookies) self.cookieStore.cookies = cookies;
    } else {
      const clear = db.transaction([FILES, META], 'readwrite');
      clear.objectStore(FILES).clear();
      clear.objectStore(META).clear();
      await done(clear);
    }
    php.mkdir('/app/var/sessions');
    // Everything as it is now counts as seen; a fresh store gets the whole set once
    const files = self.scan();
    if (restored !== 'restored') {
      await self.write(files, []);
      const meta = db.transaction(META, 'readwrite');
      meta.objectStore(META).put(base, 'base');
      await done(meta);
    }
    self.remember(files);
    return { persistence: self, restored, files: files.length };
  }

  private scan(): string[] {
    return PERSISTED.flatMap((path) => walk(this.php, path, []));
  }

  private stamp(path: string): string {
    const stat = this.fs.stat(path);
    return `${stat.mtime.getTime()}:${stat.size}`;
  }

  private remember(paths: string[]): void {
    this.seen = new Map(paths.map((path) => [path, this.stamp(path)]));
  }

  private async write(changed: string[], removed: string[]): Promise<void> {
    if (changed.length === 0 && removed.length === 0) return;
    // Read all bytes before the transaction: it must not wait on anything but its own requests
    const data = changed.map((path) => [path, this.php.readFileAsBuffer(path).slice()] as const);
    const tx = this.db.transaction(FILES, 'readwrite');
    const store = tx.objectStore(FILES);
    for (const [path, bytes] of data) { store.put(bytes, path); this.savedBytes += bytes.length; }
    for (const path of removed) store.delete(path);
    await done(tx);
    this.saves++;
  }

  /** Stores what the last request changed. Saves run one after another, in the order of the requests. */
  sync(): Promise<void> {
    this.queue = this.queue.then(async () => {
      const paths = this.scan();
      const now = new Map(paths.map((path) => [path, this.stamp(path)]));
      const changed = paths.filter((path) => this.seen.get(path) !== now.get(path));
      const removed = [...this.seen.keys()].filter((path) => !now.has(path));
      this.seen = now;
      await this.write(changed, removed);
    }).catch((error: unknown) => console.error('[standalone] saving files failed', error));
    return this.queue;
  }
}
