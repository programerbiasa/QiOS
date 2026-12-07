<?php
/**
 * Komponen Dashboard Analitik Keuntungan Penjualan Interaktif
 * - KPI Summary Cards (Total Modal/HPP, Total Omzet, Laba Bersih, Margin)
 * - Animated Smooth Spline Chart (Chart.js) dengan Gradient Fill ~20% memudar ke transparan
 * - Tabel Dinamis dengan Inline-Edit (Qty, HPP, Harga Jual) & Form Tambah Produk Real-Time
 */

$analytics_rows = [];
try {
    $stmt_analytics = $pdo->query("
        SELECT
            p.id,
            p.nama_produk,
            p.harga_beli AS hpp_master,
            p.harga AS harga_jual_master,
            COALESCE(SUM(CASE WHEN ord.id IS NOT NULL THEN pd.jumlah ELSE 0 END), 0) AS qty_terjual,
            COALESCE(SUM(CASE WHEN ord.id IS NOT NULL THEN pd.subtotal ELSE 0 END), 0) AS total_omzet_db,
            COALESCE(SUM(CASE WHEN ord.id IS NOT NULL THEN COALESCE(NULLIF(pd.harga_beli, 0), p.harga_beli, 0) * pd.jumlah ELSE 0 END), 0) AS total_modal_db
        FROM produk p
        LEFT JOIN pesanan_detail pd ON p.id = pd.produk_id
        LEFT JOIN pesanan ord ON pd.pesanan_id = ord.id AND ord.status = 'SELESAI'
        GROUP BY p.id
        ORDER BY qty_terjual DESC, total_omzet_db DESC, p.nama_produk ASC
    ");
    $raw_rows = $stmt_analytics->fetchAll();

    foreach ($raw_rows as $r) {
        $qty = (int)$r['qty_terjual'];
        $hpp = $qty > 0
            ? round((float)$r['total_modal_db'] / $qty, 2)
            : (float)$r['hpp_master'];
        $harga_jual = $qty > 0
            ? round((float)$r['total_omzet_db'] / $qty, 2)
            : (float)$r['harga_jual_master'];

        $analytics_rows[] = [
            'id'         => (int)$r['id'],
            'nama'       => (string)$r['nama_produk'],
            'qty'        => $qty,
            'hpp'        => (float)$hpp,
            'harga_jual' => (float)$harga_jual,
        ];
    }
} catch (Throwable $e) {
    $analytics_rows = [];
}
?>

<style>
    .pa-card {
        background: var(--bg-card, #111827);
        border: 1px solid var(--border-color, #334155);
        border-radius: 16px;
        box-shadow: 0 10px 28px rgba(0, 0, 0, 0.35);
    }
    .pa-kpi-card {
        background: rgba(15, 23, 42, 0.72);
        border: 1px solid rgba(148, 163, 184, 0.16);
        border-radius: 14px;
        padding: 1rem 1.15rem;
        transition: transform 0.2s ease, border-color 0.2s ease;
    }
    .pa-kpi-card:hover {
        transform: translateY(-2px);
        border-color: rgba(148, 163, 184, 0.35);
    }
    .pa-kpi-label {
        font-size: 0.76rem;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: #94a3b8;
        font-weight: 600;
    }
    .pa-kpi-value {
        font-size: 1.32rem;
        font-weight: 700;
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        margin-top: 0.2rem;
    }
    .pa-chart-wrap {
        position: relative;
        height: 330px;
        width: 100%;
        opacity: 0;
        transform: translateY(6px);
        transition: opacity 0.85s ease, transform 0.85s ease;
    }
    .pa-chart-wrap.pa-ready {
        opacity: 1;
        transform: translateY(0);
    }
    .pa-inline-input {
        background: rgba(15, 23, 42, 0.85) !important;
        border: 1px solid rgba(148, 163, 184, 0.25) !important;
        color: #f8fafc !important;
        border-radius: 8px;
        padding: 0.32rem 0.5rem;
        font-size: 0.85rem;
        transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }
    .pa-inline-input:focus {
        border-color: #3b82f6 !important;
        box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.25) !important;
        outline: none;
    }
    .pa-inline-num {
        text-align: right;
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        min-width: 96px;
    }
    .pa-inline-qty {
        text-align: center;
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        min-width: 72px;
        max-width: 88px;
    }
    .pa-dot {
        display: inline-block;
        width: 10px;
        height: 10px;
        border-radius: 50%;
        margin-right: 6px;
    }
    .pa-dot-green { background-color: #10b981; box-shadow: 0 0 8px rgba(16, 185, 129, 0.6); }
    .pa-dot-blue  { background-color: #3b82f6; box-shadow: 0 0 8px rgba(59, 130, 246, 0.6); }
    .pa-dot-slate { background-color: #94a3b8; }
</style>

<section class="pa-card p-3 p-md-4 mb-4" id="profitAnalyticsSection">
    <!-- Header Section -->
    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-4">
        <div>
            <div class="d-flex align-items-center gap-2 mb-1">
                <span class="badge rounded-pill px-2 py-1" style="background: rgba(16, 185, 129, 0.15); color: #10b981; border: 1px solid rgba(16, 185, 129, 0.35);">
                    <i class="bi bi-graph-up-arrow me-1"></i>Analitik Real-Time
                </span>
                <span class="text-secondary small">Simulasi &amp; Monitoring Laba Penjualan</span>
            </div>
            <h4 class="fw-bold text-white mb-0">Dashboard Analitik Keuntungan Penjualan</h4>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="small text-secondary me-2"><span class="pa-dot pa-dot-green"></span>Laba Bersih</span>
            <span class="small text-secondary me-2"><span class="pa-dot pa-dot-blue"></span>Total Omzet</span>
            <span class="small text-secondary me-2"><span class="pa-dot pa-dot-slate"></span>Total Modal (HPP)</span>
            <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3" id="paBtnReset" title="Kembalikan ke data asli database">
                <i class="bi bi-arrow-counterclockwise me-1"></i>Reset Data Server
            </button>
        </div>
    </div>

    <!-- 4 KPI Cards -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
            <div class="pa-kpi-card h-100" style="border-left: 3px solid #94a3b8;">
                <div class="pa-kpi-label"><i class="bi bi-box-seam me-1"></i>Total Modal (HPP)</div>
                <div class="pa-kpi-value text-light" id="paKpiModal">Rp 0</div>
                <div class="small text-secondary mt-1" id="paKpiQty">0 unit terjual</div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="pa-kpi-card h-100" style="border-left: 3px solid #3b82f6;">
                <div class="pa-kpi-label" style="color: #60a5fa;"><i class="bi bi-cash-stack me-1"></i>Total Omzet</div>
                <div class="pa-kpi-value" style="color: #60a5fa;" id="paKpiOmzet">Rp 0</div>
                <div class="small text-secondary mt-1">Pendapatan kotor penjualan</div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="pa-kpi-card h-100" style="border-left: 3px solid #10b981;">
                <div class="pa-kpi-label" style="color: #34d399;"><i class="bi bi-trophy me-1"></i>Laba Bersih</div>
                <div class="pa-kpi-value" style="color: #34d399;" id="paKpiLaba">Rp 0</div>
                <div class="small text-secondary mt-1">Total Omzet &minus; Total Modal</div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="pa-kpi-card h-100" style="border-left: 3px solid #38bdf8;">
                <div class="pa-kpi-label text-info"><i class="bi bi-percent me-1"></i>Rata-rata Margin</div>
                <div class="pa-kpi-value text-info" id="paKpiMargin">0.0%</div>
                <div class="small text-secondary mt-1">(Laba Bersih / Omzet) &times; 100</div>
            </div>
        </div>
    </div>

    <!-- Animated Smooth Spline Chart -->
    <div class="pa-kpi-card mb-4">
        <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
            <h6 class="fw-bold text-white mb-0">
                <i class="bi bi-activity text-success me-2"></i>Tren Omzet, Modal (HPP), dan Laba Bersih per Produk
            </h6>
            <span class="badge bg-dark border border-secondary text-secondary small">Smooth Spline Curve &bull; Hover untuk rincian</span>
        </div>
        <div class="pa-chart-wrap" id="paChartWrap">
            <canvas id="paProfitChart"></canvas>
        </div>
    </div>

    <!-- Form Tambah Produk Simulasi / Analitik -->
    <form id="paAddForm" class="row g-2 align-items-end p-3 rounded-3 mb-3" style="background: rgba(15, 23, 42, 0.6); border: 1px dashed rgba(148, 163, 184, 0.3);">
        <div class="col-12 col-md-4">
            <label for="paNewNama" class="form-label small text-secondary fw-semibold mb-1">Tambah Produk ke Analitik</label>
            <input type="text" class="form-control pa-inline-input" id="paNewNama" placeholder="Nama produk baru..." required>
        </div>
        <div class="col-4 col-md-2">
            <label for="paNewQty" class="form-label small text-secondary fw-semibold mb-1">Qty Terjual</label>
            <input type="number" min="0" step="1" class="form-control pa-inline-input text-center font-monospace" id="paNewQty" value="10" required>
        </div>
        <div class="col-4 col-md-2">
            <label for="paNewHpp" class="form-label small text-secondary fw-semibold mb-1">HPP (Rp)</label>
            <input type="number" min="0" step="100" class="form-control pa-inline-input text-end font-monospace" id="paNewHpp" value="5000" required>
        </div>
        <div class="col-4 col-md-2">
            <label for="paNewHarga" class="form-label small text-secondary fw-semibold mb-1">Harga Jual (Rp)</label>
            <input type="number" min="0" step="100" class="form-control pa-inline-input text-end font-monospace" id="paNewHarga" value="8000" required>
        </div>
        <div class="col-12 col-md-2">
            <button type="submit" class="btn btn-success w-100 fw-semibold rounded-3 py-1">
                <i class="bi bi-plus-lg me-1"></i>Tambah
            </button>
        </div>
    </form>

    <!-- Tabel Dinamis Inline-Edit -->
    <div class="table-responsive rounded-3 border border-secondary">
        <table class="table table-hover table-dark align-middle mb-0" id="paDynamicTable">
            <thead class="table-secondary">
                <tr>
                    <th style="min-width: 190px;">Nama Produk</th>
                    <th class="text-center" style="width: 100px;">Qty Terjual</th>
                    <th class="text-end" style="width: 130px;">Harga Pokok (HPP)</th>
                    <th class="text-end" style="width: 130px;">Harga Jual</th>
                    <th class="text-end" style="width: 145px;">Total Modal</th>
                    <th class="text-end" style="width: 145px; color: #2563eb;">Total Omzet</th>
                    <th class="text-end" style="width: 145px; color: #059669;">Laba Bersih</th>
                    <th class="text-end" style="width: 100px;">Margin</th>
                    <th class="text-center" style="width: 56px;">Hapus</th>
                </tr>
            </thead>
            <tbody id="paTableBody"></tbody>
            <tfoot class="border-top border-secondary" style="background: #0f172a;">
                <tr class="fw-bold">
                    <td class="text-uppercase text-secondary small">Total Keseluruhan</td>
                    <td class="text-center font-monospace text-white" id="paFootQty">0</td>
                    <td class="text-end text-secondary">-</td>
                    <td class="text-end text-secondary">-</td>
                    <td class="text-end font-monospace text-light" id="paFootModal">Rp 0</td>
                    <td class="text-end font-monospace" style="color: #60a5fa;" id="paFootOmzet">Rp 0</td>
                    <td class="text-end font-monospace" style="color: #34d399;" id="paFootLaba">Rp 0</td>
                    <td class="text-end font-monospace text-info" id="paFootMargin">0.0%</td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
    </div>
</section>

<script src="../assets/vendor/chartjs/chart.umd.min.js"></script>
<script>
(function() {
    const initialServerRows = <?= json_encode($analytics_rows, JSON_UNESCAPED_UNICODE) ?>;
    let rows = JSON.parse(JSON.stringify(initialServerRows));

    const fmtRp = (val) => {
        const num = Math.round(Number(val) || 0);
        const prefix = num < 0 ? '-Rp ' : 'Rp ';
        return prefix + Math.abs(num).toLocaleString('id-ID');
    };

    const calcRow = (r) => {
        const qty = Math.max(0, Number(r.qty) || 0);
        const hpp = Math.max(0, Number(r.hpp) || 0);
        const hj  = Math.max(0, Number(r.harga_jual) || 0);
        const totalModal = qty * hpp;
        const totalOmzet = qty * hj;
        const labaBersih = totalOmzet - totalModal;
        const margin     = totalOmzet > 0 ? (labaBersih / totalOmzet) * 100 : 0;
        return { qty, hpp, hj, totalModal, totalOmzet, labaBersih, margin };
    };

    // Chart.js instance & gradient builder (~20% top fading to 0% bottom)
    let profitChart = null;
    const makeGradient = (ctx, chartArea, rgb) => {
        if (!chartArea) return `rgba(${rgb}, 0.15)`;
        const grad = ctx.createLinearGradient(0, chartArea.top, 0, chartArea.bottom);
        grad.addColorStop(0, `rgba(${rgb}, 0.22)`);
        grad.addColorStop(0.65, `rgba(${rgb}, 0.08)`);
        grad.addColorStop(1, `rgba(${rgb}, 0.0)`);
        return grad;
    };

    function initOrUpdateChart(animateSoft = true) {
        const canvas = document.getElementById('paProfitChart');
        if (!canvas || typeof Chart === 'undefined') return;

        const labels = rows.map(r => r.nama.length > 20 ? r.nama.slice(0, 18) + '…' : r.nama);
        const dataLaba  = rows.map(r => calcRow(r).labaBersih);
        const dataOmzet = rows.map(r => calcRow(r).totalOmzet);
        const dataModal = rows.map(r => calcRow(r).totalModal);

        if (!profitChart) {
            profitChart = new Chart(canvas.getContext('2d'), {
                type: 'line',
                data: {
                    labels,
                    datasets: [
                        {
                            label: 'Laba Bersih',
                            data: dataLaba,
                            borderColor: '#10b981',
                            borderWidth: 3,
                            tension: 0.42,
                            cubicInterpolationMode: 'monotone',
                            fill: true,
                            backgroundColor: (context) => {
                                const { ctx, chartArea } = context.chart;
                                return makeGradient(ctx, chartArea, '16, 185, 129');
                            },
                            pointBackgroundColor: '#10b981',
                            pointBorderColor: '#0f172a',
                            pointBorderWidth: 2,
                            pointRadius: 4,
                            pointHoverRadius: 7,
                        },
                        {
                            label: 'Total Omzet',
                            data: dataOmzet,
                            borderColor: '#3b82f6',
                            borderWidth: 2.5,
                            tension: 0.42,
                            cubicInterpolationMode: 'monotone',
                            fill: true,
                            backgroundColor: (context) => {
                                const { ctx, chartArea } = context.chart;
                                return makeGradient(ctx, chartArea, '59, 130, 246');
                            },
                            pointBackgroundColor: '#3b82f6',
                            pointBorderColor: '#0f172a',
                            pointBorderWidth: 2,
                            pointRadius: 3.5,
                            pointHoverRadius: 6,
                        },
                        {
                            label: 'Total Modal (HPP)',
                            data: dataModal,
                            borderColor: '#94a3b8',
                            borderWidth: 2,
                            borderDash: [5, 5],
                            tension: 0.42,
                            cubicInterpolationMode: 'monotone',
                            fill: true,
                            backgroundColor: (context) => {
                                const { ctx, chartArea } = context.chart;
                                return makeGradient(ctx, chartArea, '148, 163, 184');
                            },
                            pointBackgroundColor: '#94a3b8',
                            pointRadius: 2.5,
                            pointHoverRadius: 5,
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: {
                        mode: 'index',
                        intersect: false
                    },
                    animation: {
                        duration: 950,
                        easing: 'easeOutQuart'
                    },
                    transitions: {
                        active: {
                            animation: { duration: 300 }
                        }
                    },
                    plugins: {
                        legend: {
                            position: 'top',
                            align: 'end',
                            labels: {
                                color: '#cbd5e1',
                                usePointStyle: true,
                                pointStyle: 'circle',
                                padding: 16,
                                font: { size: 12, weight: '600' }
                            }
                        },
                        tooltip: {
                            backgroundColor: 'rgba(15, 23, 42, 0.95)',
                            titleColor: '#f8fafc',
                            bodyColor: '#e2e8f0',
                            borderColor: 'rgba(148, 163, 184, 0.3)',
                            borderWidth: 1,
                            padding: 12,
                            cornerRadius: 10,
                            callbacks: {
                                title: (items) => {
                                    const idx = items[0]?.dataIndex ?? 0;
                                    return rows[idx] ? rows[idx].nama : '';
                                },
                                label: (ctx) => {
                                    return ` ${ctx.dataset.label}: ${fmtRp(ctx.parsed.y)}`;
                                },
                                afterBody: (items) => {
                                    const idx = items[0]?.dataIndex ?? 0;
                                    if (!rows[idx]) return [];
                                    const c = calcRow(rows[idx]);
                                    return [` Margin: ${c.margin.toFixed(1)}% (${c.qty} unit)`];
                                }
                            }
                        }
                    },
                    scales: {
                        x: {
                            grid: { color: 'rgba(148, 163, 184, 0.08)' },
                            ticks: { color: '#94a3b8', font: { size: 11 } }
                        },
                        y: {
                            beginAtZero: true,
                            grid: { color: 'rgba(148, 163, 184, 0.1)' },
                            ticks: {
                                color: '#94a3b8',
                                font: { size: 11 },
                                callback: (v) => fmtRp(v)
                            }
                        }
                    }
                }
            });

            // Trigger smooth fade-in container
            requestAnimationFrame(() => {
                document.getElementById('paChartWrap')?.classList.add('pa-ready');
            });
        } else {
            profitChart.data.labels = labels;
            profitChart.data.datasets[0].data = dataLaba;
            profitChart.data.datasets[1].data = dataOmzet;
            profitChart.data.datasets[2].data = dataModal;
            profitChart.update(animateSoft ? 'default' : 'none');
        }
    }

    function updateSummaryAndFooter() {
        let sumQty = 0, sumModal = 0, sumOmzet = 0, sumLaba = 0;
        rows.forEach(r => {
            const c = calcRow(r);
            sumQty += c.qty;
            sumModal += c.totalModal;
            sumOmzet += c.totalOmzet;
            sumLaba += c.labaBersih;
        });
        const avgMargin = sumOmzet > 0 ? (sumLaba / sumOmzet) * 100 : 0;

        document.getElementById('paKpiModal').textContent = fmtRp(sumModal);
        document.getElementById('paKpiQty').textContent = `${sumQty.toLocaleString('id-ID')} unit terjual`;
        document.getElementById('paKpiOmzet').textContent = fmtRp(sumOmzet);

        const kpiLabaEl = document.getElementById('paKpiLaba');
        kpiLabaEl.textContent = fmtRp(sumLaba);
        kpiLabaEl.style.color = sumLaba < 0 ? '#f87171' : '#34d399';

        document.getElementById('paKpiMargin').textContent = `${avgMargin.toFixed(1)}%`;

        document.getElementById('paFootQty').textContent = sumQty.toLocaleString('id-ID');
        document.getElementById('paFootModal').textContent = fmtRp(sumModal);
        document.getElementById('paFootOmzet').textContent = fmtRp(sumOmzet);

        const footLabaEl = document.getElementById('paFootLaba');
        footLabaEl.textContent = fmtRp(sumLaba);
        footLabaEl.style.color = sumLaba < 0 ? '#f87171' : '#34d399';

        document.getElementById('paFootMargin').textContent = `${avgMargin.toFixed(1)}%`;
    }

    function renderTable() {
        const tbody = document.getElementById('paTableBody');
        if (!tbody) return;

        if (rows.length === 0) {
            tbody.innerHTML = '<tr><td colspan="9" class="text-center py-4 text-secondary">Belum ada produk. Tambahkan produk di form di atas untuk memulai simulasi.</td></tr>';
            updateSummaryAndFooter();
            initOrUpdateChart(true);
            return;
        }

        tbody.innerHTML = '';
        rows.forEach((r, idx) => {
            const c = calcRow(r);
            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td>
                    <input type="text" class="form-control pa-inline-input fw-semibold" data-idx="${idx}" data-field="nama" value="${String(r.nama).replace(/"/g, '&quot;')}">
                </td>
                <td class="text-center">
                    <input type="number" min="0" step="1" class="form-control pa-inline-input pa-inline-qty mx-auto" data-idx="${idx}" data-field="qty" value="${r.qty}">
                </td>
                <td>
                    <input type="number" min="0" step="100" class="form-control pa-inline-input pa-inline-num" data-idx="${idx}" data-field="hpp" value="${r.hpp}">
                </td>
                <td>
                    <input type="number" min="0" step="100" class="form-control pa-inline-input pa-inline-num" data-idx="${idx}" data-field="harga_jual" value="${r.harga_jual}">
                </td>
                <td class="text-end font-monospace text-light" data-cell="modal-${idx}">${fmtRp(c.totalModal)}</td>
                <td class="text-end font-monospace fw-semibold" style="color: #60a5fa;" data-cell="omzet-${idx}">${fmtRp(c.totalOmzet)}</td>
                <td class="text-end font-monospace fw-bold" style="color: ${c.labaBersih < 0 ? '#f87171' : '#34d399'};" data-cell="laba-${idx}">${fmtRp(c.labaBersih)}</td>
                <td class="text-end font-monospace" data-cell="margin-${idx}">
                    <span class="badge ${c.margin >= 20 ? 'bg-success bg-opacity-25 text-success border border-success border-opacity-50' : (c.margin < 0 ? 'bg-danger bg-opacity-25 text-danger' : 'bg-info bg-opacity-25 text-info')}">
                        ${c.margin.toFixed(1)}%
                    </span>
                </td>
                <td class="text-center">
                    <button type="button" class="btn btn-outline-danger btn-sm rounded-pill px-2 py-0" data-del="${idx}" title="Hapus baris">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </td>
            `;
            tbody.appendChild(tr);
        });

        updateSummaryAndFooter();
        initOrUpdateChart(true);
    }

    // Inline edit handler (update calculated cells + KPI + chart without losing focus)
    document.getElementById('paTableBody')?.addEventListener('input', function(e) {
        const target = e.target;
        const idx = target.getAttribute('data-idx');
        const field = target.getAttribute('data-field');
        if (idx === null || !field || !rows[idx]) return;

        if (field === 'nama') {
            rows[idx].nama = target.value;
        } else {
            rows[idx][field] = Math.max(0, parseFloat(target.value) || 0);
        }

        const c = calcRow(rows[idx]);
        const modalCell  = document.querySelector(`[data-cell="modal-${idx}"]`);
        const omzetCell  = document.querySelector(`[data-cell="omzet-${idx}"]`);
        const labaCell   = document.querySelector(`[data-cell="laba-${idx}"]`);
        const marginCell = document.querySelector(`[data-cell="margin-${idx}"]`);

        if (modalCell) modalCell.textContent = fmtRp(c.totalModal);
        if (omzetCell) omzetCell.textContent = fmtRp(c.totalOmzet);
        if (labaCell) {
            labaCell.textContent = fmtRp(c.labaBersih);
            labaCell.style.color = c.labaBersih < 0 ? '#f87171' : '#34d399';
        }
        if (marginCell) {
            const cls = c.margin >= 20 ? 'bg-success bg-opacity-25 text-success border border-success border-opacity-50' : (c.margin < 0 ? 'bg-danger bg-opacity-25 text-danger' : 'bg-info bg-opacity-25 text-info');
            marginCell.innerHTML = `<span class="badge ${cls}">${c.margin.toFixed(1)}%</span>`;
        }

        updateSummaryAndFooter();
        initOrUpdateChart(true);
    });

    // Delete row handler
    document.getElementById('paTableBody')?.addEventListener('click', function(e) {
        const btn = e.target.closest('[data-del]');
        if (!btn) return;
        const idx = parseInt(btn.getAttribute('data-del'), 10);
        if (!isNaN(idx) && rows[idx]) {
            rows.splice(idx, 1);
            renderTable();
        }
    });

    // Add product form handler
    document.getElementById('paAddForm')?.addEventListener('submit', function(e) {
        e.preventDefault();
        const nama = document.getElementById('paNewNama').value.trim();
        const qty  = Math.max(0, parseInt(document.getElementById('paNewQty').value, 10) || 0);
        const hpp  = Math.max(0, parseFloat(document.getElementById('paNewHpp').value) || 0);
        const hj   = Math.max(0, parseFloat(document.getElementById('paNewHarga').value) || 0);

        if (!nama) return;
        rows.unshift({ id: Date.now(), nama, qty, hpp, harga_jual: hj });
        document.getElementById('paNewNama').value = '';
        renderTable();
    });

    // Reset to server data
    document.getElementById('paBtnReset')?.addEventListener('click', function() {
        rows = JSON.parse(JSON.stringify(initialServerRows));
        renderTable();
    });

    renderTable();
})();
</script>
