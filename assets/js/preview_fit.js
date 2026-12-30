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
        const baseW = isBill ? 840 : 940;
        const bodyCs = getComputedStyle(document.body);
        const bodyPad = parseFloat(bodyCs.paddingLeft || '0') + parseFloat(bodyCs.paddingRight || '0');
        const vw = Math.max(260, document.documentElement.clientWidth - bodyPad - 8);

        target.style.maxWidth = 'none';
        target.style.width = baseW + 'px';
        const actualW = Math.max(baseW, target.scrollWidth);
        target.style.width = actualW + 'px';

        if (vw < actualW) {
            target.style.zoom = String(vw / actualW);
        }
    }

    window.addEventListener('DOMContentLoaded', fitSheet);
    window.addEventListener('load', fitSheet);
    window.addEventListener('resize', fitSheet);
})();
