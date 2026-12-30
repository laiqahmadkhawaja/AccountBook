(() => {
    'use strict';

    function fitSheet() {
        const target = document.querySelector('.excel-sheet, .sheet, main.container');
        if (!target) return;
        if (document.body.classList.contains('paper-thermal')) return;

        target.style.transform = '';
        target.style.transformOrigin = '';
        target.style.width = '';
        target.style.maxWidth = '';
        if (target.parentElement && target.parentElement.classList.contains('preview-fit-wrap')) {
            target.parentElement.style.height = '';
            target.parentElement.style.overflow = '';
        }

        const vw = Math.max(280, window.innerWidth - 20);
        // Let wide tables expand to their natural width before measuring
        target.style.maxWidth = 'none';
        target.style.width = 'max-content';
        const naturalW = Math.max(target.scrollWidth, target.offsetWidth, 794);
        target.style.width = naturalW + 'px';

        if (vw < naturalW) {
            if (!target.parentElement.classList.contains('preview-fit-wrap')) {
                const wrap = document.createElement('div');
                wrap.className = 'preview-fit-wrap';
                wrap.style.width = '100%';
                wrap.style.overflow = 'hidden';
                target.parentNode.insertBefore(wrap, target);
                wrap.appendChild(target);
            }
            const scale = vw / naturalW;
            target.style.transformOrigin = 'top left';
            target.style.transform = `scale(${scale})`;
            target.parentElement.style.height = Math.ceil(target.scrollHeight * scale) + 'px';
        }
    }

    window.addEventListener('DOMContentLoaded', fitSheet);
    window.addEventListener('load', fitSheet);
    window.addEventListener('resize', fitSheet);
})();
