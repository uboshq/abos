/**
 * ⭐ Material রূপের রঙের ধাঁচ — Google-এর নিজের যন্ত্রে বানানো (মালিক, ৩ ডিসেম্বর ২০২৬: "ম্যাটেরিয়ালের ডিফল্ট কালার বেগুনি …
 * গুগলের যে কালারগুলো আছে সবগুলোই যাতে দেওয়া যায় … পূর্ণাঙ্গভাবে ম্যাটেরিয়ালের মতো")।
 *
 * উৎস:
 *   • বেগুনি (ডিফল্ট) = M3-এর baseline ধাঁচ, Material Web-এর টোকেন হুবহু (m3.material.io/styles/color/static/baseline)।
 *   • Google নীল = Google Workspace-এর GM3 ধাঁচ — মালিকের ok পাওয়া নমুনা "google-material3.html"-এর মান হুবহু।
 *   • বাকি সব = বীজ রং থেকে Google-এর material-color-utilities 0.3.0 (Apache-2.0)-এর SchemeFidelity — Material Theme Builder-এর
 *     "Color match" নিয়ম (বীজের রং চেনা থাকে: লাল লালই, সবুজ সবুজই; 0.4.0-র ESM Node-এ ভাঙা); প্রতিটা ভূমিকার আলো ও অন্ধকার দুটোই।
 *
 * চালানো: `node scripts/material-colors.mjs` → resources/css/material-colors.css (হাতে টোকা নয়; ফাইলটা জমা থাকে, build-এ চলে না)।
 */
import { writeFileSync } from 'node:fs';
import { argbFromHex, hexFromArgb, Hct, SchemeFidelity, MaterialDynamicColors as C } from '@material/material-color-utilities';

/** বীজ রং — Google-এর ব্র্যান্ড আর Material রঙের তালিকার প্রধান রং */
export const SEEDS = {
    purple: null, // baseline (নিচে, হুবহু)
    blue: null, // Google GM3 (নিচে, হুবহু)
    indigo: '#3f51b5',
    cyan: '#00acc1',
    teal: '#009688',
    green: '#34a853',
    yellow: '#fbbc05',
    orange: '#ff9800',
    red: '#ea4335',
    pink: '#e91e63',
    brown: '#795548',
    // ⭐ পাঁচটা সবুজ — মালিক, ২০ ডিসেম্বর ২০২৬ (প্রতিটা রং বাছার জায়গায়)
    emerald: '#10b981',
    royal_emerald: '#009b77',
    jade: '#00a86b',
    royal_green: '#0b7a55',
    mint: '#34d399',
};

const ROLES = {
    primary: C.primary, 'on-primary': C.onPrimary, 'primary-container': C.primaryContainer, 'on-primary-container': C.onPrimaryContainer,
    secondary: C.secondary, 'on-secondary': C.onSecondary, 'secondary-container': C.secondaryContainer, 'on-secondary-container': C.onSecondaryContainer,
    tertiary: C.tertiary, 'on-tertiary': C.onTertiary, 'tertiary-container': C.tertiaryContainer, 'on-tertiary-container': C.onTertiaryContainer,
    surface: C.surface, 'surface-dim': C.surfaceDim, 'surface-bright': C.surfaceBright,
    'surface-c-lowest': C.surfaceContainerLowest, 'surface-c-low': C.surfaceContainerLow, 'surface-c': C.surfaceContainer,
    'surface-c-high': C.surfaceContainerHigh, 'surface-c-highest': C.surfaceContainerHighest,
    'on-surface': C.onSurface, 'on-surface-v': C.onSurfaceVariant, outline: C.outline, 'outline-v': C.outlineVariant,
    'inverse-surface': C.inverseSurface, 'inverse-on-surface': C.inverseOnSurface, 'inverse-primary': C.inversePrimary,
    error: C.error, 'on-error': C.onError, 'error-container': C.errorContainer, 'on-error-container': C.onErrorContainer,
};

/* M3 baseline (Material Web tokens, md.sys.color.*) — light, dark */
const BASELINE = [
    {
        primary: '#6750a4', 'on-primary': '#ffffff', 'primary-container': '#eaddff', 'on-primary-container': '#4f378b',
        secondary: '#625b71', 'on-secondary': '#ffffff', 'secondary-container': '#e8def8', 'on-secondary-container': '#4a4458',
        tertiary: '#7d5260', 'on-tertiary': '#ffffff', 'tertiary-container': '#ffd8e4', 'on-tertiary-container': '#633b48',
        surface: '#fef7ff', 'surface-dim': '#ded8e1', 'surface-bright': '#fef7ff',
        'surface-c-lowest': '#ffffff', 'surface-c-low': '#f7f2fa', 'surface-c': '#f3edf7', 'surface-c-high': '#ece6f0', 'surface-c-highest': '#e6e0e9',
        'on-surface': '#1d1b20', 'on-surface-v': '#49454f', outline: '#79747e', 'outline-v': '#cac4d0',
        'inverse-surface': '#322f35', 'inverse-on-surface': '#f5eff7', 'inverse-primary': '#d0bcff',
        error: '#b3261e', 'on-error': '#ffffff', 'error-container': '#f9dedc', 'on-error-container': '#8c1d18',
    },
    {
        primary: '#d0bcff', 'on-primary': '#381e72', 'primary-container': '#4f378b', 'on-primary-container': '#eaddff',
        secondary: '#ccc2dc', 'on-secondary': '#332d41', 'secondary-container': '#4a4458', 'on-secondary-container': '#e8def8',
        tertiary: '#efb8c8', 'on-tertiary': '#492532', 'tertiary-container': '#633b48', 'on-tertiary-container': '#ffd8e4',
        surface: '#141218', 'surface-dim': '#141218', 'surface-bright': '#3b383e',
        'surface-c-lowest': '#0f0d13', 'surface-c-low': '#1d1b20', 'surface-c': '#211f26', 'surface-c-high': '#2b2930', 'surface-c-highest': '#36343b',
        'on-surface': '#e6e0e9', 'on-surface-v': '#cac4d0', outline: '#938f99', 'outline-v': '#49454f',
        'inverse-surface': '#e6e0e9', 'inverse-on-surface': '#322f35', 'inverse-primary': '#6750a4',
        error: '#f2b8b5', 'on-error': '#601410', 'error-container': '#8c1d18', 'on-error-container': '#f9dedc',
    },
];

/* Google GM3 (Workspace) — মালিকের ok পাওয়া নমুনার মান; নমুনায় যা ছিল না তা Google-এর নীল বীজের TonalSpot থেকে */
const GOOGLE_BLUE = [
    {
        primary: '#0b57d0', 'on-primary': '#ffffff', 'primary-container': '#d3e3fd', 'on-primary-container': '#041e49',
        'secondary-container': '#c2e7ff', 'on-secondary-container': '#001d35',
        surface: '#f8fafd', 'surface-c-lowest': '#ffffff', 'surface-c-low': '#f0f4f9', 'surface-c': '#e9eef6', 'surface-c-high': '#dde3ea', 'surface-c-highest': '#e1e3e1',
        'on-surface': '#1f1f1f', 'on-surface-v': '#444746', outline: '#747775', 'outline-v': '#c4c7c5',
        error: '#b3261e', 'on-error': '#ffffff',
    },
    {
        primary: '#a8c7fa', 'on-primary': '#062e6f', 'primary-container': '#0842a0', 'on-primary-container': '#d3e3fd',
        'secondary-container': '#004a77', 'on-secondary-container': '#c2e7ff',
        surface: '#131314', 'surface-c-lowest': '#0e0e0e', 'surface-c-low': '#1b1b1b', 'surface-c': '#1e1f20', 'surface-c-high': '#282a2c', 'surface-c-highest': '#333537',
        'on-surface': '#e3e3e3', 'on-surface-v': '#c4c7c5', outline: '#8e918f', 'outline-v': '#444746',
        error: '#f2b8b5', 'on-error': '#601410',
    },
];

function tonal(hex, dark) {
    const scheme = new SchemeFidelity(Hct.fromInt(argbFromHex(hex)), dark, 0);
    return Object.fromEntries(Object.entries(ROLES).map(([k, role]) => [k, hexFromArgb(role.getArgb(scheme))]));
}

function schemes(name) {
    if (name === 'purple') return BASELINE;
    if (name === 'blue') return [{ ...tonal('#4285f4', false), ...GOOGLE_BLUE[0] }, { ...tonal('#4285f4', true), ...GOOGLE_BLUE[1] }];
    return [tonal(SEEDS[name], false), tonal(SEEDS[name], true)];
}

const block = (sel, roles) => {
    const [r, g, b] = [1, 3, 5].map((i) => parseInt(roles['on-surface'].slice(i, i + 2), 16));
    const lines = Object.entries(roles).map(([k, v]) => `--m3-${k}:${v};`).join('');
    return `${sel}{${lines}--m3-hover:rgb(${r} ${g} ${b} / .08);--m3-press:rgb(${r} ${g} ${b} / .10);--m3-swatch:${roles.primary};}\n`;
};

let css = `/* ⛔ যন্ত্রে বানানো — হাতে বদলাবেন না। উৎস ও নিয়ম: scripts/material-colors.mjs (মালিক, ৩ ডিসেম্বর ২০২৬) */\n`;
for (const name of Object.keys(SEEDS)) {
    const [light, dark] = schemes(name);
    // বেগুনি ডিফল্ট: কোনো বাছাই না থাকলেও এটাই
    const base = name === 'purple' ? `:root[data-ui='material']:not([data-m3-color]),:root[data-ui='material'][data-m3-color='purple']` : `:root[data-ui='material'][data-m3-color='${name}']`;
    css += block(base, light);
    css += block(base.split(',').map((s) => `${s}[data-theme='dark']`).join(','), dark);
    // বাছাইয়ের ছোট গোল নমুনা — রূপ যা-ই হোক, এই রঙের primary (আলো) দেখায়
    css += `:root[data-ui='material'] [data-m3-swatch='${name}']{--m3-swatch-fill:${light.primary};--m3-swatch-cont:${light['primary-container']};}\n`;
}
writeFileSync(new URL('../resources/css/material-colors.css', import.meta.url), css);
console.log(Object.keys(SEEDS).map((n) => `${n} ${schemes(n)[0].primary} ${schemes(n)[1].primary}`).join('\n'));
