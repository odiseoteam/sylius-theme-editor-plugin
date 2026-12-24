/*
 * Merges the JSON of the installation guide into an application, as whoever follows it does by hand:
 *
 *     node .github/scripts/apply-guide.mjs <app dir>
 *
 * Reading it from the guide proves the guide, and not a copy of it.
 */
import { existsSync, readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';

const app = process.argv[2];
if (!app) {
    console.error('Usage: node apply-guide.mjs <app dir>');
    process.exit(1);
}

const isObject = (value) => null !== value && 'object' === typeof value && !Array.isArray(value);
const merge = (target, source) => Object.entries(source).reduce(
    (result, [key, value]) => ({ ...result, [key]: isObject(value) && isObject(result[key]) ? merge(result[key], value) : value }),
    target,
);

const guide = readFileSync(fileURLToPath(new URL('../../doc/installation.md', import.meta.url)), 'utf8');
const blocks = [...guide.matchAll(/```json\n\/\/ (\S+)\n([\s\S]*?)```/g)];
if (3 !== blocks.length) {
    console.error(`Expected 3 JSON files in the guide, found ${blocks.length}.`);
    process.exit(1);
}

for (const [, file, json] of blocks) {
    const path = join(app, file);
    const current = existsSync(path) ? JSON.parse(readFileSync(path, 'utf8')) : {};
    writeFileSync(path, `${JSON.stringify(merge(current, JSON.parse(json)), null, 4)}\n`);
    console.log(`Changed ${file}`);
}
