/**
 * Mood control on the dashboard (docs/ux/audit-2026-12.md, UX-26): a labelled range from -10 (tense) to
 * +10 (upbeat) in the "Mood" menu of the feed toolbar.
 *
 * While the range moves, the value and what it does are shown at once; 300ms after the last move the value
 * is stored (POST) and the page reloads through htmx. "Reset" and a double click go back to 0.
 */

let debounceTimer: ReturnType<typeof setTimeout> | null = null;
const DEBOUNCE_MS = 300;
const FILTER_FROM = 6;

function moodLabel(value: number): string {
  if (value === 0) return "Neutral";

  return value > 0 ? `Upbeat +${value}` : `Tense −${-value}`;
}

function moodEffect(value: number): string {
  if (value === 0) return "Articles are ordered by score only.";
  const tone = value > 0 ? "upbeat" : "tense";
  const opposite = value > 0 ? "tense" : "upbeat";

  return Math.abs(value) >= FILTER_FROM
    ? `Moves ${tone} articles up and hides ${opposite} ones.`
    : `Moves ${tone} articles up.`;
}

function postSentiment(url: string, value: number): void {
  const body = new URLSearchParams();
  body.set("value", String(value));

  fetch(url, {
    method: "POST",
    headers: { "Content-Type": "application/x-www-form-urlencoded" },
    body,
  }).then(() => {
    // Reload the page through htmx (feed, mood button and counts)
    const htmx = (window as unknown as Record<string, unknown>)["htmx"] as
      | { ajax: (method: string, url: string, target: string) => void }
      | undefined;
    if (htmx && document.getElementById("article-feed")) {
      htmx.ajax("GET", window.location.href, "body");
      return;
    }
    window.location.reload();
  });
}

function show(slider: HTMLInputElement, value: number): void {
  slider.setAttribute("aria-valuetext", moodLabel(value));
  const output = document.querySelector<HTMLElement>("[data-mood-value]");
  if (output) output.textContent = moodLabel(value);
  const effect = document.querySelector<HTMLElement>("[data-mood-effect]");
  if (effect) effect.textContent = moodEffect(value);
}

function slider(): HTMLInputElement | null {
  return document.getElementById("sentiment-slider") as HTMLInputElement | null;
}

function reset(): void {
  const range = slider();
  const url = range?.dataset["sentimentUrl"];
  if (!range || !url) return;

  range.value = "0";
  show(range, 0);
  if (debounceTimer !== null) {
    clearTimeout(debounceTimer);
  }
  postSentiment(url, 0);
}

// Delegated, because the htmx reload replaces the control
document.addEventListener("input", (event: Event) => {
  const range = event.target as HTMLElement;
  if (!(range instanceof HTMLInputElement) || range.id !== "sentiment-slider") return;
  const url = range.dataset["sentimentUrl"];
  if (!url) return;

  const value = parseInt(range.value, 10);
  show(range, value);

  if (debounceTimer !== null) {
    clearTimeout(debounceTimer);
  }
  debounceTimer = setTimeout(() => {
    postSentiment(url, value);
  }, DEBOUNCE_MS);
});

document.addEventListener("dblclick", (event: Event) => {
  if ((event.target as HTMLElement).id === "sentiment-slider") reset();
});

document.addEventListener("click", (event: Event) => {
  if ((event.target as HTMLElement).closest("[data-mood-reset]")) reset();
});

// The mood menu is a <details>: close it on a click elsewhere and on Escape
function closeMenu(): void {
  document.querySelector<HTMLDetailsElement>("details[data-mood][open]")?.removeAttribute("open");
}

document.addEventListener("click", (event: Event) => {
  if (!(event.target as HTMLElement).closest("[data-mood]")) closeMenu();
});

document.addEventListener("keydown", (event: KeyboardEvent) => {
  if (event.key === "Escape") closeMenu();
});
