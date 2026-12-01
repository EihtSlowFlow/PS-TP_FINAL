'use strict';

/**
 * Printable settlement receipt (HU-21): the "Imprimir o guardar como PDF" button opens the browser's print dialog,
 * where the owner can also choose "Save as PDF". Without JavaScript the browser's own print command still works.
 */
document.addEventListener('DOMContentLoaded', () => {
    const button = document.getElementById('btn-print-receipt');

    if (button) {
        button.addEventListener('click', () => window.print());
    }
});
