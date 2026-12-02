// Runs what the app asks of ICU (Loupe's tokenizer, transliterator and search) in php-wasm with intl, once with
// the full ICU data and once with build/icu/icudt74l.dat (scripts/trim-icu.sh), and compares the output.
// Usage: node scripts/icu-check.mjs   (needs build/app from scripts/build-bundle.sh)
import { PHP } from '@php-wasm/universal';
import { loadNodeRuntime, createNodeFsMountHandler } from '@php-wasm/node';
import fs, { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const HERE = dirname(dirname(fileURLToPath(import.meta.url)));
const TRIMMED = join(HERE, 'build/icu/icudt74l.dat');

const CODE = String.raw`<?php
require '/app/vendor/autoload.php';
use Loupe\Loupe\Configuration;
use Loupe\Loupe\LoupeFactory;
use Loupe\Loupe\SearchParameters;
use Loupe\Matcher\Tokenizer\Tokenizer;

$out = [];
// Tells the two data sets apart: Afrikaans locale data is not in the trimmed one
$out['af locale data'] = ResourceBundle::create('af', null, false) instanceof ResourceBundle ? 'present' : 'absent';
$out['transliterate'] = Transliterator::create('NFKD; [:Nonspacing Mark:] Remove; Latin-ASCII')
    ?->transliterate('Müller, Ærø, café, Łódź, naïve, Straße');
$out['normalize'] = Normalizer::normalize("e\u{0301}", Normalizer::FORM_C) === "\u{00E9}" ? 'ok' : 'wrong';
$texts = [
    'en' => "The U.S. economy's growth slowed to 2.5% in Q3, e-mail says.",
    'de' => 'Bundesländer verständigen sich auf Straßenbahn-Förderung für Großstädte.',
    'fr' => "L'économie française s'est redressée au troisième trimestre, d'après l'Insee.",
    'ja' => '日本の経済成長率は第3四半期に鈍化した。',
];
foreach ($texts as $language => $text) {
    $out["tokens $language"] = implode('|', new Tokenizer()->tokenize($text, false)->allTerms());
}

$loupe = new LoupeFactory()->createInMemory(
    Configuration::create()->withPrimaryKey('id')->withSearchableAttributes(['title'])->withLanguages(['en', 'de', 'fr']),
);
$loupe->addDocuments([
    ['id' => 1, 'title' => 'Müller wins the Zürich marathon'],
    ['id' => 2, 'title' => 'Café culture in Montréal'],
    ['id' => 3, 'title' => 'Straßenbahn für Großstädte'],
    ['id' => 4, 'title' => 'Economy grows faster than expected'],
]);
foreach (['muller', 'zurich', 'cafe', 'montreal', 'strassenbahn', 'grossstadte', 'econom', 'expectd'] as $query) {
    $hits = $loupe->search(SearchParameters::create()->withQuery($query))->toArray()['hits'];
    $out["search $query"] = implode(',', array_column($hits, 'id'));
}
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
`;

// ICU reads its data when the runtime starts, so the trimmed file has to replace the one the loader reads
const readFileSyncOriginal = fs.readFileSync;
async function run(icuData) {
  fs.readFileSync = (path, ...rest) =>
    icuData && String(path).endsWith('/icu.dat') ? icuData : readFileSyncOriginal(path, ...rest);
  const php = new PHP(await loadNodeRuntime('8.5', { extensions: ['intl'], emscriptenOptions: { processId: 1 } }));
  fs.readFileSync = readFileSyncOriginal;
  php.mkdir('/app');
  await php.mount('/app', createNodeFsMountHandler(join(HERE, 'build', 'app')));
  const res = await php.run({ code: CODE });
  if (res.exitCode !== 0 || !res.text.startsWith('{')) throw new Error(`PHP failed: ${res.text}\n${res.errors}`);
  return JSON.parse(res.text);
}

const full = await run(null);
const trimmed = await run(readFileSync(TRIMMED));
let differences = 0;
for (const key of Object.keys(full)) {
  const same = full[key] === trimmed[key];
  if (!same && key !== 'af locale data') differences++;
  console.log(`${same ? '=' : '≠'} ${key}: ${full[key]}${same ? '' : ` | trimmed: ${trimmed[key]}`}`);
}
console.log(differences === 0 ? 'trimmed ICU data gives the same results' : `${differences} differences`);
process.exit(differences === 0 && trimmed['af locale data'] === 'absent' ? 0 : 1);
