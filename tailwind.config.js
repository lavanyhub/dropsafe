module.exports = {
  content: ['./scripts/static_demo.js', './scripts/static_demo.py', './views/*.php', './public/assets/app.js'],
  theme: { extend: {
    colors: { ink: '#151A3B', mist: '#EAEEFB', dawn: '#FFB185', sun: '#FFC453', dusk: '#6B55B5', signal: '#FF5B1F', cobalt: '#2340D9' },
    fontFamily: { body: ['Archivo', 'Fallback', 'sans-serif'] },
  } },
};
