function showMissingPhoto(photo) {
    if (photo.matches('[data-inspection-photo]') && (photo.complete && !photo.naturalWidth)) {
        photo.hidden = true;
        const fallback = photo.previousElementSibling;
        fallback.textContent = 'Pratinjau foto gagal dimuat';
        fallback.removeAttribute('aria-hidden');
    }
}

function initializePhotos(root) {
    root.querySelectorAll('[data-inspection-photo]').forEach(showMissingPhoto);
}

document.addEventListener('error', (event) => {
    if (event.target instanceof HTMLImageElement) showMissingPhoto(event.target);
}, true);
initializePhotos(document);

const queue = document.querySelector('[data-inspection-queue]');
if (queue) {
    let pending;
    const selection = '[data-inspection-select]';

    queue.addEventListener('click', async (event) => {
        const link = event.target.closest(selection);
        if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;

        let preview = queue.querySelector('#inspection-preview');
        if (!preview) return;
        event.preventDefault();
        pending?.abort();

        if (preview.dataset.submission !== link.dataset.inspectionSelect) {
            const request = new AbortController();
            pending = request;
            preview.setAttribute('aria-busy', 'true');

            try {
                const response = await fetch(link.href, { signal: request.signal, cache: 'no-store' });
                if (!response.ok || response.redirected) throw new Error('Pengajuan tidak dapat dimuat.');
                const page = new DOMParser().parseFromString(await response.text(), 'text/html');
                const next = page.querySelector('#inspection-preview');
                if (request.signal.aborted) return;
                if (!next || next.dataset.submission !== link.dataset.inspectionSelect) throw new Error('Pengajuan tidak tersedia.');
                preview.replaceWith(next);
                preview = next;
                queue.querySelector(selection + '[aria-current]')?.removeAttribute('aria-current');
                link.setAttribute('aria-current', 'true');
                window.history.pushState(null, '', link.href);
                initializePhotos(next);
            } catch {
                if (!request.signal.aborted) window.location.assign(link.href);
                return;
            } finally {
                if (pending === request) {
                    pending = undefined;
                    preview.removeAttribute('aria-busy');
                }
            }
        } else {
            pending = undefined;
            preview.removeAttribute('aria-busy');
        }

        preview.querySelector('h2').focus({ preventScroll: true });
        if (window.matchMedia('(max-width: 1050px)').matches) preview.scrollIntoView({ block: 'start' });
    });

    window.addEventListener('popstate', () => window.location.reload());
}
