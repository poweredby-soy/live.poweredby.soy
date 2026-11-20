import { Chart, BarController, BarElement, LinearScale, CategoryScale, Tooltip, Legend } from 'chart.js';

Chart.register(BarController, BarElement, LinearScale, CategoryScale, Tooltip, Legend);

const canvas = document.getElementById('history-chart');
const toggle = document.querySelector('[data-metric-toggle]');

if (canvas) {
    const data = JSON.parse(canvas.dataset.chart);
    // Optional per-design theming via data attributes on the canvas.
    const colors = canvas.dataset.colors ? JSON.parse(canvas.dataset.colors) : null;
    Chart.defaults.color = canvas.dataset.textColor ?? '#57534e';
    Chart.defaults.borderColor = canvas.dataset.gridColor ?? 'rgba(0,0,0,0.08)';
    if (canvas.dataset.font) Chart.defaults.font.family = canvas.dataset.font;

    const datasetsFor = (metric) => data.datasets.map((d, i) => ({
        label: d.label,
        data: d[metric],
        backgroundColor: colors ? colors[i % colors.length] : d.color,
        borderRadius: 2,
    }));

    const chart = new Chart(canvas, {
        type: 'bar',
        data: { labels: data.labels, datasets: datasetsFor('peak') },
        options: {
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            scales: {
                x: { stacked: true, grid: { display: false } },
                y: { stacked: true, beginAtZero: true, ticks: { precision: 0 } },
            },
            plugins: {
                legend: { position: 'bottom' },
                tooltip: {
                    filter: (item) => item.raw !== null,
                    callbacks: {
                        footer: (items) => `Total: ${items.reduce((sum, i) => sum + (i.raw ?? 0), 0).toLocaleString()}`,
                    },
                },
            },
        },
    });

    const setMetric = (metric) => {
        chart.data.datasets = datasetsFor(metric);
        chart.update();
        toggle?.querySelectorAll('button').forEach((b) => {
            const active = b.dataset.metric === metric;
            b.classList.toggle('bg-stone-900', active);
            b.classList.toggle('text-white', active);
        });
    };

    toggle?.addEventListener('click', (e) => {
        const metric = e.target.closest('button')?.dataset.metric;
        if (metric) setMetric(metric);
    });

    setMetric(canvas.dataset.metric ?? 'views');
}
