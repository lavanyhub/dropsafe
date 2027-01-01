module.exports = {
  content: ['./views/**/*.php', './public/assets/app.js'],
  safelist: ['dot-cobalt', 'dot-moss', 'dot-graphite'],
  theme: { extend: {
    colors: { ink: '#11131A', mist: '#E9EDF2', signal: '#FF5B1F', cobalt: '#2340D9' },
    fontFamily: { body: ['Archivo', 'Fallback', 'sans-serif'] },
  } },
};
