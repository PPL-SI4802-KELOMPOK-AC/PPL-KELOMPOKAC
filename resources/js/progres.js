const root = document.querySelector('[data-progress-page]');

if (root) {
    const list = root.querySelector('[data-region-list]');
    const detail = root.querySelector('[data-detail]');
    const search = root.querySelector('[data-search]');
    const toast = root.querySelector('[data-toast]');
    const newButton = root.querySelector('[data-new-progress]');
    let page = 1;
    let selectedId = null;
    let selectedRegion = null;
    let records = [];
    let submissions = [];
    let editing = null;
    let correctingId = null;
    let debounce;
    const base = root.dataset.baseUrl.replace(/\/$/, '');
    const detailBase = root.dataset.detailUrl.replace(/\/$/, '');
    const listBase = root.dataset.listUrl;

    const esc = value => String(value ?? '').replace(/[&<>"']/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[char]);
    const dateLabel = value => {
        if (!value) return 'Tanggal belum diisi';
        const date = new Date(`${value}T00:00:00`);
        return Number.isNaN(date.valueOf()) ? value : new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'long', year: 'numeric' }).format(date);
    };
    const toastMessage = (message, error = false) => {
        toast.textContent = message;
        toast.dataset.kind = error ? 'error' : 'success';
        toast.hidden = false;
        window.clearTimeout(toastMessage.timer);
        toastMessage.timer = window.setTimeout(() => { toast.hidden = true; }, 4200);
    };
    const api = async (url, method = 'GET', payload = null) => {
        const response = await fetch(url, {
            method,
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': root.dataset.csrf, 'X-Requested-With': 'XMLHttpRequest' },
            ...(payload ? { body: JSON.stringify(payload) } : {}),
        });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) {
            const errors = Object.values(data.errors || {}).flat();
            throw new Error(errors.join(' ') || data.message || 'Permintaan belum berhasil. Coba lagi.');
        }
        return data;
    };

    const renderRegions = data => {
        root.querySelector('[data-region-count]').textContent = `${data.total} wilayah`;
        root.querySelector('[data-page]').textContent = `${data.current_page} / ${data.last_page || 1}`;
        root.querySelector('[data-prev]').disabled = !data.prev_page_url;
        root.querySelector('[data-next]').disabled = !data.next_page_url;
        list.innerHTML = '';
        if (!data.data.length) {
            list.innerHTML = '<p class="progress-no-records">Wilayah tidak ditemukan.</p>';
            return;
        }
        data.data.forEach(region => {
            const current = region.id === selectedId;
            const finalized = !!region.latest_final;
            const status = finalized ? `Tahap ${esc(region.latest_final.tahap)}` : 'Belum ada progres final';
            const draftBadge = region.draft_count ? ` · ${region.draft_count} draf Anda` : '';
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'progress-region-item';
            button.dataset.regionId = region.id;
            button.setAttribute('aria-current', current ? 'true' : 'false');
            button.innerHTML = `<strong>${esc(region.nama)}</strong><small>${esc(region.alamat || 'Alamat belum tersedia')}</small><span class="progress-region-meta"><i class="progress-dot ${finalized ? 'progress-dot--done' : ''}" aria-hidden="true"></i>${status}${draftBadge}</span>`;
            button.addEventListener('click', () => loadRegion(region.id));
            list.append(button);
        });
    };

    let listRequest = 0;
    const renderSummary = summary => {
        root.querySelectorAll('[data-total]').forEach(card => {
            card.textContent = summary ? Number(summary[card.dataset.total]).toLocaleString('id-ID') : '—';
        });
    };
    const loadList = async (keepPosition = false) => {
        const request = ++listRequest;
        if (!keepPosition) list.innerHTML = '<p class="progress-no-records">Memuat wilayah…</p>';
        try {
            const query = new URLSearchParams({ page: String(page) });
            if (selectedId) query.set('selected', selectedId);
            if (search.value.trim()) query.set('q', search.value.trim());
            const data = await api(`${listBase}?${query}`);
            if (request === listRequest) {
                renderSummary(data.summary);
                const offset = keepPosition ? list.scrollTop : 0;
                renderRegions(data);
                list.scrollTop = offset;
            }
            return data.selected_stage;
        } catch (error) {
            if (request !== listRequest) return;
            renderSummary(null);
            list.innerHTML = `<p class="progress-no-records">${esc(error.message)}</p>`;
        }
    };

    const formMarkup = () => `
        <section class="progress-editor" data-editor hidden aria-labelledby="editor-title">
            <div class="progress-editor-head"><h3 id="editor-title">Catat progres</h3><button type="button" class="progress-link-button" data-close-editor>Tutup</button></div>
            <form data-progress-form>
                <input type="hidden" name="wilayah_id" value="">
                <div class="progress-form-alert" data-form-alert hidden role="alert"></div>
                <div class="progress-field"><label for="progress-stage">Tahap progres</label><select id="progress-stage" name="tahap"><option value="">Pilih tahap</option><option>Survei</option><option>Pemasangan</option><option>Selesai</option></select></div>
                <div class="progress-field"><label for="progress-date">Tanggal kejadian</label><input id="progress-date" name="tanggal_progres" type="date"></div>
                <div class="progress-field"><label for="progress-kk">Capaian KK terlayani kumulatif</label><input id="progress-kk" name="capaian_kk" type="number" min="0" step="1" inputmode="numeric"><small>Isi jumlah KK yang sudah terlayani sampai tanggal ini. Tidak memakai KK terdampak wilayah.</small></div>
                <div class="progress-field"><label for="progress-submission">Pengajuan terkait (opsional)</label><select id="progress-submission" name="pengajuan_id"><option value="">Tanpa pengajuan</option></select></div>
                <div class="progress-field progress-field--wide"><label for="progress-description">Keterangan</label><textarea id="progress-description" name="keterangan" maxlength="5000" placeholder="Jelaskan perkembangan penanganan"></textarea></div>
                <div class="progress-field progress-field--wide" data-correction-field hidden><label for="progress-correction-reason">Alasan koreksi</label><textarea id="progress-correction-reason" name="alasan_koreksi" maxlength="2000" placeholder="Jelaskan alasan koreksi catatan final"></textarea></div>
                <div class="progress-form-actions"><button class="button" type="button" data-close-editor>Batal</button><button class="button button--primary" type="submit" data-save-draft>Simpan draf</button><button class="button button--primary" type="button" data-finalize-new>Finalkan</button></div>
            </form>
        </section>`;

    const stageMarkup = stage => {
        const stages = ['Survei', 'Pemasangan', 'Selesai'];
        const heading = '<h3 class="progress-stage-title">Tahapan progres saat ini</h3>';
        if (!stages.includes(stage)) {
            const message = stage === null ? 'Belum ada progres final sampai hari ini.' : 'Tahap belum dapat ditampilkan.';
            return `${heading}<p class="progress-stage-empty" data-stage-empty>${message}</p>`;
        }
        const steps = stages.map(label =>
            `<li ${label === stage ? 'aria-current="step"' : ''}><span>${label}</span></li>`
        ).join('');
        return `${heading}<ol class="progress-stages" aria-label="Tahap final saat ini" data-stages>${steps}</ol>`;
    };

    const renderDetail = (data, stage) => {
        const region = data.wilayah;
        records = data.catatan;
        newButton.disabled = false;
        const facts = [
            `Kondisi listrik: ${region.kondisi_listrik || 'Belum tersedia'}`,
            `KK terdampak: ${region.kk_terdampak == null ? 'Belum tersedia' : Number(region.kk_terdampak).toLocaleString('id-ID')} (data kebutuhan, bukan sasaran/capaian)`,
            `Koordinat: ${region.latitude && region.longitude ? `${region.latitude}, ${region.longitude}` : 'Belum tersedia'}`,
        ];
        const rows = records.map(record => {
            const draft = record.status === 'draft';
            const actions = draft
                ? `<div class="progress-entry-actions"><button type="button" data-action="edit" data-id="${record.id}">Edit draf</button><button type="button" data-action="finalize" data-id="${record.id}">Finalkan</button><button type="button" class="danger" data-action="delete" data-id="${record.id}">Hapus</button></div>`
                : `<div class="progress-entry-actions"><button type="button" data-action="correct" data-id="${record.id}">Buat koreksi</button></div>`;
            const correction = record.dikoreksi_dari_id ? `<p class="progress-correction">Koreksi catatan #${record.dikoreksi_dari_id}: ${esc(record.alasan_koreksi || '')}</p>` : '';
            const finalizedAt = record.finalized_at ? ` · Difinalkan ${esc(new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(record.finalized_at)))}` : '';
            return `<article class="progress-entry ${draft ? 'progress-entry--draft' : ''}"><div class="progress-entry-head"><div><h4>${esc(record.tahap || 'Tahap belum diisi')} ${draft ? '<span class="progress-subtle">· Draf</span>' : ''}</h4><time>${esc(dateLabel(record.tanggal_progres))}</time></div>${actions}</div><div class="progress-entry-metrics"><span>${record.capaian_kk == null ? 'Capaian KK belum diisi' : `${Number(record.capaian_kk).toLocaleString('id-ID')} KK terlayani kumulatif`}</span>${!draft && record.pencatat ? `<span>Dicatat ${esc(record.pencatat)}</span>` : ''}${!draft && finalizedAt ? `<span>${finalizedAt.slice(3)}</span>` : ''}</div>${record.keterangan ? `<p>${esc(record.keterangan)}</p>` : ''}${correction}</article>`;
        }).join('');
        detail.innerHTML = `<header class="progress-detail-header"><div><h2>${esc(region.nama)}</h2><p>${esc(region.alamat || 'Alamat belum tersedia')}</p></div><button class="button button--primary" type="button" data-detail-new>＋ Catat progres</button></header><div class="progress-region-facts">${facts.map(fact => `<span class="progress-fact">${esc(fact)}</span>`).join('')}</div><section class="progress-chronology"><h3>Kronologi progres</h3><p>Catatan final menjadi riwayat resmi; draf hanya terlihat oleh pembuatnya.</p><div class="progress-timeline">${rows || '<p class="progress-no-records">Belum ada catatan progres untuk wilayah ini.</p>'}</div></section>${formMarkup()}`;
        detail.querySelector('.progress-chronology').insertAdjacentHTML('beforebegin', stageMarkup(stage));
        detail.querySelector('[data-detail-new]').addEventListener('click', () => openEditor());
        detail.querySelectorAll('[data-close-editor]').forEach(button => button.addEventListener('click', closeEditor));
        detail.querySelector('[data-progress-form]').addEventListener('submit', saveDraft);
        detail.querySelector('[data-finalize-new]').addEventListener('click', finalizeNew);
        detail.querySelectorAll('[data-action]').forEach(button => button.addEventListener('click', handleAction));
    };

    const loadRegion = async id => {
        const regionId = Number(id);
        selectedId = regionId;
        newButton.disabled = false;
        const stage = await loadList(true);
        if (regionId !== selectedId) return;
        detail.innerHTML = '<div class="progress-empty"><h2>Memuat kronologi…</h2></div>';
        try {
            const data = await api(`${detailBase}/${regionId}`);
            if (regionId !== selectedId) return;
            selectedRegion = data.wilayah;
            renderDetail(data, stage);
        } catch (error) {
            if (regionId !== selectedId) return;
            detail.innerHTML = `<div class="progress-empty"><h2>Data belum dapat dimuat</h2><p>${esc(error.message)}</p></div>`;
            newButton.disabled = true;
        }
    };

    const populateSubmissions = async selected => {
        const select = detail.querySelector('[name="pengajuan_id"]');
        select.innerHTML = '<option value="">Tanpa pengajuan</option>';
        try {
            submissions = await api(`${root.dataset.submissionUrl}/${selectedId}/pengajuan`);
            submissions.forEach(item => {
                const option = document.createElement('option');
                option.value = item.id;
                option.textContent = `${item.nomor_tiket || `Pengajuan #${item.id}`} · ${item.status_terkini}`;
                select.append(option);
            });
            select.value = selected || '';
        } catch (error) { toastMessage(error.message, true); }
    };

    const openEditor = async (record = null, correction = false) => {
        if (!selectedRegion) return;
        editing = record;
        correctingId = correction && record ? record.id : null;
        const editor = detail.querySelector('[data-editor]');
        const form = detail.querySelector('[data-progress-form]');
        const fields = form.elements;
        form.reset();
        fields.namedItem('wilayah_id').value = selectedId;
        fields.namedItem('tahap').value = record?.tahap || '';
        fields.namedItem('tanggal_progres').value = record?.tanggal_progres || '';
        fields.namedItem('capaian_kk').value = record?.capaian_kk ?? '';
        fields.namedItem('keterangan').value = record?.keterangan || '';
        fields.namedItem('alasan_koreksi').value = record?.alasan_koreksi || '';
        detail.querySelector('[data-correction-field]').hidden = !correctingId && !record?.dikoreksi_dari_id;
        detail.querySelector('[data-editor] h3').textContent = correctingId ? `Koreksi catatan #${record.id}` : record ? 'Edit draf progres' : 'Catat progres';
        const finalizeButton = detail.querySelector('[data-finalize-new]');
        finalizeButton.hidden = !!record;
        editor.hidden = false;
        await populateSubmissions(record?.pengajuan_id);
        editor.scrollIntoView({ behavior: 'smooth', block: 'center' });
        fields.namedItem('tahap').focus();
    };

    const closeEditor = () => { const editor = detail.querySelector('[data-editor]'); if (editor) editor.hidden = true; editing = null; correctingId = null; };
    const formPayload = () => {
        const form = detail.querySelector('[data-progress-form]');
        const payload = Object.fromEntries(new FormData(form).entries());
        ['pengajuan_id', 'tahap', 'tanggal_progres', 'capaian_kk', 'keterangan', 'alasan_koreksi'].forEach(key => { if (payload[key] === '') payload[key] = null; });
        payload.wilayah_id = Number(payload.wilayah_id);
        if (payload.pengajuan_id) payload.pengajuan_id = Number(payload.pengajuan_id);
        if (payload.capaian_kk !== null) payload.capaian_kk = Number(payload.capaian_kk);
        return payload;
    };
    const showFormError = message => { const box = detail.querySelector('[data-form-alert]'); box.textContent = message; box.hidden = false; };
    const saveDraft = async event => {
        event.preventDefault();
        const form = event.currentTarget;
        const alert = form.querySelector('[data-form-alert]');
        alert.hidden = true;
        const save = form.querySelector('[data-save-draft]');
        save.disabled = true;
        try {
            const payload = formPayload();
            if (correctingId) {
                await api(`${base}/${correctingId}/koreksi`, 'POST', payload);
                toastMessage('Draf koreksi disimpan. Finalkan setelah diperiksa.');
            } else if (editing) {
                await api(`${base}/${editing.id}`, 'PUT', payload);
                toastMessage('Draf progres diperbarui.');
            } else {
                await api(base, 'POST', payload);
                toastMessage('Draf progres disimpan.');
            }
            await loadRegion(selectedId);
        } catch (error) { showFormError(error.message); }
        finally { save.disabled = false; }
    };
    const finalizeRecord = async id => {
        if (!window.confirm('Finalkan catatan ini? Catatan final tidak dapat diedit; kesalahan diperbaiki melalui catatan koreksi.')) return;
        try { await api(`${base}/${id}/finalisasi`, 'POST', {}); toastMessage('Catatan progres difinalkan.'); await loadRegion(selectedId); }
        catch (error) { toastMessage(error.message, true); }
    };
    const finalizeNew = async () => {
        const form = detail.querySelector('[data-progress-form]');
        const alert = form.querySelector('[data-form-alert]');
        const button = form.querySelector('[data-finalize-new]');
        alert.hidden = true;
        button.disabled = true;
        let newlyCreatedId = null;
        try {
            const payload = formPayload();
            let record;
            if (correctingId) {
                record = await api(`${base}/${correctingId}/koreksi`, 'POST', payload);
                newlyCreatedId = record.progres.id;
                await api(`${base}/${record.progres.id}/finalisasi`, 'POST', {});
            } else if (editing) {
                await api(`${base}/${editing.id}`, 'PUT', payload);
                await api(`${base}/${editing.id}/finalisasi`, 'POST', {});
            } else {
                record = await api(base, 'POST', payload);
                newlyCreatedId = record.progres.id;
                await api(`${base}/${record.progres.id}/finalisasi`, 'POST', {});
            }
            toastMessage(correctingId ? 'Koreksi difinalkan.' : 'Catatan progres difinalkan.');
            await loadRegion(selectedId);
        } catch (error) {
            if (newlyCreatedId) {
                await loadRegion(selectedId);
                toastMessage(`${error.message} Draf tersimpan dan dapat difinalkan dari kronologi.`, true);
            } else showFormError(error.message);
        } finally { button.disabled = false; }
    };
    const handleAction = async event => {
        const button = event.currentTarget;
        const record = records.find(item => item.id === Number(button.dataset.id));
        if (!record) return;
        if (button.dataset.action === 'edit') await openEditor(record);
        if (button.dataset.action === 'correct') await openEditor(record, true);
        if (button.dataset.action === 'finalize') await finalizeRecord(record.id);
        if (button.dataset.action === 'delete' && window.confirm('Hapus draf progres ini?')) {
            try { await api(`${base}/${record.id}`, 'DELETE'); toastMessage('Draf progres dihapus.'); await loadRegion(selectedId); }
            catch (error) { toastMessage(error.message, true); }
        }
    };

    root.querySelector('[data-prev]').addEventListener('click', () => { page = Math.max(1, page - 1); loadList(); });
    root.querySelector('[data-next]').addEventListener('click', () => { page += 1; loadList(); });
    search.addEventListener('input', () => { window.clearTimeout(debounce); debounce = window.setTimeout(() => { page = 1; loadList(); }, 250); });
    newButton.addEventListener('click', () => { if (selectedRegion) openEditor(); });
    loadList();
}
