(() => {
    'use strict';

    function fitSheet() {
        const target = document.querySelector('.excel-sheet, .sheet, main.container');
        if (!target) return;
        const isThermal = document.body.classList.contains('paper-thermal');
        if (isThermal) return;

        target.style.transform = '';
        target.style.transformOrigin = '';
        target.style.width = '';
        if (target.parentElement && target.parentElement.classList.contains('preview-fit-wrap')) {
            target.parentElement.style.height = '';
            target.parentElement.style.overflow = '';
        }

        const vw = Math.max(300, window.innerWidth - 20);
        const targetW = Math.max(target.scrollWidth, 794);
        if (vw < targetW) {
            if (!target.parentElement.classList.contains('preview-fit-wrap')) {
                const wrap = document.createElement('div');
                wrap.className = 'preview-fit-wrap';
                wrap.style.width = '100%';
                wrap.style.overflow = 'hidden';
                target.parentNode.insertBefore(wrap, target);
                wrap.appendChild(target);
            }
            const scale = vw / targetW;
            target.style.width = targetW + 'px';
            target.style.minWidth = targetW + 'px';
            target.style.transformOrigin = 'top left';
            target.style.transform = `scale(${scale})`;
            target.parentElement.style.height = Math.ceil(target.scrollHeight * scale) + 'px';
        }
    }

    window.__setPreviewCaptureMode = (capturing) => {
        const target = document.querySelector('.excel-sheet, .sheet, main.container');
        if (!target) return;
        if (capturing) {
            target.style.transform = '';
            if (target.parentElement && target.parentElement.classList.contains('preview-fit-wrap')) {
                target.parentElement.style.height = '';
            }
        } else {
            fitSheet();
        }
    };

    window.addEventListener('DOMContentLoaded', fitSheet);
    window.addEventListener('resize', fitSheet);
})();
