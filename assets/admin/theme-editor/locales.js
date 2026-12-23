import { storage } from './dom.js';

// Where the texts of a section or a block are read from and written to. Its `values` are the common
// ones, that a language shows until it has its own in `translations`. `language` is the one on
// screen: { locale, defaultLocale }.

export const isDefault = ({ locale, defaultLocale }) => locale === defaultLocale;

/** The object a field is edited in. */
export function valuesOf(node, field, language) {
    if (!isDefault(language)) {
        return (node.translations[language.locale] ??= {});
    }
    // It has its own only when the default language of the channel changed: that is what the shop shows.
    const own = node.translations[language.locale];

    return own && field.name in own ? own : node.values;
}

/** What the shop shows of each field that is empty in valuesOf(). */
export function defaultsOf(node, field, language) {
    return valuesOf(node, field, language) === node.values ? node.defaults : { ...node.defaults, ...node.values };
}

export const shownValue = (node, name, { locale }) => node.translations[locale]?.[name] ?? node.values[name] ?? node.defaults[name];

/** The fields to edit: in another language, only the ones that can differ. Data of the page already comes translated. */
export function editableFields(node, language) {
    return isDefault(language) ? node.fields : node.fields.filter((field) => field.translatable && !node.bindings?.[field.name]);
}

/** Without the languages that say nothing: they are there because somebody looked at them. */
export const writtenTranslations = (translations) => Object.fromEntries(Object.entries(translations).filter(([, values]) => Object.keys(values).length > 0));

/** Reads (no code) or writes the language on screen, for as long as the tab is open. One the channel does not have is forgotten. */
export function rememberLocale({ channel, locales, defaultLocale }, code) {
    const stored = storage(sessionStorage, `odiseo-theme-editor:locale:${channel}`, code) ?? code;

    return locales.some((locale) => locale.code === stored) ? stored : defaultLocale;
}
