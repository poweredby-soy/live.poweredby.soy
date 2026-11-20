import { Chart, LineController, LineElement, PointElement, LinearScale, CategoryScale, Tooltip, Legend } from 'chart.js';

Chart.register(LineController, LineElement, PointElement, LinearScale, CategoryScale, Tooltip, Legend);

const canvas = document.getElementById('history-chart');
const toggle = document.querySelector('[data-metric-toggle]');

if (canvas) {
    const data = JSON.parse(canvas.dataset.chart);
    const datasetsFor = (metric) => data.datasets.map((d) => ({
        label: d.label,
        data: d[metric],
        borderColor: d.color,
        backgroundColor: d.color,
        tension: 0.3,
        spanGaps: false,
        pointRadius: 3,
    }));

    const chart = new Chart(canvas, {
        type: 'line',
        data: { labels: data.labels, datasets: datasetsFor('peak') },
        options: {
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            scales: { y: { beginAtZero: true, ticks: { precision: 0 } } },
            plugins: { legend: { position: 'bottom' } },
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

    setMetric('peak');
}
