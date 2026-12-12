const root = document.querySelector('[data-pbi20]');
const find = (selector, within = root) => within.querySelector(selector);
const number = new Intl.NumberFormat('id-ID');
const activityTime = new Intl.DateTimeFormat('id-ID', {
    dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Jakarta',
});
const unavailable = 'Belum tersedia';
const pageUrl = (endpoint, params) => {
    const url = new URL(endpoint, window.location.href);
    url.search = new URLSearchParams(params);
    return url;
};
const candidateUrl = (id) => root.dataset.list + '/' + encodeURIComponent(id);

function text(element, value) {
    element.textContent = value;
    element.hidden = value === '';
}

function element(tag, value, className) {
    const node = document.createElement(tag);
    node.textContent = value;
    if (className) node.className = className;
    return node;
}

async function request(url, { signal, method = 'GET', body } = {}) {
    const headers = { Accept: 'application/json' };
    if (method !== 'GET') {
        headers['X-CSRF-TOKEN'] = root.dataset.csrf;
    }
    if (body !== undefined) headers['Content-Type'] = 'application/json';
    let response;
    try {
        response = await fetch(url, {
            signal, method, headers, credentials: 'same-origin', cache: 'no-store',
            body: body === undefined ? undefined : JSON.stringify(body),
        });
    } catch {
        throw new Error('Koneksi terputus. Coba lagi.');
    }
    if (response.status === 204) return null;
    const data = response.headers.get('Content-Type')?.includes('application/json')
        ? await response.json() : null;
    if (response.ok && data !== null) return data;
    if (response.status === 401 || response.status === 419) {
        throw new Error('Sesi berakhir. Muat ulang halaman atau masuk kembali.');
    }
    if (response.status === 403) throw new Error('Anda tidak memiliki akses ke tindakan ini.');
    if ([404, 409, 422].includes(response.status)) {
        const error = new Error(Object.values(data?.errors ?? {}).flat()[0] ?? data?.message ?? 'Data tidak dapat diproses.');
        error.status = response.status;
        throw error;
    }
    throw new Error('Data tidak dapat dimuat atau disimpan. Coba lagi.');
}

function pagination(container, result, load) {
    const current = result.current_page;
    container.hidden = result.last_page < 2;
    find('[data-page-label]', container).textContent = 'Halaman ' + current + ' dari ' + result.last_page;
    const previous = find('[data-prev]', container);
    const next = find('[data-next]', container);
    previous.disabled = !result.prev_page_url;
    next.disabled = !result.next_page_url;
    previous.onclick = () => load(current - 1);
    next.onclick = () => load(current + 1);
}

let listRequest;
let listPage = 1;
let currentList = null;
let changingOrder = false;
const table = find('[data-table]');
const listPages = find('[data-list-pagination]');
const reload = find('[data-reload]');
const listStatus = find('[data-list-status]');
const listError = find('[data-list-error]');
const filterName = find('[data-filter-name]');
const filterDistrict = find('[data-filter-district]');
const filterCondition = find('[data-filter-condition]');
const listOrder = find('[data-list-order]');
const autocomplete = find('[data-autocomplete]');
const regionPopup = find('[data-region-popup]');
const regionOptions = find('[data-region-options]');
const regionStatus = find('[data-region-status]');
const clearRegion = find('[data-clear-region]');
let selectedRegion = null;
let candidateCatalog = null;
let suggestionRequest;
let suggestionTimer;
let suggestions = [];
let activeSuggestion = -1;

async function readCandidateCatalog(signal) {
    if (candidateCatalog) return candidateCatalog;
    const candidates = new Map();
    let page = 1;
    let result;
    do {
        result = await request(pageUrl(root.dataset.list, { page }), { signal });
        result.data.forEach(candidate => candidates.set(candidate.id, { ...candidate, page }));
        page++;
    } while (!signal.aborted && result.next_page_url);
    const catalog = [...candidates.values()];
    if (!signal.aborted) candidateCatalog = catalog;
    return catalog;
}

function setActiveSuggestion(index) {
    activeSuggestion = index;
    for (const [i, option] of Array.from(regionOptions.children).entries()) {
        option.setAttribute('aria-selected', String(i === index));
    }
    if (index < 0) {
        filterName.removeAttribute('aria-activedescendant');
        return;
    }
    const option = regionOptions.children[index];
    filterName.setAttribute('aria-activedescendant', option.id);
    option.scrollIntoView({ block: 'nearest' });
}

function closeSuggestions(restoreSelection = false) {
    clearTimeout(suggestionTimer);
    suggestionRequest?.abort();
    regionPopup.hidden = true;
    filterName.setAttribute('aria-expanded', 'false');
    setActiveSuggestion(-1);
    if (restoreSelection && selectedRegion) filterName.value = selectedRegion.nama_wilayah;
    clearRegion.hidden = filterName.value === '';
}

function resetRegionFilter() {
    selectedRegion = null;
    filterName.value = '';
    closeSuggestions();
    renderList();
}

function selectSuggestion(candidate) {
    selectedRegion = candidate;
    filterName.value = candidate.nama_wilayah;
    filterDistrict.value = '';
    filterCondition.value = '';
    closeSuggestions();
    filterName.focus();
    loadList(candidate.page);
}

async function searchCandidates(term, signal) {
    try {
        const catalog = await readCandidateCatalog(signal);
        if (signal.aborted) return;
        suggestions = catalog.filter(candidate => candidate.wilayah_tersedia && [
            candidate.nama_wilayah, candidate.kode_referensi,
        ].some(value => value?.toLocaleLowerCase('id').includes(term)));
        regionOptions.replaceChildren(...suggestions.map((candidate, index) => {
            const option = document.createElement('li');
            option.id = 'pbi20-region-option-' + index;
            option.tabIndex = -1;
            option.setAttribute('role', 'option');
            option.setAttribute('aria-selected', 'false');
            option.append(element('strong', candidate.nama_wilayah));
            const metadata = [candidate.kode_referensi, candidate.nama_kecamatan].filter(Boolean).join(' · ');
            if (metadata) option.append(element('small', metadata));
            option.addEventListener('click', () => selectSuggestion(candidate));
            return option;
        }));
        text(regionStatus, suggestions.length ? '' : 'Tidak ada wilayah kandidat yang cocok.');
    } catch (error) {
        if (!signal.aborted) text(regionStatus, error.message);
    }
}

filterName.addEventListener('input', () => {
    const term = filterName.value.trim().toLocaleLowerCase('id');
    if (!term) {
        resetRegionFilter();
        return;
    }
    closeSuggestions();
    suggestionRequest = new AbortController();
    const { signal } = suggestionRequest;
    suggestions = [];
    regionOptions.replaceChildren();
    regionPopup.hidden = false;
    filterName.setAttribute('aria-expanded', 'true');
    text(regionStatus, 'Mencari wilayah kandidat…');
    suggestionTimer = setTimeout(() => searchCandidates(term, signal), 180);
});

filterName.addEventListener('keydown', event => {
    if (regionPopup.hidden) return;
    if (event.key === 'Escape') {
        event.preventDefault();
        closeSuggestions(true);
    } else if (suggestions.length && ['ArrowDown', 'ArrowUp'].includes(event.key)) {
        event.preventDefault();
        const step = event.key === 'ArrowDown' ? 1 : -1;
        const next = activeSuggestion < 0 ? (step === 1 ? 0 : suggestions.length - 1) : activeSuggestion + step;
        setActiveSuggestion(Math.max(0, Math.min(suggestions.length - 1, next)));
    } else if (event.key === 'Enter' && activeSuggestion >= 0) {
        event.preventDefault();
        selectSuggestion(suggestions[activeSuggestion]);
    }
});

clearRegion.addEventListener('click', () => {
    resetRegionFilter();
    filterName.focus();
});
document.addEventListener('pointerdown', event => {
    if (!autocomplete.contains(event.target) && !regionPopup.hidden) closeSuggestions(true);
});
autocomplete.addEventListener('focusout', event => {
    if (event.relatedTarget && !autocomplete.contains(event.relatedTarget)) closeSuggestions(true);
});

function conditionLabel(indicators) {
    return indicators?.kondisi_listrik_label ?? indicators?.kondisi_listrik;
}

function displayCount(value) {
    return value == null ? unavailable : number.format(value);
}

async function loadIndicators(candidates, signal) {
    const pending = [...new Set(candidates.filter(candidate => candidate.wilayah_tersedia).map(candidate => candidate.id))];
    const details = new Map();
    const read = async () => {
        while (!signal.aborted && pending.length) {
            const id = pending.shift();
            try {
                const detail = await request(candidateUrl(id), { signal });
                details.set(id, detail);
            } catch {
                if (!signal.aborted) details.set(id, null);
            }
        }
    };
    // The list endpoint omits indicators. Limit parallel detail requests.
    await Promise.all(Array.from({ length: Math.min(5, pending.length) }, read));
    return details;
}

function updateSummary(total, firstPage, details) {
    const top = firstPage.data.slice(0, 5);
    const first = top[0];
    const firstDetail = details.get(first?.id);
    const known = top.map(candidate => unservedHouseholdCount(details.get(candidate.id)?.indikator))
        .filter(value => value != null);
    const sum = known.reduce((total, value) => total + value, 0);
    const firstCount = unservedHouseholdLabel(firstDetail?.indikator);
    const firstMetadata = [
        first?.kode_referensi,
        first && (firstDetail?.wilayah_tersedia ?? first.wilayah_tersedia) === false ? 'Master tidak tersedia' : null,
        firstCount,
    ];
    text(find('[data-total]'), number.format(total));
    text(find('[data-top-kk]'), known.length ? number.format(sum) + ' KK' : unavailable);
    text(find('[data-top-kk-caption]'), top.length
        ? known.length + ' dari ' + top.length + ' wilayah memiliki data KK'
        : 'Belum ada kandidat');
    text(find('[data-first]'), first?.nama_wilayah ?? 'Belum ada kandidat');
    text(find('[data-first-code]'), firstMetadata.filter(Boolean).join(' · '));
}

function rowButton(label, candidate, action, className = 'button') {
    const button = element('button', label, className);
    button.type = 'button';
    button.setAttribute('aria-label', label + ' ' + candidate.nama_wilayah);
    button.addEventListener('click', action);
    return button;
}

function unservedHouseholdCount(indicators) {
    const source = indicators?.sumber_data?.toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim();
    // The shared column also stores affected households from other sources.
    if (source !== 'dataset wilayah 2024 bersih csv periode 2024 data acuan proyek') return null;

    const count = indicators.jumlah_kk_terdampak;
    return Number.isInteger(count) && count >= 0 ? count : null;
}

function unservedHouseholdLabel(indicators) {
    const count = unservedHouseholdCount(indicators);
    return count === null ? null : number.format(count) + ' KK';
}

function renderRow(candidate, detail, firstId, previous, next) {
    const row = document.createElement('tr');
    row.dataset.candidateId = candidate.id;
    row.classList.toggle('pbi20-first-row', candidate.id === firstId);
    const position = element('th', number.format(candidate.posisi));
    position.scope = 'row';
    const region = document.createElement('td');
    region.append(element('strong', candidate.nama_wilayah));
    if (candidate.kode_referensi) region.append(element('small', candidate.kode_referensi));
    if (!(detail?.wilayah_tersedia ?? candidate.wilayah_tersedia)) {
        region.append(element('small', 'Master tidak tersedia', 'pbi20-unavailable'));
    }
    if (candidate.catatan_pertimbangan) region.append(element('small', candidate.catatan_pertimbangan, 'pbi20-note-preview'));
    const indicators = detail?.indikator;
    const missing = '—';
    const submissionCount = indicators?.jumlah_pengajuan;
    const submissions = element('td', submissionCount == null ? missing : number.format(submissionCount), 'pbi20-number');
    submissions.dataset.submissionTotal = '';
    const actions = element('td', '', 'pbi20-row-actions');
    const ordering = element('div', '', 'pbi20-order-buttons');
    for (const [label, direction, neighbor] of [['Naik', 'naik', previous], ['Turun', 'turun', next]]) {
        const button = rowButton(label, candidate, () => moveCandidate(candidate, direction, neighbor));
        button.dataset.direction = direction;
        const manual = listOrder.value === 'manual';
        button.disabled = !manual || neighbor === null;
        if (!manual) button.title = 'Pilih Prioritas manual untuk mengubah urutan';
        else if (neighbor === null) button.title = direction === 'naik' ? 'Sudah di urutan teratas' : 'Sudah di urutan terbawah';
        ordering.append(button);
    }
    const more = element('details', '', 'pbi20-more-actions');
    const controls = element('div', '', 'pbi20-candidate-buttons');
    controls.append(
        rowButton('Edit catatan', candidate, () => openDetail(candidate.id, true)),
        rowButton('Riwayat', candidate, () => openHistory(candidate)),
        rowButton('Keluarkan', candidate, () => confirmRemoval(candidate), 'button pbi20-danger-link'),
    );
    more.append(element('summary', 'Lainnya'), controls);
    ordering.append(rowButton('Lihat detail', candidate, () => openDetail(candidate.id, false)), more);
    actions.append(ordering);
    row.append(
        position,
        region,
        element('td', indicators?.kabupaten ?? missing),
        element('td', unservedHouseholdLabel(indicators) ?? missing, 'pbi20-number'),
        element('td', indicators?.kecamatan ?? missing),
        submissions,
        actions,
    );
    return row;
}

function setFilterOptions(select, options) {
    const selected = select.value;
    if (selected && !options.has(selected)) options.set(selected, select.selectedOptions[0].text);
    select.length = 1;
    for (const [value, label] of [...options].sort((a, b) => a[1].localeCompare(b[1], 'id'))) {
        select.add(new Option(label, value));
    }
    select.value = selected;
}

function updateFilterOptions(candidates, details) {
    const districts = new Map();
    const conditions = new Map();
    for (const candidate of candidates) {
        const indicators = details.get(candidate.id)?.indikator;
        if (indicators?.kabupaten) districts.set(indicators.kabupaten, indicators.kabupaten);
        if (indicators?.kondisi_listrik) conditions.set(indicators.kondisi_listrik, conditionLabel(indicators));
    }
    setFilterOptions(filterDistrict, districts);
    setFilterOptions(filterCondition, conditions);
}

function renderList() {
    if (!currentList) return;
    const { result, details, firstId } = currentList;
    const previousPage = result.prev_page_url ? result.current_page - 1 : null;
    const nextPage = result.next_page_url ? result.current_page + 1 : null;
    const matching = result.data.flatMap((candidate, index) => {
        const detail = details.get(candidate.id);
        const indicators = detail?.indikator;
        if (selectedRegion && candidate.id !== selectedRegion.id) return [];
        if (filterDistrict.value && indicators?.kabupaten !== filterDistrict.value) return [];
        if (filterCondition.value && indicators?.kondisi_listrik !== filterCondition.value) return [];
        return [{ candidate, index, detail }];
    });
    if (listOrder.value === 'unserved') {
        matching.sort((a, b) => (unservedHouseholdCount(b.detail?.indikator) ?? -1)
            - (unservedHouseholdCount(a.detail?.indikator) ?? -1) || a.index - b.index);
    }
    const rows = matching.map(({ candidate, index, detail }) =>
        renderRow(candidate, detail, firstId, result.data[index - 1] ?? previousPage, result.data[index + 1] ?? nextPage));

    find('[data-rows]').replaceChildren(...rows);
    table.hidden = rows.length === 0;
    const failedDetails = [...details.values()].some(detail => detail === null);
    const empty = result.total === 0 ? 'Belum ada kandidat. Tambahkan wilayah untuk memulai.'
        : 'Tidak ada kandidat yang cocok pada halaman ini.';
    text(listStatus, [
        table.hidden ? empty : '',
        failedDetails ? 'Sebagian indikator gagal dimuat. Gunakan Muat ulang untuk mencoba kembali.' : '',
    ].filter(Boolean).join(' '));
    pagination(listPages, result, loadList);
    if (selectedRegion) listPages.hidden = true;
}

async function loadList(page = listPage, relocate = true) {
    listRequest?.abort();
    listRequest = new AbortController();
    const { signal } = listRequest;
    closeSuggestions(true);
    candidateCatalog = null;
    currentList = null;
    text(listStatus, 'Memuat daftar kandidat…');
    text(listError, '');
    reload.disabled = true;
    listPages.hidden = true;
    table.hidden = true;
    try {
        const result = await request(pageUrl(root.dataset.list, { page }), { signal });
        if (result.last_page < page) return loadList(result.last_page);
        if (selectedRegion && relocate && !result.data.some(candidate => candidate.id === selectedRegion.id)) {
            const catalog = await readCandidateCatalog(signal);
            if (signal.aborted) return;
            const match = catalog.find(candidate => candidate.id === selectedRegion?.id);
            if (match && match.page !== page) return loadList(match.page, false);
        }
        const firstPage = page === 1 ? result : await request(pageUrl(root.dataset.list, { page: 1 }), { signal });
        const details = await loadIndicators([...result.data, ...firstPage.data.slice(0, 5)], signal);
        if (signal.aborted) return;
        listPage = result.current_page;
        currentList = { result, details, firstId: firstPage.data[0]?.id };
        updateSummary(result.total, firstPage, details);
        updateFilterOptions(result.data, details);
        renderList();
    } catch (error) {
        if (signal.aborted) return;
        text(listStatus, '');
        text(listError, error.message);
    } finally {
        if (!signal.aborted) reload.disabled = false;
    }
}

async function moveCandidate(candidate, direction, neighbor) {
    if (changingOrder || neighbor === null) return;
    changingOrder = true;
    const unlock = lockDialog(root, '[data-table] button, [data-list-pagination] button, [data-reload], .pbi20-filters input, .pbi20-filters select, [data-clear-region]');
    const destination = typeof neighbor === 'number' ? neighbor : listPage;
    let error;
    text(find('[data-success]'), '');
    text(listError, '');
    try {
        if (typeof neighbor === 'number') {
            const result = await request(pageUrl(root.dataset.list, { page: neighbor }));
            neighbor = direction === 'naik' ? result.data.at(-1) : result.data[0];
            if (!neighbor) {
                const conflict = new Error('Urutan berubah. Coba lagi setelah daftar dimuat ulang.');
                conflict.status = 409;
                throw conflict;
            }
        }
        await request(candidateUrl(candidate.id) + '/urutan', {
            method: 'PATCH',
            body: { arah: direction, posisi: candidate.posisi, tetangga_id: neighbor.id, posisi_tetangga: neighbor.posisi },
        });
        text(find('[data-success]'), 'Urutan kandidat diperbarui.');
    } catch (failure) {
        error = failure;
    } finally {
        unlock();
        changingOrder = false;
    }
    if (!error) {
        await loadList(destination);
    } else if (error.status === 409 || error.status === 404) {
        await loadList();
        if (!listError.textContent) text(listError, error.message);
    } else {
        text(listError, error.message);
    }
    const button = find('[data-candidate-id="' + CSS.escape(String(candidate.id)) + '"] [data-direction="' + direction + '"]');
    (button && !button.disabled ? button : reload).focus();
}

const addDialog = find('[data-add-dialog]');
const searchForm = find('[data-search-form]');
const addForm = find('[data-add-form]');
const searchResults = find('[data-search-results]');
const options = find('[data-options]');
const searchPages = find('[data-search-pagination]');
const addSelection = find('[data-add-selection]');
const addButton = find('[type=submit]', addForm);
const addError = find('[data-add-error]');
let searchRequest;
let searchTerm = '';
let searchPage = 1;
const selectedAddRegions = new Map();
let savingCandidate = false;

function updateAddSelection() {
    const selected = [...selectedAddRegions.values()];
    text(addSelection, selected.length
        ? number.format(selected.length) + ' wilayah dipilih: ' + selected.map(region => region.nama_wilayah).join(', ')
        : '');
    addButton.disabled = savingCandidate || !selected.length;
}

function regionOption(region) {
    const label = element('label', '', 'pbi20-option');
    const checkbox = document.createElement('input');
    checkbox.type = 'checkbox';
    checkbox.name = 'wilayah_id';
    checkbox.value = region.id;
    checkbox.disabled = region.sudah_ditambahkan;
    if (region.sudah_ditambahkan) selectedAddRegions.delete(region.id);
    checkbox.checked = selectedAddRegions.has(region.id);
    checkbox.addEventListener('change', () => {
        if (checkbox.checked) selectedAddRegions.set(region.id, region);
        else selectedAddRegions.delete(region.id);
        updateAddSelection();
    });
    const description = document.createElement('span');
    description.append(
        element('strong', region.nama_wilayah),
        element('small', region.kode_referensi || 'Kode referensi belum tersedia'),
        element('small', [
            region.kecamatan ? 'Kecamatan ' + region.kecamatan : 'Kecamatan belum tersedia',
            region.kabupaten || 'Kabupaten/kota belum tersedia',
        ].join(' · ')),
    );
    if (region.sudah_ditambahkan) description.append(element('small', 'Sudah ditambahkan'));
    label.append(checkbox, description);
    return label;
}

async function searchRegions(page = 1) {
    searchRequest?.abort();
    searchRequest = new AbortController();
    const { signal } = searchRequest;
    text(find('[data-search-status]'), 'Mencari wilayah…');
    text(find('[data-search-error]'), '');
    text(addError, '');
    options.hidden = true;
    searchPages.hidden = true;
    searchResults.replaceChildren();
    updateAddSelection();
    addButton.disabled = true;
    try {
        const term = searchTerm;
        let result = await request(pageUrl(root.dataset.search, { q: term, page }), { signal });
        while (!signal.aborted && result.current_page > result.last_page) {
            result = await request(pageUrl(root.dataset.search, { q: term, page: result.last_page }), { signal });
        }
        if (signal.aborted) return;
        searchPage = result.current_page;
        searchResults.replaceChildren(...result.data.map(regionOption));
        updateAddSelection();
        options.hidden = result.data.length === 0;
        text(find('[data-search-status]'), options.hidden ? 'Tidak ada wilayah tersedia yang cocok.' : '');
        pagination(searchPages, result, searchRegions);
    } catch (error) {
        if (signal.aborted) return;
        updateAddSelection();
        text(find('[data-search-status]'), '');
        text(find('[data-search-error]'), error.message);
    }
}

const detailDialog = find('[data-detail-dialog]');
const detailContent = find('[data-detail-content]');
const noteForm = find('[data-note-form]');
const noteRead = find('[data-note-read]');
const noteEdit = find('textarea', noteForm);
const detailError = find('[data-detail-error]');
const noteError = find('[data-note-error]');
const photoStatus = find('[data-photo-status]');
const photoGrid = find('[data-photo-grid]');
const photoCount = find('[data-photo-count]');
const photoPages = find('[data-photo-pagination]');
const photoRetry = find('[data-photo-retry]');
const photoDate = new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeZone: 'Asia/Jakarta' });
let detailRequest;
let photoRequest;
let currentDetail;
let savingNote = false;

function entries(container, pairs) {
    container.replaceChildren(...pairs.map(([label, value]) => {
        const item = document.createElement('div');
        item.append(element('dt', label), element('dd', value ?? unavailable));
        return item;
    }));
}

function showNote(editing) {
    noteForm.hidden = !editing;
    noteRead.hidden = editing;
    if (editing) noteEdit.focus();
}

function documentationPhoto(photo) {
    const ticket = 'Pengajuan ' + photo.nomor_pengajuan;
    const figure = document.createElement('figure');
    const image = document.createElement('img');
    const caption = document.createElement('figcaption');
    image.alt = photo.keterangan || 'Foto dokumentasi ' + ticket;
    image.loading = 'lazy';
    image.decoding = 'async';
    image.addEventListener('error', () => {
        image.replaceWith(element('p', 'Foto tidak dapat dimuat.', 'pbi20-photo-error'));
    }, { once: true });
    image.src = photo.url;
    if (photo.keterangan) caption.append(element('strong', photo.keterangan));
    caption.append(element('span', ticket));
    if (photo.diajukan_pada) {
        const date = element('time', photoDate.format(new Date(photo.diajukan_pada + 'T00:00:00Z')));
        date.dateTime = photo.diajukan_pada;
        caption.append(date);
    }
    figure.append(image, caption);
    return figure;
}

async function loadPhotos(id, page = 1) {
    photoRequest?.abort();
    photoRequest = new AbortController();
    const { signal } = photoRequest;
    photoRetry.hidden = true;
    text(photoStatus, 'Memuat dokumentasi foto…');
    try {
        const result = await request(pageUrl(candidateUrl(id) + '/dokumentasi', { page }), { signal });
        if (signal.aborted) return;
        photoGrid.replaceChildren(...result.data.map(documentationPhoto));
        text(photoCount, result.total ? number.format(result.total) + ' foto' : '');
        text(photoStatus, result.total ? '' : 'Dokumentasi foto belum tersedia untuk wilayah ini.');
        pagination(photoPages, result, next => loadPhotos(id, next));
    } catch (error) {
        if (signal.aborted) return;
        text(photoStatus, error.message);
        photoRetry.hidden = false;
        photoRetry.onclick = () => loadPhotos(id, page);
    }
}

function resetPhotos() {
    photoRequest?.abort();
    photoGrid.replaceChildren();
    text(photoCount, '');
    text(photoStatus, '');
    photoPages.hidden = true;
    photoRetry.hidden = true;
}

function syncSubmissionTotal(candidate) {
    const total = candidate.indikator?.jumlah_pengajuan;
    const details = currentList?.details;
    if (details?.has(candidate.id)) {
        const cached = details.get(candidate.id);
        if (cached?.indikator) {
            cached.indikator.jumlah_pengajuan = total;
        } else if (candidate.indikator) {
            details.set(candidate.id, candidate);
        }
    }
    const cell = find('[data-candidate-id="' + CSS.escape(String(candidate.id)) + '"] [data-submission-total]');
    if (cell) text(cell, total == null ? '—' : number.format(total));
}

function renderDetail(candidate, editing) {
    currentDetail = candidate;
    find('[data-missing]').hidden = candidate.wilayah_tersedia;
    const indicators = candidate.indikator;
    const submissions = indicators?.pengajuan_per_status ?? [];
    const coordinates = indicators?.koordinat_wilayah;
    entries(find('[data-identity-values]'), [
        ['Nama wilayah', candidate.nama_wilayah],
        ['Kode referensi', candidate.kode_referensi || null],
        ['Kabupaten/Kota', indicators?.kabupaten],
        ['Kecamatan', indicators?.kecamatan],
        ['Peringkat', candidate.posisi == null ? null : number.format(candidate.posisi)],
        ['Koordinat Wilayah', coordinates ? coordinates.latitude + ', ' + coordinates.longitude : null],
    ]);

    const total = indicators?.jumlah_pengajuan;
    entries(find('[data-needs-values]'), [
        ['Jumlah KK belum berlistrik', unservedHouseholdLabel(indicators)],
        ['Jumlah pengajuan terkait', total == null ? null : number.format(total) + ' pengajuan'],
    ]);

    find('[data-submissions]').hidden = submissions.length === 0;
    entries(find('[data-submission-values]'), submissions.map(
        ({ label, jumlah }) => [label, displayCount(jumlah)],
    ));
    const invalidSubmissions = indicators?.jumlah_pengajuan_status_tidak_valid ?? 0;
    text(find('[data-submission-warning]'), invalidSubmissions
        ? number.format(invalidSubmissions) + ' pengajuan berstatus kosong atau tidak dikenal dikecualikan dari total.'
        : '');
    noteEdit.value = candidate.catatan_pertimbangan ?? '';
    text(find('[data-note-text]'), candidate.catatan_pertimbangan || 'Belum ada catatan.');
    detailContent.hidden = false;
    showNote(editing);
}

async function openDetail(id, editing) {
    detailRequest?.abort();
    resetPhotos();
    detailRequest = new AbortController();
    const { signal } = detailRequest;
    currentDetail = null;
    detailContent.hidden = true;
    text(detailError, '');
    text(noteError, '');
    text(find('[data-detail-status]'), 'Memuat indikator wilayah…');
    detailDialog.showModal();
    try {
        const candidate = await request(candidateUrl(id), { signal });
        if (!signal.aborted) {
            renderDetail(candidate, editing);
            syncSubmissionTotal(candidate);
            loadPhotos(id);
        }
    } catch (error) {
        if (!signal.aborted) text(detailError, error.message);
    } finally {
        if (!signal.aborted) text(find('[data-detail-status]'), '');
    }
}

function lockDialog(dialog, controls) {
    const states = [...dialog.querySelectorAll(controls)].map(control => [control, control.disabled]);
    states.forEach(([control]) => { control.disabled = true; });
    dialog.setAttribute('aria-busy', 'true');

    return () => {
        states.forEach(([control, disabled]) => { control.disabled = disabled; });
        dialog.removeAttribute('aria-busy');
    };
}

const removeDialog = find('[data-remove-dialog]');
const removeForm = find('[data-remove-form]');
const removeError = find('[data-remove-error]');
let removalCandidate;
let removing = false;

function confirmRemoval(candidate) {
    removalCandidate = candidate;
    text(find('[data-remove-name]'), candidate.nama_wilayah);
    text(removeError, '');
    removeDialog.showModal();
}

removeForm.addEventListener('submit', async event => {
    event.preventDefault();
    if (!removalCandidate || removing) return;
    removing = true;
    const unlock = lockDialog(removeDialog, 'button');
    text(removeError, '');
    try {
        await request(candidateUrl(removalCandidate.id), { method: 'DELETE' });
        if (selectedRegion?.id === removalCandidate.id) resetRegionFilter();
        removeDialog.close();
        text(find('[data-success]'), 'Kandidat dikeluarkan dari daftar.');
        await loadList();
        reload.focus();
    } catch (error) {
        text(removeError, error.message);
        if (error.status === 404 || error.status === 409) await loadList();
    } finally {
        removing = false;
        unlock();
    }
});

const historyDialog = find('[data-history-dialog]');
const historyStatus = find('[data-history-status]');
const historyError = find('[data-history-error]');
const historyRetry = find('[data-history-retry]');
const historyPages = find('[data-history-pagination]');
const historyRows = find('[data-history-rows]');
const activityLabels = new Map([
    ['ditambahkan', 'Kandidat ditambahkan'],
    ['catatan_diubah', 'Catatan diubah'],
    ['urutan_diubah', 'Urutan diubah'],
    ['dikeluarkan', 'Kandidat dikeluarkan'],
]);
const activityFields = [
    ['posisi', 'Posisi'],
    ['catatan_pertimbangan', 'Catatan pertimbangan'],
    ['nama_wilayah_snapshot', 'Nama wilayah'],
    ['kode_referensi_snapshot', 'Kode referensi'],
    ['wilayah_id', 'ID master wilayah'],
];
let historyCandidate = null;
let historyRequest;

function activityChanges(before, after) {
    const changed = activityFields.filter(([key]) => before?.[key] !== after?.[key]);
    if (!changed.length) return null;

    const details = element('details', '', 'pbi20-activity-changes');
    const comparison = element('div', '', 'pbi20-activity-comparison');
    for (const [label, snapshot] of [['Sebelum', before], ['Sesudah', after]]) {
        const section = document.createElement('section');
        section.append(element('h3', label));
        if (snapshot) {
            const list = element('dl', '', 'pbi20-activity-values');
            entries(list, changed.map(([key, fieldLabel]) => [fieldLabel, snapshot[key] ?? '—']));
            section.append(list);
        } else {
            section.append(element('p', '—'));
        }
        comparison.append(section);
    }
    details.append(element('summary', 'Lihat perubahan'), comparison);
    return details;
}

function renderActivity(activity) {
    const before = activity.data_sebelum;
    const after = activity.data_sesudah;
    const snapshot = after ?? before;
    const timestamp = Date.parse(activity.waktu_aktivitas);
    const time = element('time', Number.isNaN(timestamp) ? unavailable : activityTime.format(timestamp) + ' WIB');
    if (!Number.isNaN(timestamp)) time.dateTime = new Date(timestamp).toISOString();
    const row = element('li', '', 'pbi20-activity');
    const heading = element('div', '', 'pbi20-activity-heading');
    heading.append(element('strong', activityLabels.get(activity.jenis_aktivitas) ?? activity.jenis_aktivitas), time);
    const subject = snapshot?.nama_wilayah_snapshot ?? 'Kandidat #' + activity.kandidat_id;
    const meta = [subject, snapshot?.kode_referensi_snapshot, 'Pelaku: pengguna #' + activity.user_id];
    row.append(heading, element('p', meta.filter(Boolean).join(' · ')));
    const changes = activityChanges(before, after);
    if (changes) row.append(changes);
    return row;
}

async function loadHistory(page = 1) {
    historyRequest?.abort();
    historyRequest = new AbortController();
    const { signal } = historyRequest;
    const params = historyCandidate ? { page, kandidat_id: historyCandidate.id } : { page };
    text(historyStatus, 'Memuat riwayat aktivitas…');
    text(historyError, '');
    historyRetry.hidden = true;
    historyPages.hidden = true;
    historyRows.replaceChildren();
    try {
        const result = await request(pageUrl(root.dataset.history, params), { signal });
        if (signal.aborted) return;
        if (result.last_page < page) return loadHistory(result.last_page);
        historyRows.replaceChildren(...result.data.map(renderActivity));
        text(historyStatus, result.data.length === 0 ? 'Belum ada aktivitas.' : '');
        pagination(historyPages, result, loadHistory);
    } catch (error) {
        if (signal.aborted) return;
        text(historyStatus, '');
        text(historyError, error.message);
        historyRetry.hidden = false;
        historyRetry.onclick = () => loadHistory(page);
    }
}

function selectHistory(candidate) {
    historyCandidate = candidate;
    find('[data-history-filter]').hidden = candidate === null;
    text(find('[data-history-name]'), candidate?.nama_wilayah ?? '');
    loadHistory();
}

function openHistory(candidate = null) {
    historyDialog.showModal();
    selectHistory(candidate);
}

find('[data-history-all]').addEventListener('click', () => {
    selectHistory(null);
    find('[data-close]', historyDialog).focus();
});

find('[data-open-add]').addEventListener('click', () => {
    addForm.reset();
    searchForm.reset();
    searchTerm = '';
    selectedAddRegions.clear();
    addDialog.showModal();
    searchRegions();
});
searchForm.addEventListener('submit', event => {
    event.preventDefault();
    searchTerm = find('[name=q]', searchForm).value.trim();
    searchRegions();
});
addForm.addEventListener('submit', async event => {
    event.preventDefault();
    if (!selectedAddRegions.size || savingCandidate) return;
    const note = new FormData(addForm).get('catatan_pertimbangan').trim() || null;
    savingCandidate = true;
    const unlock = lockDialog(addDialog, 'button, input, textarea');
    text(addError, '');
    const errors = [];
    let added = 0;
    try {
        for (const [id, region] of selectedAddRegions) {
            try {
                await request(root.dataset.store, {
                    method: 'POST',
                    body: { wilayah_id: String(id), catatan_pertimbangan: note },
                });
                selectedAddRegions.delete(id);
                added++;
            } catch (error) {
                if (error.status === 409 && error.message === 'Wilayah sudah menjadi kandidat.') {
                    selectedAddRegions.delete(id);
                }
                errors.push(region.nama_wilayah + ' — ' + error.message);
            }
        }
        if (!errors.length) addDialog.close();
        if (added) {
            text(find('[data-success]'), added === 1 ? 'Wilayah ditambahkan ke daftar kandidat.'
                : number.format(added) + ' wilayah ditambahkan ke daftar kandidat.');
            await loadList(selectedRegion ? listPage : 1);
        }
    } finally {
        savingCandidate = false;
        unlock();
    }
    if (errors.length) {
        await searchRegions(searchPage);
        text(addError, errors.join(' '));
    }
});

find('[data-switch-edit]').addEventListener('click', () => showNote(true));
noteForm.addEventListener('submit', async event => {
    event.preventDefault();
    if (!currentDetail || savingNote) return;
    savingNote = true;
    const unlock = lockDialog(detailDialog, '[data-close], textarea, [type=submit]');
    text(noteError, '');
    try {
        const saved = await request(candidateUrl(currentDetail.id), {
            method: 'PATCH',
            body: { catatan_pertimbangan: noteEdit.value.trim() || null },
        });
        renderDetail({ ...currentDetail, catatan_pertimbangan: saved.catatan_pertimbangan }, false);
        find('[data-switch-edit]').focus();
        text(find('[data-detail-status]'), 'Catatan pertimbangan disimpan.');
        text(find('[data-success]'), 'Catatan pertimbangan disimpan.');
        await loadList();
    } catch (error) {
        text(noteError, error.message);
    } finally {
        savingNote = false;
        unlock();
    }
});

for (const [dialog, isSaving, cancelRequest] of [
    [addDialog, () => savingCandidate, () => searchRequest?.abort()],
    [detailDialog, () => savingNote, () => {
        detailRequest?.abort();
        resetPhotos();
    }],
    [removeDialog, () => removing, () => { removalCandidate = null; }],
    [historyDialog, () => false, () => historyRequest?.abort()],
]) {
    find('[data-close]', dialog).addEventListener('click', () => dialog.close());
    dialog.addEventListener('cancel', event => {
        if (isSaving()) event.preventDefault();
    });
    dialog.addEventListener('close', cancelRequest);
}

reload.addEventListener('click', () => loadList());
filterCondition.addEventListener('change', renderList);
filterDistrict.addEventListener('change', renderList);
listOrder.addEventListener('change', renderList);
find('[data-open-add]').disabled = false;
find('[data-open-history]').disabled = false;
find('[data-open-history]').addEventListener('click', () => openHistory());
loadList();
