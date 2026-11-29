import { Controller } from '@hotwired/stimulus';

/**
 * Vidéo tutoriel : miniature + bouton de lecture. Le fichier ne se charge qu'au clic (aucun préchargement).
 * La vidéo a des contrôles natifs (clavier, plein écran, sous-titres si présents).
 */
export default class extends Controller {
    static targets = ['cover', 'poster'];
    static values = { src: String, poster: String };

    play() {
        const video = document.createElement('video');
        video.src = this.srcValue;
        video.poster = this.posterValue;
        video.controls = true;
        video.autoplay = true;
        video.playsInline = true;
        video.preload = 'metadata';
        video.className = 'absolute inset-0 h-full w-full bg-black';
        video.setAttribute('aria-label', 'Tutoriel : connecter sa montre à Intervals.icu (1 minute)');
        this.element.appendChild(video);
        this.coverTarget.remove();
        this.posterTarget.remove();
        video.focus();
    }
}
