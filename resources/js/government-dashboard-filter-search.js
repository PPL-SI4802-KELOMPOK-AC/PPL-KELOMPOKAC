export function setupDashboardFilterSearch(controls, signal) {
    for (const select of controls) {
        const label = select.labels[0].textContent.trim();
        const popup = document.createElement('div');
        popup.className = 'gov-select-search';
        popup.hidden = true;

        const search = document.createElement('input');
        search.id = `${select.id}-search`;
        search.type = 'search';
        search.placeholder = `Cari ${label.toLocaleLowerCase('id-ID')}`;
        search.autocomplete = 'off';
        search.setAttribute('aria-label', `Cari ${label}`);
        search.setAttribute('role', 'combobox');
        search.setAttribute('aria-autocomplete', 'list');
        search.setAttribute('aria-expanded', 'false');

        const list = document.createElement('ul');
        list.id = `${select.id}-options`;
        list.setAttribute('role', 'listbox');
        list.setAttribute('aria-label', `Pilihan ${label}`);
        search.setAttribute('aria-controls', list.id);
        select.setAttribute('aria-controls', list.id);
        select.setAttribute('aria-expanded', 'false');

        const empty = document.createElement('p');
        empty.setAttribute('role', 'status');
        empty.textContent = 'Tidak ada wilayah yang cocok.';
        popup.append(search, list, empty);
        select.after(popup);

        let matches = [];
        let active = -1;

        function highlight(index, scroll = false) {
            list.children[active]?.removeAttribute('data-active');
            active = index;
            const item = list.children[active];
            if (item) {
                item.setAttribute('data-active', '');
                search.setAttribute('aria-activedescendant', item.id);
                if (scroll) item.scrollIntoView({ block: 'nearest' });
            } else {
                search.removeAttribute('aria-activedescendant');
            }
        }

        function render() {
            const term = search.value.trim().toLocaleLowerCase('id-ID');
            matches = Array.from(select.options).filter(option =>
                !option.disabled && option.textContent.toLocaleLowerCase('id-ID').includes(term));
            list.replaceChildren(...matches.map((option, index) => {
                const item = document.createElement('li');
                item.id = `${list.id}-${index}`;
                item.dataset.index = index;
                item.setAttribute('role', 'option');
                item.setAttribute('aria-selected', String(option.selected));
                item.textContent = option.textContent;
                return item;
            }));
            empty.hidden = matches.length > 0;
            list.hidden = !matches.length;
            list.scrollTop = 0;
            highlight(matches.length ? Math.max(matches.findIndex(option => option.selected), 0) : -1, true);
        }

        function position() {
            if (popup.hidden) return;
            const { top, bottom } = select.getBoundingClientRect();
            const viewport = window.visualViewport;
            const visibleTop = viewport?.offsetTop ?? 0;
            const visibleBottom = visibleTop + (viewport?.height ?? window.innerHeight);
            const above = top - visibleTop;
            const below = visibleBottom - bottom;
            const aboveControl = below < 240 && above > below;
            popup.toggleAttribute('data-above', aboveControl);
            list.style.maxHeight = `${Math.max(72, Math.min(224, (aboveControl ? above : below) - 58))}px`;
        }

        function open() {
            if (!popup.hidden || select.disabled) return;
            search.value = '';
            popup.hidden = false;
            search.setAttribute('aria-expanded', 'true');
            select.setAttribute('aria-expanded', 'true');
            position();
            render();
            search.focus();
        }

        function close(restoreFocus = false) {
            if (popup.hidden) return;
            popup.hidden = true;
            search.setAttribute('aria-expanded', 'false');
            search.removeAttribute('aria-activedescendant');
            select.setAttribute('aria-expanded', 'false');
            if (restoreFocus) select.focus();
        }

        function choose(index) {
            const option = matches[index];
            if (!option) return;
            close(true);
            if (select.value === option.value) return;
            select.value = option.value;
            select.dispatchEvent(new Event('change', { bubbles: true }));
        }

        select.addEventListener('pointerdown', event => {
            if (event.button !== 0) return;
            event.preventDefault();
            open();
        }, { signal });
        select.addEventListener('keydown', event => {
            if (!['Enter', ' ', 'ArrowDown', 'ArrowUp'].includes(event.key)) return;
            event.preventDefault();
            open();
        }, { signal });
        select.addEventListener('click', event => {
            if (event.detail === 0 && event.target === select) open();
        }, { signal });
        search.addEventListener('input', render, { signal });
        search.addEventListener('keydown', event => {
            if (event.isComposing) return;
            if (event.key === 'Escape') {
                event.preventDefault();
                close(true);
            } else if (event.key === 'Enter') {
                event.preventDefault();
                choose(active);
            } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                if (matches.length) {
                    const step = event.key === 'ArrowDown' ? 1 : -1;
                    highlight(Math.max(0, Math.min(active + step, matches.length - 1)), true);
                }
            }
        }, { signal });
        list.addEventListener('mousedown', event => {
            if (event.target.closest('[data-index]')) event.preventDefault();
        }, { signal });
        list.addEventListener('click', event => {
            const item = event.target.closest('[data-index]');
            if (item) choose(Number(item.dataset.index));
        }, { signal });
        const closeOutside = event => {
            if (event.target !== select && !popup.contains(event.target)) close();
        };
        document.addEventListener('pointerdown', closeOutside, { signal });
        document.addEventListener('focusin', closeOutside, { signal });
        window.addEventListener('resize', position, { signal });
        window.visualViewport?.addEventListener('resize', position, { signal });

        const observer = new MutationObserver(() => {
            if (select.disabled) close();
            else if (!popup.hidden) render();
        });
        observer.observe(select, { childList: true, attributes: true, attributeFilter: ['disabled'] });
        signal.addEventListener('abort', () => observer.disconnect(), { once: true });
    }
}
