/** The colors a scheme shows now: what the merchant chose, or its original ones. */
export function schemeColors(theme, code) {
    const scheme = theme.schemes.find((item) => item.code === code);
    if (!scheme) {
        return null;
    }

    return Object.fromEntries(scheme.fields.map(({ name, role }) => [role, theme.values[name] ?? scheme.colors[role]]));
}
