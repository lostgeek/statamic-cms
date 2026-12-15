const isBlank = (value) => value === null
    || value === undefined
    || value === ''
    || (Array.isArray(value) && value.length === 0)
    || (typeof value === 'object' && Object.keys(value).length === 0);

/**
 * Returns the localizations with the given site's values replaced.
 *
 * Blank values are left out so they fall back to the default site, and
 * null is returned once there is nothing left, so no empty keys get saved.
 */
export function withSiteLocalizations(localizations, site, values) {
    const result = { ...(localizations ?? {}) };
    const filled = Object.fromEntries(Object.entries(values ?? {}).filter(([, value]) => !isBlank(value)));

    if (Object.keys(filled).length) {
        result[site] = filled;
    } else {
        delete result[site];
    }

    return Object.keys(result).length ? result : null;
}

export function withLocalization(localizations, site, key, value) {
    return withSiteLocalizations(localizations, site, { ...(localizations?.[site] ?? {}), [key]: value });
}
