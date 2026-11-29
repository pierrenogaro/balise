import { csrfToken } from './csrf.js';

/**
 * Envoie une requête POST et lit la réponse au fil de l'eau (streaming).
 * Appelle onChunk(texteCumulé) à chaque morceau reçu. Renvoie le texte final.
 * En cas d'erreur HTTP, lève une Error avec le message renvoyé par le serveur.
 */
export async function streamPost(url, body, onChunk) {
    const res = await fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken() },
        body: JSON.stringify(body ?? {}),
    });
    if (!res.ok) {
        let message = 'Une erreur est survenue. Réessaie dans un instant.';
        try { message = (await res.json()).error ?? message; } catch (e) {}
        throw new Error(message);
    }
    const reader = res.body.getReader();
    const decoder = new TextDecoder();
    let text = '';
    for (;;) {
        const { done, value } = await reader.read();
        if (done) break;
        text += decoder.decode(value, { stream: true });
        onChunk(text);
    }
    return text;
}
