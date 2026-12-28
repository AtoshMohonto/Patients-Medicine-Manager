// Builds assets/css/tailwind.css. Run the command in README.md after using new Tailwind classes.
//
// Dark mode: pages keep using the normal classes (bg-white, text-slate-900, bg-teal-50 ...).
// The shades listed here are CSS variables whose values change when <html> has data-theme="dark".
// Tailwind's own colours, written out so that this file needs nothing installed
const palette = {
  slate: { 50: '#f8fafc', 100: '#f1f5f9', 200: '#e2e8f0', 300: '#cbd5e1', 400: '#94a3b8', 500: '#64748b', 600: '#475569', 700: '#334155', 800: '#1e293b', 900: '#0f172a', 950: '#020617' },
  teal: { 50: '#f0fdfa', 100: '#ccfbf1', 200: '#99f6e4', 300: '#5eead4', 400: '#2dd4bf', 500: '#14b8a6', 600: '#0d9488', 700: '#0f766e', 800: '#115e59', 900: '#134e4a', 950: '#042f2e' },
  rose: { 50: '#fff1f2', 100: '#ffe4e6', 200: '#fecdd3', 300: '#fda4af', 400: '#fb7185', 500: '#f43f5e', 600: '#e11d48', 700: '#be123c', 800: '#9f1239', 900: '#881337', 950: '#4c0519' },
  amber: { 50: '#fffbeb', 100: '#fef3c7', 200: '#fde68a', 300: '#fcd34d', 400: '#fbbf24', 500: '#f59e0b', 600: '#d97706', 700: '#b45309', 800: '#92400e', 900: '#78350f', 950: '#451a03' },
  emerald: { 50: '#ecfdf5', 100: '#d1fae5', 200: '#a7f3d0', 300: '#6ee7b7', 400: '#34d399', 500: '#10b981', 600: '#059669', 700: '#047857', 800: '#065f46', 900: '#064e3b', 950: '#022c22' },
  sky: { 50: '#f0f9ff', 100: '#e0f2fe', 200: '#bae6fd', 300: '#7dd3fc', 400: '#38bdf8', 500: '#0ea5e9', 600: '#0284c7', 700: '#0369a1', 800: '#075985', 900: '#0c4a6e', 950: '#082f49' },
  indigo: { 50: '#eef2ff', 100: '#e0e7ff', 200: '#c7d2fe', 300: '#a5b4fc', 400: '#818cf8', 500: '#6366f1', 600: '#4f46e5', 700: '#4338ca', 800: '#3730a3', 900: '#312e81', 950: '#1e1b4b' }
};

const rgb = (hex) => hex.match(/\w\w/g).slice(0, 3).map((h) => parseInt(h, 16)).join(' ');
const light = {};
const dark = {};
const shade = (name, lightHex, darkHex) => {
  light[`--${name}`] = rgb(lightHex);
  dark[`--${name}`] = rgb(darkHex);
  return `rgb(var(--${name}) / <alpha-value>)`;
};

const slate = palette.slate;
const background = {
  white: shade('surface', '#ffffff', '#111a2b'),
  page: shade('page', '#f4f7f9', '#0a101c'),
  slate: {
    50: shade('bg-slate-50', slate[50], '#18233a'),
    100: shade('bg-slate-100', slate[100], '#223049'),
    200: shade('bg-slate-200', slate[200], '#34445f'),
    900: shade('bg-slate-900', slate[900], '#0f766e')
  }
};
const text = {
  slate: {
    400: shade('text-slate-400', '#64748b', '#8494ab'),
    500: shade('text-slate-500', '#556479', '#9fb0c6'),
    600: shade('text-slate-600', slate[600], '#b9c6d7'),
    700: shade('text-slate-700', slate[700], '#d0dae6'),
    800: shade('text-slate-800', slate[800], '#e4eaf2'),
    900: shade('text-slate-900', slate[900], '#f3f6fa')
  }
};
const border = {
  slate: {
    100: shade('border-slate-100', slate[100], '#1f2b41'),
    200: shade('border-slate-200', slate[200], '#2a3850'),
    300: shade('border-slate-300', slate[300], '#3d4d68'),
    900: shade('border-slate-900', slate[900], '#0f766e')
  }
};
for (const name of ['teal', 'rose', 'amber', 'emerald', 'sky', 'indigo']) {
  const c = palette[name];
  background[name] = {
    50: shade(`bg-${name}-50`, c[50], c[950]),
    100: shade(`bg-${name}-100`, c[100], c[900]),
    200: shade(`bg-${name}-200`, c[200], c[800])
  };
  text[name] = {
    600: shade(`text-${name}-600`, c[600], c[400]),
    700: shade(`text-${name}-700`, c[700], c[300]),
    800: shade(`text-${name}-800`, c[800], c[200]),
    900: shade(`text-${name}-900`, c[900], c[100])
  };
  border[name] = {
    200: shade(`border-${name}-200`, c[200], c[800]),
    300: shade(`border-${name}-300`, c[300], c[700])
  };
}

module.exports = {
  content: ['./*.php', './{admin,includes,modules}/**/*.php', './assets/js/*.js'],
  theme: {
    extend: {
      fontFamily: { sans: ['Inter', '-apple-system', 'BlinkMacSystemFont', 'Segoe UI', 'sans-serif'] },
      colors: { glass: '#ffffff' },
      backgroundColor: background,
      textColor: text,
      borderColor: border,
      ringColor: { white: 'rgb(var(--surface) / <alpha-value>)' }
    }
  },
  plugins: [
    ({ addBase }) => addBase({
      ':root': light,
      // Printed pages always use the light colours
      '@media screen': { 'html[data-theme="dark"]': dark }
    })
  ]
};
