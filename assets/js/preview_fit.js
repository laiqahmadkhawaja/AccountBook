(() => {
    'use strict';

    function fitSheet() {
        const target = document.querySelector('.excel-sheet, .sheet, main.container');
        if (!target) return;
        if (document.body.classList.contains('paper-thermal')) return;

        target.style.zoom = '';
        target.style.width = '';
        target.style.maxWidth = '';

        const isBill = target.classList.contains('excel-sheet');
        const fixedW = isBill ? 840 : 940;
        const vw = Math.max(280, window.innerWidth - 16);

        target.style.maxWidth = 'none';
        target.style.width = fixedW + 'px';

        if (vw < fixedW) {
            target.style.zoom = String(vw / fixedW);
        }
    }

    window.addEventListener('DOMContentLoaded', fitSheet);
    window.addEventListener('load', fitSheet);
    window.addEventListener('resize', fitSheet);
})();
