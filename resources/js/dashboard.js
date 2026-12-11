// resources/js/dashboard.js
// Graphiques et interactions du tableau de bord (Chart.js). Chargé uniquement sur /dashboard.
import Chart from 'chart.js/auto';

const palette = {
    facture: '#4f46e5',
    factureFill: 'rgba(79, 70, 229, 0.12)',
    encaisse: '#0d9488',
    encaisseFill: 'rgba(13, 148, 136, 0.12)',
    reparti: '#d97706',
    clients: ['#4f46e5', '#0d9488', '#f59e0b', '#ec4899', '#8b5cf6', '#94a3b8'],
    fournisseurs: '#2563eb',
    grid: 'rgba(148, 163, 184, 0.2)',
    text: '#475569',
};

const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const formatMAD = (value) =>
    new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 0 }).format(value) + ' MAD';

const formatNombre = (value) =>
    new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 0 }).format(value);

const readData = (id) => {
    const element = document.getElementById(id);
    if (!element) {
        return null;
    }

    try {
        return JSON.parse(element.textContent);
    } catch (error) {
        console.error('Données de graphique invalides', error);
        return null;
    }
};

const hasData = (values) => Array.isArray(values) && values.some((value) => Number(value) > 0);

const baseTooltip = {
    callbacks: {
        label: (context) => {
            const value = context.parsed.y ?? context.parsed.x ?? context.parsed;

            if (context.dataset.label === 'Nombre de factures') {
                return `Nombre de factures : ${formatNombre(value)}`;
            }

            const label = context.dataset.label ? `${context.dataset.label} : ` : '';

            return `${label}${formatMAD(value)}`;
        },
    },
};

const centerConcentrationPlugin = {
    id: 'centerConcentration',
    afterDraw(chart) {
        const value = chart.config.options?.plugins?.centerConcentration?.value;
        if (value === undefined || value === null) {
            return;
        }

        const { ctx, chartArea } = chart;
        if (!chartArea) {
            return;
        }

        const centerX = (chartArea.left + chartArea.right) / 2;
        const centerY = (chartArea.top + chartArea.bottom) / 2;

        ctx.save();
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';

        ctx.font = "700 20px 'Figtree', ui-sans-serif, system-ui, sans-serif";
        ctx.fillStyle = '#111827';
        ctx.fillText(`${new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 1 }).format(value)}%`, centerX, centerY - 8);

        ctx.font = "500 11px 'Figtree', ui-sans-serif, system-ui, sans-serif";
        ctx.fillStyle = '#6b7280';
        ctx.fillText('Top 3 clients', centerX, centerY + 12);
        ctx.restore();
    },
};

const data = readData('dashboard-chart-data');

if (data) {
    Chart.defaults.font.family = "'Figtree', ui-sans-serif, system-ui, sans-serif";
    Chart.defaults.color = palette.text;

    const evolutionCanvas = document.getElementById('chart-evolution');
    if (
        evolutionCanvas &&
        hasData([
            ...(data.evolution.facture || []),
            ...(data.evolution.encaisse || []),
            ...(data.evolution.reparti || []),
            ...(data.evolution.nombre_factures || []),
        ])
    ) {
        const evolutionChart = new Chart(evolutionCanvas, {
            type: 'line',
            data: {
                labels: data.evolution.labels,
                datasets: [
                    {
                        label: 'CA facturé net',
                        data: data.evolution.facture,
                        yAxisID: 'y',
                        borderColor: palette.facture,
                        backgroundColor: palette.factureFill,
                        fill: true,
                        tension: 0.35,
                        borderWidth: 2,
                        pointRadius: 3,
                        pointHoverRadius: 5,
                    },
                    {
                        label: 'CA encaissé',
                        data: data.evolution.encaisse,
                        yAxisID: 'y',
                        borderColor: palette.encaisse,
                        backgroundColor: palette.encaisseFill,
                        fill: true,
                        tension: 0.35,
                        borderWidth: 2,
                        pointRadius: 3,
                        pointHoverRadius: 5,
                    },
                    {
                        label: 'Réparti consultants',
                        data: data.evolution.reparti || [],
                        yAxisID: 'y',
                        borderColor: palette.reparti,
                        backgroundColor: 'transparent',
                        borderDash: [5, 4],
                        fill: false,
                        tension: 0.35,
                        borderWidth: 2,
                        pointRadius: 2.5,
                        pointHoverRadius: 5,
                    },
                    {
                        type: 'bar',
                        label: 'Nombre de factures',
                        data: data.evolution.nombre_factures,
                        yAxisID: 'y1',
                        backgroundColor: 'rgba(99, 102, 241, 0.35)',
                        borderColor: 'rgba(79, 70, 229, 0.7)',
                        borderWidth: 1,
                        borderRadius: 6,
                        maxBarThickness: 32,
                        hidden: true,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: reduceMotion ? false : { duration: 500 },
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8 } },
                    tooltip: baseTooltip,
                },
                scales: {
                    y: {
                        display: true,
                        beginAtZero: true,
                        grid: { color: palette.grid },
                        ticks: { callback: (value) => new Intl.NumberFormat('fr-FR', { notation: 'compact' }).format(value) },
                    },
                    y1: {
                        display: false,
                        beginAtZero: true,
                        grid: { color: palette.grid },
                        ticks: {
                            precision: 0,
                            callback: (value) => formatNombre(value),
                        },
                    },
                    x: { grid: { display: false } },
                },
            },
        });

        const modeButtons = document.querySelectorAll('[data-evolution-mode]');
        modeButtons.forEach((button) => {
            button.addEventListener('click', () => {
                const mode = button.dataset.evolutionMode;
                const isVolume = mode === 'volume';

                evolutionChart.setDatasetVisibility(0, !isVolume);
                evolutionChart.setDatasetVisibility(1, !isVolume);
                evolutionChart.setDatasetVisibility(2, !isVolume);
                evolutionChart.setDatasetVisibility(3, isVolume);

                evolutionChart.options.scales.y.display = !isVolume;
                evolutionChart.options.scales.y1.display = isVolume;
                evolutionChart.update();

                modeButtons.forEach((btn) => {
                    const active = btn.dataset.evolutionMode === mode;
                    btn.setAttribute('aria-pressed', active ? 'true' : 'false');
                    btn.className = active
                        ? 'rounded-md bg-indigo-600 px-2.5 py-1 text-xs font-medium text-white shadow-sm transition'
                        : 'rounded-md px-2.5 py-1 text-xs font-medium text-gray-600 hover:bg-gray-100 transition';
                });
            });
        });
    }

    const clientsCanvas = document.getElementById('chart-clients');
    if (clientsCanvas && hasData(data.clients.values)) {
        const totalClients = data.clients.values.reduce((sum, val) => sum + Number(val || 0), 0);

        new Chart(clientsCanvas, {
            type: 'doughnut',
            plugins: [centerConcentrationPlugin],
            data: {
                labels: data.clients.labels,
                datasets: [
                    {
                        data: data.clients.values,
                        backgroundColor: palette.clients,
                        borderColor: '#ffffff',
                        borderWidth: 2,
                        hoverOffset: 6,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: reduceMotion ? false : { duration: 600 },
                cutout: '68%',
                plugins: {
                    legend: { display: false },
                    centerConcentration: { value: data.clients.concentration_top3 ?? 0 },
                    tooltip: {
                        callbacks: {
                            label: (context) => {
                                const val = Number(context.parsed || 0);
                                const pct = totalClients > 0 ? ((val / totalClients) * 100).toFixed(1) : '0.0';
                                return `${context.label} : ${formatMAD(val)} (${pct.replace('.', ',')}%)`;
                            },
                        },
                    },
                },
            },
        });
    }

    const fournisseursCanvas = document.getElementById('chart-fournisseurs');
    if (fournisseursCanvas && hasData(data.fournisseurs.values)) {
        new Chart(fournisseursCanvas, {
            type: 'bar',
            data: {
                labels: data.fournisseurs.labels,
                datasets: [
                    {
                        label: 'CA facturé',
                        data: data.fournisseurs.values,
                        backgroundColor: palette.fournisseurs,
                        borderRadius: 6,
                        maxBarThickness: 26,
                    },
                ],
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                animation: reduceMotion ? false : { duration: 600 },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: (context) => formatMAD(context.parsed.x),
                        },
                    },
                },
                scales: {
                    x: {
                        beginAtZero: true,
                        grid: { color: palette.grid },
                        ticks: { callback: (value) => new Intl.NumberFormat('fr-FR', { notation: 'compact' }).format(value) },
                    },
                    y: { grid: { display: false } },
                },
            },
        });
    }
}

const csvButton = document.getElementById('dashboard-export-csv');
if (csvButton && data?.evolution?.labels) {
    csvButton.addEventListener('click', () => {
        const rows = [['Période', 'CA facturé net (MAD)', 'CA encaissé (MAD)', 'Réparti consultants (MAD)', 'Nb factures']];
        data.evolution.labels.forEach((label, index) => {
            rows.push([
                label,
                data.evolution.facture[index] ?? 0,
                data.evolution.encaisse[index] ?? 0,
                data.evolution.reparti?.[index] ?? 0,
                data.evolution.nombre_factures[index] ?? 0,
            ]);
        });

        const csv = '\uFEFF' + rows.map((row) => row.join(';')).join('\n');
        const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = `dashboard-portage-${new Date().toISOString().slice(0, 10)}.csv`;
        link.click();
        URL.revokeObjectURL(url);
    });
}
