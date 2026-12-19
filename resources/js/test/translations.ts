import type { Translations } from "@/lib/i18n";
import ui from "./translations.json";

/**
 * The English `ui` strings the app shell reads, as the server would share them.
 * Kept in JSON so `TranslationParityTest` can check them against `lang/en/ui.php`.
 */
export const englishUi: Translations = ui;

export const englishTranslations: Translations = { ui: englishUi };
