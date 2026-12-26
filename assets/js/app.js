(function () {
    const apiUrl = 'api/entries.php';

    function showToast(msg) {
        const el = document.getElementById('toast');
        if (!el) return;
        el.textContent = msg;
        el.classList.add('show');
        setTimeout(() => el.classList.remove('show'), 2600);
    }

    async function postApi(payload) {
        const res = await fetch(apiUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload),
        });
        const data = await res.json();
        if (!res.ok || !data.ok) {
            throw new Error(data.error || 'Operation failed');
        }
        return data;
    }

    // Entry type tabs (Mall vs Payment)
    const tabButtons = document.querySelectorAll('.tab-btn');
    const entryTypeInput = document.getElementById('entry_type');
    const mallFields = document.querySelectorAll('.mall-only');
    const paymentFields = document.querySelectorAll('.payment-only');

    function setEntryType(type) {
        if (!entryTypeInput) return;
        entryTypeInput.value = type;
        tabButtons.forEach((b) => b.classList.toggle('active', b.dataset.type === type));
        mallFields.forEach((el) => el.classList.toggle('hidden', type !== 'mall'));
        paymentFields.forEach((el) => el.classList.toggle('hidden', type !== 'payment'));
    }

    tabButtons.forEach((btn) => {
        btn.addEventListener('click', () => setEntryType(btn.dataset.type));
    });

    // Live Weight * Rate calculation
    const weightInput = document.getElementById('weight_kg');
    const rateInput = document.getElementById('rate');
    const previewEl = document.getElementById('mall_preview');

    function updateMallPreview() {
        if (!weightInput || !rateInput || !previewEl) return;
        const w = parseFloat(weightInput.value) || 0;
        const r = parseFloat(rateInput.value) || 0;
        const total = Math.round(w * r);
        previewEl.textContent = 'Rs. ' + total.toLocaleString('en-US');
    }

    if (weightInput && rateInput) {
        weightInput.addEventListener('input', updateMallPreview);
        rateInput.addEventListener('input', updateMallPreview);
    }

    // Payment account quick chips
    document.querySelectorAll('.chip[data-account-id]').forEach((chip) => {
        chip.addEventListener('click', () => {
            const sel = document.getElementById('account_id');
            if (sel) sel.value = chip.dataset.accountId;
        });
    });

    // Main Add Entry Form
    const entryForm = document.getElementById('entryForm');
    if (entryForm) {
        entryForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(entryForm);
            const payload = Object.fromEntries(fd.entries());
            payload.action = 'add_entry';
            try {
                await postApi(payload);
                showToast('Entry saved successfully!');
                setTimeout(() => window.location.reload(), 300);
            } catch (err) {
                alert(err.message);
            }
        });
    }

    // Delete Entry
    document.querySelectorAll('.btn-delete-entry').forEach((btn) => {
        btn.addEventListener('click', async () => {
            if (!confirm('Are you sure you want to delete this entry?')) return;
            try {
                await postApi({ action: 'delete_entry', id: btn.dataset.id });
                showToast('Entry deleted');
                setTimeout(() => window.location.reload(), 250);
            } catch (err) {
                alert(err.message);
            }
        });
    });

    // Edit Entry Modal
    const editModal = document.getElementById('editModal');
    const editForm = document.getElementById('editEntryForm');

    document.querySelectorAll('.btn-edit-entry').forEach((btn) => {
        btn.addEventListener('click', () => {
            const row = JSON.parse(btn.dataset.entry);
            document.getElementById('edit_id').value = row.id;
            document.getElementById('edit_party_id').value = row.party_id;
            document.getElementById('edit_entry_date').value = isoToDmy(row.entry_date);
            document.getElementById('edit_entry_type').value = row.entry_type;
            document.getElementById('edit_farm_name').value = row.farm_name || '';
            document.getElementById('edit_vehicle_no').value = row.vehicle_no || '';
            document.getElementById('edit_weight_kg').value = row.weight_kg || '';
            document.getElementById('edit_rate').value = row.rate || '';
            document.getElementById('edit_payment_method').value = row.payment_method || '';
            document.getElementById('edit_payment_amount').value = row.payment_amount || '';
            document.getElementById('edit_notes').value = row.notes || '';

            const isMall = row.entry_type === 'mall';
            document.querySelectorAll('.edit-mall-only').forEach((el) => el.classList.toggle('hidden', !isMall));
            document.querySelectorAll('.edit-payment-only').forEach((el) => el.classList.toggle('hidden', isMall));

            editModal.classList.add('open');
        });
    });

    if (editForm) {
        editForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(editForm);
            const payload = Object.fromEntries(fd.entries());
            payload.action = 'update_entry';
            try {
                await postApi(payload);
                showToast('Entry updated');
                setTimeout(() => window.location.reload(), 250);
            } catch (err) {
                alert(err.message);
            }
        });
    }

    // Party Modal (New / Edit)
    const partyModal = document.getElementById('partyModal');
    const partyForm = document.getElementById('partyForm');

    const btnNewParty = document.getElementById('btnNewParty');
    if (btnNewParty) {
        btnNewParty.addEventListener('click', () => {
            document.getElementById('partyModalTitle').textContent = 'Add New Party / Khata';
            document.getElementById('party_action').value = 'add_party';
            document.getElementById('modal_party_id').value = '';
            document.getElementById('party_name').value = '';
            document.getElementById('party_phone').value = '';
            document.getElementById('party_address').value = '';
            document.getElementById('party_opening_balance').value = '0';
            partyModal.classList.add('open');
        });
    }

    const btnEditParty = document.getElementById('btnEditParty');
    if (btnEditParty) {
        btnEditParty.addEventListener('click', () => {
            const p = JSON.parse(btnEditParty.dataset.party);
            document.getElementById('partyModalTitle').textContent = 'Edit Party Details';
            document.getElementById('party_action').value = 'update_party';
            document.getElementById('modal_party_id').value = p.id;
            document.getElementById('party_name').value = p.name;
            document.getElementById('party_phone').value = p.phone || '';
            document.getElementById('party_address').value = p.address || '';
            document.getElementById('party_opening_balance').value = p.opening_balance || 0;
            partyModal.classList.add('open');
        });
    }

    if (partyForm) {
        partyForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(partyForm);
            const payload = Object.fromEntries(fd.entries());
            try {
                const res = await postApi(payload);
                showToast('Party saved!');
                if (res.party_id) {
                    window.location.href = 'index.php?party_id=' + res.party_id;
                } else {
                    window.location.reload();
                }
            } catch (err) {
                alert(err.message);
            }
        });
    }

    // Modal Close buttons
    document.querySelectorAll('[data-close-modal]').forEach((btn) => {
        btn.addEventListener('click', () => {
            btn.closest('.modal-backdrop').classList.remove('open');
        });
    });

    // Party switcher dropdown
    const partySwitcher = document.getElementById('partySwitcher');
    if (partySwitcher) {
        partySwitcher.addEventListener('change', () => {
            window.location.href = 'index.php?party_id=' + partySwitcher.value;
        });
    }

    function isoToDmy(iso) {
        if (!iso || !/^\d{4}-\d{2}-\d{2}$/.test(iso)) return iso || '';
        const [y, m, d] = iso.split('-');
        return `${d}-${m}-${y}`;
    }

    function dmyToIso(dmy) {
        if (!dmy || !/^\d{2}-\d{2}-\d{4}$/.test(dmy)) return '';
        const [d, m, y] = dmy.split('-');
        return `${y}-${m}-${d}`;
    }

    // Initialize dd-mm-yyyy date pickers
    document.querySelectorAll('.date-picker-wrap').forEach((wrap) => {
        const textInput = wrap.querySelector('.date-dmy');
        const proxy = wrap.querySelector('.date-native-proxy');
        if (!textInput || !proxy) return;

        proxy.addEventListener('focus', () => {
            const iso = dmyToIso(textInput.value.trim());
            if (iso) proxy.value = iso;
        });

        proxy.addEventListener('change', () => {
            if (proxy.value) {
                textInput.value = isoToDmy(proxy.value);
            }
        });
    });
})();
