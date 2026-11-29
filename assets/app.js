import './stimulus_bootstrap.js';
import './styles/app.css';

// PWA : un petit service worker rend l'app installable. Il ne met JAMAIS en cache
// les pages (elles contiennent des données de santé) : seulement les fichiers statiques.
if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => { /* pas grave : l'app marche sans */ });
    });
}
