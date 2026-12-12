/** @type {import('tailwindcss').Config} */
export default {
  // Wispr renders PHP: the scanner must look inside the templates, which are
  // plain PHP strings, not Blade or Vue files.
  content: ['./app/**/*.php', './public/**/*.html'],
  theme: {
    extend: {
      colors: {
        ink: '#14161a',
        cream: '#f7f1e6',
        brand: { 500: '#7c3aed', 600: '#6d28d9' },
      },
      maxWidth: { wrap: '76rem' },
    },
  },
  plugins: [],
};
