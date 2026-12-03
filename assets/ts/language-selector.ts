/**
 * Language selector — switches article cards between available translation languages.
 *
 * Articles with translations have a `data-translations` JSON attribute containing
 * the translations map: {"en": {"title": "...", "summary": "..."}, "de": {...}, ...}
 *
 * The selector reads the user's preferred language from localStorage and applies
 * the matching translation to each article card. Falls back to the server-rendered
 * default text when a language is not available for a given article.
 *
 * Persists preference in localStorage.
 */
const STORAGE_KEY = "display-language";
const DEFAULT_LANG = "en";

interface Translation {
  title: string;
  summary: string | null;
  keywords: string[] | null;
}

type TranslationsMap = Record<string, Translation>;

function getPreference(): string {
  return localStorage.getItem(STORAGE_KEY) || DEFAULT_LANG;
}

function applyLanguage(lang: string): void {
  // Cards and the members of a story page (templates/story/_story.html.twig) carry the same data-lang-* parts
  const cards = document.querySelectorAll<HTMLElement>("[data-article-card], [data-story-member]");

  for (const card of cards) {
    const translationsRaw = card.dataset["translations"];
    const titleEl = card.querySelector<HTMLElement>("[data-lang-title]");
    const summaryEl = card.querySelector<HTMLElement>("[data-lang-summary]");

    if (!translationsRaw || translationsRaw === "null") {
      continue;
    }

    let translations: TranslationsMap;
    try {
      translations = JSON.parse(translationsRaw) as TranslationsMap;
    } catch {
      continue;
    }

    const translation = translations[lang];

    if (titleEl) {
      if (translation) {
        titleEl.textContent = translation.title;
      } else {
        // Fall back to server-rendered default
        const defaultTitle = card.dataset["titleDefault"];
        if (defaultTitle) {
          titleEl.textContent = defaultTitle;
        }
      }
    }

    if (summaryEl) {
      if (translation?.summary) {
        summaryEl.textContent = translation.summary;
      } else {
        const defaultSummary = card.dataset["summaryDefault"];
        if (defaultSummary) {
          summaryEl.textContent = defaultSummary;
        }
      }
    }

    // Swap keywords (only if translation has non-empty keywords)
    const keywordsEl = card.querySelector<HTMLElement>("[data-lang-keywords]");
    if (keywordsEl && translation?.keywords && translation.keywords.length > 0) {
      // Same as the card: at most three, plain text (textContent, so a keyword cannot inject markup)
      const label = document.createElement("span");
      label.className = "sr-only";
      label.textContent = "Keywords: ";
      keywordsEl.replaceChildren(label, translation.keywords.slice(0, 3).join(" · "));
    }
  }

  // Mark the chosen language in the account menu
  const options = document.querySelectorAll<HTMLElement>(".lang-option");
  for (const opt of options) {
    const active = opt.dataset["lang"] === lang;
    opt.classList.toggle("active", active);
    opt.setAttribute("aria-pressed", active ? "true" : "false");
  }
}

function init(): void {
  // The language buttons sit in the account menu of the top bar; the login page has none
  const options = document.querySelectorAll<HTMLElement>(".lang-option");
  if (options.length === 0) return;

  const current = getPreference();
  applyLanguage(current);

  for (const opt of options) {
    opt.addEventListener("click", (e) => {
      e.preventDefault();
      const lang = opt.dataset["lang"];
      if (!lang) return;

      localStorage.setItem(STORAGE_KEY, lang);
      applyLanguage(lang);

      // Close the dropdown by blurring
      const activeEl = document.activeElement;
      if (activeEl instanceof HTMLElement) {
        activeEl.blur();
      }
    });
  }
}

if (document.readyState === "loading") {
  document.addEventListener("DOMContentLoaded", init);
} else {
  init();
}
