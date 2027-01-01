module.exports = {
  content: ['./scripts/static_demo.js', './scripts/static_demo.py', './views/*.php', './public/assets/app.js'],
  theme: { extend: {
    colors: { ink: '#11131A', mist: '#E9EDF2', signal: '#FF5B1F', cobalt: '#2340D9' },
    fontFamily: { body: ['Archivo', 'Fallback', 'sans-serif'] },
  } },
};
