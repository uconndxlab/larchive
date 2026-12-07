document.addEventListener('submit', (event) => {
    const title = event.target.dataset.confirmDelete;
    if (title && !window.confirm(`Delete “${title}”?`)) {
        event.preventDefault();
    }
});

for (const image of document.querySelectorAll('[data-workspace-thumbnail]')) {
    const showFallback = () => {
        image.hidden = true;
        for (const indicator of image.closest('[data-item-id]').querySelectorAll('[data-thumbnail-indicator]')) {
            indicator.classList.remove('text-success');
            indicator.classList.add('workspace-indicator-missing', 'text-body-secondary');
            indicator.title = 'Thumbnail unavailable';
            indicator.querySelector('.visually-hidden').textContent = indicator.title;
        }
    };
    image.addEventListener('error', showFallback);
    if (image.complete && !image.naturalWidth) {
        showFallback();
    }
}

const form = document.querySelector('#workspace-bulk');

if (form) {
    const page = document.querySelector('[data-select-page]');
    const rows = [...document.querySelectorAll('[data-select-item]')];
    const toolbar = document.querySelector('[data-bulk-toolbar]');
    const count = document.querySelector('[data-selection-count]');
    const announcement = document.querySelector('[data-selection-announcement]');
    const selectMatching = document.querySelector('[data-select-matching]');
    const scope = form.elements.namedItem('selection');
    const action = form.elements.namedItem('action');

    function updateSelection() {
        const checked = rows.filter((row) => row.checked).length;
        const matching = scope.value === 'matching';
        page.checked = checked === rows.length;
        page.indeterminate = checked > 0 && !page.checked;
        toolbar.hidden = checked === 0;
        if (selectMatching) {
            selectMatching.hidden = matching || !page.checked;
        }
        const message = matching
            ? `All ${Number(form.dataset.matchingCount).toLocaleString()} matching items selected`
            : `${checked} selected on this page`;
        count.textContent = message;
        if (announcement.textContent !== message) {
            announcement.textContent = message;
        }
    }

    function selectPage(checked) {
        scope.value = 'page';
        for (const row of rows) {
            row.checked = checked;
        }
        updateSelection();
    }

    function updateAction() {
        for (const field of form.querySelectorAll('[data-action-value]')) {
            field.hidden = field.dataset.actionValue !== action.value;
            field.querySelector('select').disabled = field.hidden;
        }
    }

    page.addEventListener('change', () => selectPage(page.checked));
    for (const row of rows) {
        row.addEventListener('change', () => {
            scope.value = 'page';
            updateSelection();
        });
    }
    selectMatching?.addEventListener('click', () => {
        scope.value = 'matching';
        updateSelection();
        action.focus();
    });
    document.querySelector('[data-clear-selection]').addEventListener('click', () => {
        selectPage(false);
        page.focus();
    });
    action.addEventListener('change', updateAction);

    for (const element of document.querySelectorAll('[data-workspace-js]')) {
        element.hidden = false;
    }
    updateAction();
    updateSelection();
    window.addEventListener('pageshow', () => {
        if (scope.value === 'matching' && rows.some((row) => !row.checked)) {
            scope.value = 'page';
        }
        updateAction();
        updateSelection();
    });
}
