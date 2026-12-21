
const api = async (path, options = {}) => {
    const response = await fetch('api/index.php' + path, {
        ...options,
        headers: {
            'Content-Type': 'application/json',
            ...(options.headers || {})
        }
    });

    const data = await response.json();

    if (!response.ok) {
        throw new Error(data.error || 'Permintaan gagal');
    }

    return data;
};

const formData = form =>
    Object.fromEntries(new FormData(form).entries());

const esc = value =>
    String(value ?? '').replace(/[&<>"']/g, char => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#39;'
    })[char]);

let allRentals = [];

const statusLabels = {
    dipesan: 'Dipesan',
    diambil: 'Sedang disewa',
    kembali: 'Dikembalikan',
    batal: 'Dibatalkan'
};

function isOverdue(rental) {
    return !['kembali', 'batal'].includes(rental.status) &&
        rental.return_date < new Date().toISOString().slice(0, 10);
}

function renderRentals() {
    const rowsElement = document.getElementById('rentalRows');
    if (!rowsElement) return;

    const keyword = (
        document.querySelector('#searchForm input[name="phone"]')?.value || ''
    ).toLowerCase().trim();

    const status = document.getElementById('statusFilter')?.value || '';

    const filtered = allRentals.filter(rental => {
        const matchesKeyword = [
            rental.renter_name,
            rental.phone,
            rental.equipment_name
        ].some(value => String(value ?? '').toLowerCase().includes(keyword));

        const matchesStatus = !status || rental.status === status;

        return matchesKeyword && matchesStatus;
    });

    rowsElement.innerHTML = filtered.map(rental => {
        const overdue = isOverdue(rental);

        return `
        <tr>
            <td>
                <strong>${esc(rental.renter_name)}</strong>
                ${overdue ? '<br><span class="rental-overdue">⚠ TERLAMBAT</span>' : ''}
            </td>
            <td>${esc(rental.phone)}</td>
            <td>${esc(rental.equipment_name)}</td>
            <td>${esc(rental.quantity)} unit</td>
            <td>${esc(rental.pickup_date)}</td>
            <td>${esc(rental.return_date)}</td>
            <td>
                <span class="status-badge status-${esc(rental.status)}">
                    ${esc(statusLabels[rental.status] || rental.status)}
                </span>
            </td>
            <td>
                <select aria-label="Ubah status penyewaan"
                    onchange="changeStatus(${Number(rental.id)},this.value)">
                    ${Object.keys(statusLabels).map(value => `
                        <option value="${value}"
                            ${rental.status === value ? 'selected' : ''}>
                            ${statusLabels[value]}
                        </option>
                    `).join('')}
                </select>
            </td>
            <td>
                <details class="rental-detail">
                    <summary>Detail</summary>
                    <div>
                        <b>Nama:</b> ${esc(rental.renter_name)}<br>
                        <b>Nomor HP:</b> ${esc(rental.phone)}<br>
                        <b>Peralatan:</b> ${esc(rental.equipment_name)}<br>
                        <b>Jumlah:</b> ${esc(rental.quantity)}<br>
                        <b>Tanggal ambil:</b> ${esc(rental.pickup_date)}<br>
                        <b>Tanggal kembali:</b> ${esc(rental.return_date)}<br>
                        <b>Status:</b> ${esc(statusLabels[rental.status] || rental.status)}
                    </div>
                </details>
            </td>
        </tr>`;
    }).join('') || `
        <tr>
            <td colspan="9" style="text-align:center;padding:25px">
                Tidak ada penyewaan yang cocok.
            </td>
        </tr>`;

    const cancelled = filtered.filter(r => r.status === 'batal').length;
    const overdueCount = filtered.filter(isOverdue).length;

    const info = document.getElementById('historyInfo');
    if (info) {
        info.textContent =
            `Menampilkan ${filtered.length} penyewaan • ` +
            `${cancelled} pembatalan • ${overdueCount} terlambat.`;
    }
}

async function loadRentals() {
    const rowsElement = document.getElementById('rentalRows');

    try {
        allRentals = await api('/rentals');
        renderRentals();
    } catch (error) {
        if (rowsElement) {
            rowsElement.innerHTML = `
                <tr><td colspan="9">${esc(error.message)}</td></tr>`;
        }
    }
}

// Tambahkan filter status pada riwayat.
const searchForm = document.getElementById('searchForm');

if (searchForm) {
    const filter = document.createElement('select');
    filter.id = 'statusFilter';
    filter.setAttribute('aria-label', 'Filter status');
    filter.style.maxWidth = '190px';
    filter.innerHTML = `
        <option value="">Semua status</option>
        <option value="dipesan">Dipesan</option>
        <option value="diambil">Sedang disewa</option>
        <option value="kembali">Dikembalikan</option>
        <option value="batal">Dibatalkan</option>
    `;

    searchForm.appendChild(filter);

    searchForm.querySelector('input[name="phone"]')
        ?.setAttribute('placeholder', 'Cari nama, nomor HP, atau alat...');

    searchForm.addEventListener('submit', event => {
        event.preventDefault();
        renderRentals();
    });

    searchForm.querySelector('input[name="phone"]')
        ?.addEventListener('input', renderRentals);

    filter.addEventListener('change', renderRentals);
}

// Tambah peralatan.
document.getElementById('equipmentForm')
    ?.addEventListener('submit', async event => {
        event.preventDefault();

        try {
            await api('/equipment', {
                method: 'POST',
                body: JSON.stringify(formData(event.target))
            });

            alert('Peralatan berhasil ditambahkan.');
            location.reload();
        } catch (error) {
            alert(error.message);
        }
    });

// Catat penyewaan.
document.getElementById('rentalForm')
    ?.addEventListener('submit', async event => {
        event.preventDefault();

        try {
            await api('/rentals', {
                method: 'POST',
                body: JSON.stringify(formData(event.target))
            });

            alert('Penyewaan berhasil dicatat.');
            location.reload();
        } catch (error) {
            alert(error.message);
        }
    });

// Ubah status.
window.changeStatus = async (id, status) => {
    if (!confirm(`Ubah status penyewaan menjadi "${statusLabels[status]}"?`)) {
        renderRentals();
        return;
    }

    try {
        await api(`/rentals/${id}/status`, {
            method: 'PATCH',
            body: JSON.stringify({ status })
        });

        alert('Status penyewaan berhasil diperbarui.');
        await loadRentals();
    } catch (error) {
        alert(error.message);
        await loadRentals();
    }
};

// Rekomendasi AI.
document.getElementById('aiForm')
    ?.addEventListener('submit', async event => {
        event.preventDefault();

        const output = document.getElementById('aiResult');
        output.textContent = 'Sedang meminta rekomendasi AI...';

        try {
            const result = await api('/ai-recommendation', {
                method: 'POST',
                body: JSON.stringify(formData(event.target))
            });

            output.textContent = result.recommendation;
        } catch (error) {
            output.textContent =
                error.message +
                '\n\nSilakan lanjutkan pencatatan penyewaan secara manual.';
        }
    });

// Tambahan tampilan status dan detail.
const extraStyle = document.createElement('style');
extraStyle.textContent = `
.status-badge {
    display:inline-block;
    padding:6px 10px;
    border-radius:20px;
    font-size:11px;
    font-weight:700;
    background:#edf2ed;
    color:#32664b;
}
.status-dipesan {background:#fff3dc;color:#9a681d}
.status-diambil {background:#e4f0e8;color:#245b39}
.status-kembali {background:#e9edf0;color:#53636c}
.status-batal {background:#fce9e7;color:#a54d43}
.rental-overdue {
    display:inline-block;
    margin-top:5px;
    color:#b34c35;
    font-size:10px;
    font-weight:800;
}
.rental-detail summary {
    cursor:pointer;
    color:#32664b;
    font-weight:700;
}
.rental-detail div {
    white-space:normal;
    min-width:220px;
    line-height:2;
    padding:12px;
    background:#f4f7f1;
    border-radius:9px;
    margin-top:8px;
}
#statusFilter {cursor:pointer}
`;
document.head.appendChild(extraStyle);

loadRentals();
