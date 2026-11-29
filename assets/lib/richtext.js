/**
 * Rendu minimal et SÛR du texte du coach : titres (#), listes (- ou *) et gras (**).
 * On construit des éléments DOM avec textContent : le texte de l'IA ne peut jamais injecter de HTML.
 */
export function renderRichText(container, text) {
    container.replaceChildren();
    const lines = text.split('\n');
    let list = null;
    let para = null;

    const inline = (parent, str) => {
        str.split(/(\*\*[^*]+\*\*)/g).forEach((part) => {
            if (/^\*\*[^*]+\*\*$/.test(part)) {
                const b = document.createElement('strong');
                b.textContent = part.slice(2, -2);
                parent.appendChild(b);
            } else if (part) {
                parent.appendChild(document.createTextNode(part));
            }
        });
    };

    for (const raw of lines) {
        const line = raw.trimEnd();
        if (line.trim() === '') { list = null; para = null; continue; }
        const h = line.match(/^#{1,4}\s+(.*)$/);
        const li = line.match(/^\s*[-*•]\s+(.*)$/);
        if (h) {
            list = null; para = null;
            const el = document.createElement('h4'); inline(el, h[1]); container.appendChild(el);
        } else if (li) {
            if (!list) { list = document.createElement('ul'); container.appendChild(list); }
            para = null;
            const item = document.createElement('li'); inline(item, li[1]); list.appendChild(item);
        } else {
            list = null;
            if (!para) { para = document.createElement('p'); container.appendChild(para); } else { para.appendChild(document.createElement('br')); }
            inline(para, line);
        }
    }
}
