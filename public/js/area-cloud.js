// Tag cloud pohorí a krajov – prepínače Pohoria / Kraje.
// Pri prepnutí sa tagy plynulo presunú (FLIP: zmeria polohy pred a po zmene
// a rozdiel doanimuje), odchádzajúce zmiznú na mieste, prichádzajúce sa objavia.
(() => {
    const cloud = document.querySelector('.tag-cloud');
    const filters = document.querySelector('.area-filters');
    if (!cloud || !filters || !cloud.animate) return;

    const toggles = [...filters.querySelectorAll('[data-cloud-filter]')];
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const DURATION = 450;
    const EASING = 'cubic-bezier(.2, .8, .2, 1)';

    filters.hidden = false;

    const update = () => {
        // Rozbehnuté animácie dokonči, nech merania vychádzajú z konečného stavu.
        cloud.getAnimations({ subtree: true }).forEach(a => a.finish());

        const on = Object.fromEntries(toggles.map(t => [t.value, t.checked]));
        const items = [...cloud.children];
        const cloudBox = cloud.getBoundingClientRect();
        const oldHeight = cloudBox.height;

        const first = new Map();
        items.forEach(li => { if (!li.hidden) first.set(li, li.getBoundingClientRect()); });

        const entering = [];
        const leaving = [];
        items.forEach(li => {
            const show = !!on[li.dataset.kind];
            if (show && li.hidden) {
                li.hidden = false;
                entering.push(li);
            } else if (!show && !li.hidden) {
                leaving.push(li);
            }
        });

        if (reduceMotion) {
            leaving.forEach(li => { li.hidden = true; });
            return;
        }

        // Odchádzajúce vytrhni z toku na ich doterajšom mieste – ostatné sa hneď preskladajú.
        leaving.forEach(li => {
            const r = first.get(li);
            li.classList.add('is-leaving');
            li.style.left = `${r.left - cloudBox.left}px`;
            li.style.top = `${r.top - cloudBox.top}px`;
        });

        const newHeight = cloud.getBoundingClientRect().height;

        items.forEach(li => {
            if (li.hidden || leaving.includes(li)) return;
            if (entering.includes(li)) {
                li.animate(
                    [{ opacity: 0, transform: 'scale(.4)' }, { opacity: 1, transform: 'none' }],
                    { duration: DURATION, easing: EASING, delay: DURATION / 3, fill: 'backwards' }
                );
                return;
            }
            const a = first.get(li);
            const b = li.getBoundingClientRect();
            const dx = a.left - b.left;
            const dy = a.top - b.top;
            if (dx || dy) {
                li.animate(
                    [{ transform: `translate(${dx}px, ${dy}px)` }, { transform: 'none' }],
                    { duration: DURATION, easing: EASING }
                );
            }
        });

        leaving.forEach(li => {
            li.animate(
                [{ opacity: 1, transform: 'none' }, { opacity: 0, transform: 'scale(.4)' }],
                { duration: DURATION * 0.6, easing: 'ease-in' }
            ).onfinish = () => {
                li.hidden = true;
                li.classList.remove('is-leaving');
                li.style.left = li.style.top = '';
            };
        });

        if (oldHeight !== newHeight) {
            cloud.animate(
                [{ height: `${oldHeight}px` }, { height: `${newHeight}px` }],
                { duration: DURATION, easing: EASING }
            );
        }
    };

    toggles.forEach(t => t.addEventListener('change', () => {
        // Aspoň jeden prepínač musí ostať zapnutý, prázdny oblak nedáva zmysel.
        if (!toggles.some(x => x.checked)) {
            t.checked = true;
            return;
        }
        update();
    }));
})();
