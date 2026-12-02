// Step 1: PHP 8.5 (seanmorris php-wasm) opens PDO on PGlite, plain SQL plus pgvector.
import { PhpNode } from 'php-wasm/PhpNode';
import { sharedPGlite } from './pglite-class.mjs';

const t0 = performance.now();
const php = new PhpNode({ version: '8.5', PGlite: sharedPGlite() });
let out = '';
let err = '';
php.addEventListener('output', (e) => { out += e.detail.join(''); });
php.addEventListener('error', (e) => { err += e.detail.join(''); });
await php.binary;
console.log(`runtime ready: ${Math.round(performance.now() - t0)} ms`);

const code = String.raw`<?php
echo 'PHP ', PHP_VERSION, ' drivers: ', implode(',', PDO::getAvailableDrivers()), "\n";
$pdo = new PDO('pgsql:memory://');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
echo 'server: ', $pdo->query('SELECT version()')->fetchColumn(), "\n";
$pdo->exec('CREATE TABLE t (id SERIAL PRIMARY KEY, name TEXT NOT NULL, created TIMESTAMPTZ DEFAULT now())');
$st = $pdo->prepare('INSERT INTO t (name) VALUES (:n)');
foreach (['alpha', 'beta', "o'brien"] as $n) { $st->execute(['n' => $n]); }
echo 'lastInsertId: ', $pdo->lastInsertId('t_id_seq'), "\n";
$st = $pdo->prepare('SELECT id, name FROM t WHERE id > ? ORDER BY id');
$st->execute([1]);
echo 'rows: ', json_encode($st->fetchAll(PDO::FETCH_ASSOC)), "\n";
$pdo->beginTransaction(); $pdo->exec("INSERT INTO t (name) VALUES ('rolled back')"); $pdo->rollBack();
echo 'count after rollback: ', $pdo->query('SELECT COUNT(*) FROM t')->fetchColumn(), "\n";
$pdo->exec('CREATE EXTENSION IF NOT EXISTS vector');
$pdo->exec('CREATE TABLE v (id INT PRIMARY KEY, embedding vector(3))');
$pdo->exec("INSERT INTO v VALUES (1, '[1,0,0]'), (2, '[0,1,0]'), (3, '[0.9,0.1,0]')");
$st = $pdo->prepare('SELECT id, embedding <=> CAST(:q AS vector) AS d FROM v ORDER BY d LIMIT 2');
$st->execute(['q' => '[1,0,0]']);
echo 'nearest: ', json_encode($st->fetchAll(PDO::FETCH_ASSOC)), "\n";
try { $pdo->exec('SELECT * FROM missing'); } catch (PDOException $e) { echo 'error ok: ', $e->getCode(), ' ', strtok($e->getMessage(), "\n"), "\n"; }
// A second PDO must see the same database (one PGlite per DSN).
$pdo2 = new PDO('pgsql:memory://');
echo 'second connection count: ', $pdo2->query('SELECT COUNT(*) FROM t')->fetchColumn(), "\n";
`;
await php.run(code);
console.log(out.trim());
if (err.trim()) console.log('stderr:', err.trim().slice(0, 2000));
console.log(`total: ${Math.round(performance.now() - t0)} ms, rss ${Math.round(process.memoryUsage().rss / 1048576)} MB`);
process.exit(0);
