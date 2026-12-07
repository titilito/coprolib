/** Tailwind build for the new dashboard UI (index.php only).
 * Colors are intentionally NOT mapped here: components consume the
 * existing CSS custom properties (--panel, --ink, --brand, ...) from
 * css/tokens.css / css/home.css directly, via plain CSS in src/tailwind.css,
 * so the dashboard stays visually in sync with the rest of the app
 * (including dark mode, which flips those variables on body[data-theme]).
 * Tailwind here only provides layout/spacing/typography utilities.
 */
module.exports = {
  darkMode: ['selector', '[data-theme="dark"]'],
  content: [
    './index.php',
    './js/dashboard.js',
  ],
  /* Classes injectées à l'exécution par GridStack (jamais présentes comme
   * chaîne littérale dans index.php/dashboard.js) : sans safelist, le
   * scanner de contenu de Tailwind les considère "inutilisées" et supprime
   * silencieusement les règles de src/tailwind.css qui les ciblent. */
  safelist: [
    'ui-resizable-handle',
    'ui-resizable-n', 'ui-resizable-ne', 'ui-resizable-e', 'ui-resizable-se',
    'ui-resizable-s', 'ui-resizable-sw', 'ui-resizable-w', 'ui-resizable-nw',
    'grid-stack-placeholder',
    'placeholder-content',
  ],
  theme: {
    extend: {
      fontFamily: {
        sans: ['Inter', 'ui-sans-serif', 'system-ui', 'sans-serif'],
      },
    },
  },
  plugins: [],
};
