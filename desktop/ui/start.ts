const KEY = 'serverUrl';

function normalize(raw: string): string | null {
  let value = raw.trim();
  if (value === '') return null;
  if (!/^[a-z][a-z0-9+.-]*:\/\//i.test(value)) value = `https://${value}`;
  try {
    const url = new URL(value);
    if (url.protocol !== 'https:' && url.protocol !== 'http:') return null;
    return url.toString().replace(/\/+$/, '');
  } catch {
    return null;
  }
}

function load(): string | null {
  try {
    return localStorage.getItem(KEY);
  } catch {
    return null;
  }
}

const input = document.getElementById('server') as HTMLInputElement;
const form = document.getElementById('connect') as HTMLFormElement;
const error = document.getElementById('error') as HTMLElement;
const saved = load();
const change = new URLSearchParams(window.location.search).get('change') === '1';

if (saved !== null && !change) {
  window.location.replace(saved);
} else if (saved !== null) {
  input.value = saved;
}

form.addEventListener('submit', (event) => {
  event.preventDefault();
  const url = normalize(input.value);
  if (url === null) {
    error.textContent = 'Enter a valid server address, for example https://news.example.org';
    error.hidden = false;
    return;
  }
  try {
    localStorage.setItem(KEY, url);
  } catch {
    // Storage unavailable: connect anyway, the address is asked again next time.
  }
  window.location.replace(url);
});
