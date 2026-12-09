'use strict';

(() => {
    const comparisonForm = document.getElementById('dataset-comparison');
    if (comparisonForm) {
        const boxes = Array.from(comparisonForm.querySelectorAll('.compare-checkbox'));
        const button = document.getElementById('compare-button');
        const status = document.getElementById('compare-selection');

        function updateSelection() {
            const checked = boxes.filter(box => box.checked);
            // Browsers may restore form state when navigating back.
            checked.slice(2).forEach(box => { box.checked = false; });
            const count = Math.min(checked.length, 2);
            boxes.forEach(box => {
                box.disabled = count === 2 && !box.checked;
                box.closest('tr').classList.toggle('compare-selected', box.checked);
            });
            button.disabled = count !== 2;
            status.textContent = boxes.length < 2
                ? 'Upload at least two datasets to compare.'
                : `${count} of 2 selected`;
        }

        comparisonForm.addEventListener('change', updateSelection);
        window.addEventListener('pageshow', updateSelection);
        updateSelection();
    }
})();
