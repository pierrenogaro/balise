import { Controller } from '@hotwired/stimulus';

/**
 * Vidéo d'ambiance du hero. Par défaut on ne montre QUE l'image d'affiche.
 * La vidéo n'est chargée que si : écran large (≥ 1024 px), mouvement non réduit, mode économie de données désactivé
 * et connexion non lente. Sinon (mobile, reduced-motion, connexion limitée) : aucune vidéo téléchargée.
 */
export default class extends Controller {
    static targets = ['video'];
    static values = { mp4: String, webm: String };

    connect() {
        if (!this.canPlay()) return;
        const video = this.videoTarget;
        if (this.webmValue && video.canPlayType('video/webm; codecs="vp9"')) {
            this.addSource(video, this.webmValue, 'video/webm');
        }
        this.addSource(video, this.mp4Value, 'video/mp4');
        video.load();
        video.play().then(() => { video.dataset.playing = 'true'; video.classList.remove('opacity-0'); }).catch(() => {});
    }

    canPlay() {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return false;
        if (!window.matchMedia('(min-width: 1024px)').matches) return false;
        const c = navigator.connection;
        if (c && (c.saveData || /(^|-)2g$|3g/.test(c.effectiveType || ''))) return false;
        return true;
    }

    addSource(video, src, type) {
        const s = document.createElement('source');
        s.src = src; s.type = type;
        video.appendChild(s);
    }
}
