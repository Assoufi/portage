// resources/js/dashboard.js
// Graphiques du tableau de bord (Chart.js). Chargé uniquement sur /dashboard.
import Chart from 'chart.js/auto';

const palette = {
    facture: '#4f46e5',
    factureFill: 'rgba(79, 70, 229, 0.12)',
    encaisse: '#0d9488',
    encaisseFill: 'rgba(13, 148, 136, 0.12)',
    clients: ['#4f46e5', '#0d9488', '#f59e0b', '#ec4899', '#8b5cf6', '#94a3b8'],
    fournisseurs: '#2563eb',
    grid: 'rgba(148, 163, 184, 0.2)',
    text: '#475569',
};

const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const formatMAD = (value) =>
    new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 0 }).format(value) + ' MAD';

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
            const label = context.dataset.label ? `${context.dataset.label} : ` : '';
            return `${label}${formatMAD(context.parsed.y ?? context.parsed.x ?? context.parsed)}`;
        },
    },
};

const data = readData('dashboard-chart-data');

if (data) {
    Chart.defaults.font.family = "'Figtree', ui-sans-serif, system-ui, sans-serif";
    Chart.defaults.color = palette.text;

    const evolutionCanvas = document.getElementById('chart-evolution');
    if (evolutionCanvas && hasData([...data.evolution.facture, ...data.evolution.encaisse])) {
        new Chart(evolutionCanvas, {
            type: 'line',
            data: {
                labels: data.evolution.labels,
                datasets: [
                    {
                        label: 'CA facturé',
                        data: data.evolution.facture,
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
                        borderColor: palette.encaisse,
                        backgroundColor: palette.encaisseFill,
                        fill: true,
                        tension: 0.35,
                        borderWidth: 2,
                        pointRadius: 3,
                        pointHoverRadius: 5,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: reduceMotion ? false : { duration: 600 },
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8 } },
                    tooltip: baseTooltip,
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: { color: palette.grid },
                        ticks: { callback: (value) => new Intl.NumberFormat('fr-FR', { notation: 'compact' }).format(value) },
                    },
                    x: { grid: { display: false } },
                },
            },
        });
    }

    const clientsCanvas = document.getElementById('chart-clients');
    if (clientsCanvas && hasData(data.clients.values)) {
        new Chart(clientsCanvas, {
            type: 'doughnut',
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
                cutout: '62%',
                plugins: {
                    legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8, padding: 12 } },
                    tooltip: {
                        callbacks: {
                            label: (context) => `${context.label} : ${formatMAD(context.parsed)}`,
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
