import { Chart, BarController, BarElement, LinearScale, CategoryScale, Tooltip, Legend } from 'chart.js';

Chart.register(BarController, BarElement, LinearScale, CategoryScale, Tooltip, Legend);

const canvas = document.getElementById('history-chart');

if (canvas) {
    const data = JSON.parse(canvas.dataset.chart);
    const wrapper = canvas.parentElement;
    const baseHeight = wrapper.offsetHeight;

    // Optional per-design theming via data attributes on the canvas.
    const colors = canvas.dataset.colors ? JSON.parse(canvas.dataset.colors) : null;
    Chart.defaults.color = canvas.dataset.textColor ?? '#57534e';
    Chart.defaults.borderColor = canvas.dataset.gridColor ?? 'rgba(0,0,0,0.08)';
    if (canvas.dataset.font) Chart.defaults.font.family = canvas.dataset.font;

    const state = { metric: canvas.dataset.metric ?? 'views', mode: canvas.dataset.mode ?? 'split' };
    const color = (d, i) => (colors ? colors[i % colors.length] : d.color);
    const compact = new Intl.NumberFormat(undefined, { notation: 'compact', maximumFractionDigits: 1 });
    let chart;

    // Writes each channel's name in the top-left of its row in split mode.
    const rowLabels = {
        id: 'rowLabels',
        afterDraw(c) {
            const { ctx, chartArea } = c;
            Object.values(c.scales).forEach((scale) => {
                const label = scale.options.rowLabel;
                if (!label) return;
                ctx.save();
                ctx.font = `600 11px ${Chart.defaults.font.family}`;
                ctx.fillStyle = scale.options.rowColor;
                ctx.textBaseline = 'top';
                ctx.fillText(label, chartArea.left + 6, scale.top + 2);
                ctx.restore();
            });
        },
    };

    // "split": one row per channel, each with its own y-scale, so small channels stay readable.
    // "stacked": one combined bar per day, height = total across channels.
    const config = () => {
        const split = state.mode === 'split';
        const datasets = data.datasets.map((d, i) => ({
            label: d.label,
            data: d[state.metric],
            backgroundColor: color(d, i),
            borderRadius: 2,
            yAxisID: split ? `y${i}` : 'y',
            // In split mode each channel has its own row, so don't reserve side-by-side slots.
            grouped: !split,
            barPercentage: split ? 0.7 : 0.9,
        }));

        const scales = { x: { stacked: !split, grid: { display: false } } };

        if (split) {
            // Chart.js stacks axes bottom-up; reverse so the first channel is on top.
            [...data.datasets].reverse().forEach((d) => {
                const i = data.datasets.indexOf(d);
                scales[`y${i}`] = {
                    type: 'linear',
                    stack: 'channels',
                    stackWeight: 1,
                    offset: true,
                    beginAtZero: true,
                    border: { display: false },
                    ticks: { maxTicksLimit: 3, precision: 0, callback: (v) => compact.format(v) },
                    rowLabel: d.label,
                    rowColor: color(d, i),
                };
            });
        } else {
            scales.y = { stacked: true, beginAtZero: true, ticks: { precision: 0, callback: (v) => compact.format(v) } };
        }

        return {
            type: 'bar',
            plugins: [rowLabels],
            data: { labels: data.labels, datasets },
            options: {
                maintainAspectRatio: false,
                animation: false,
                interaction: { mode: 'index', intersect: false },
                scales,
                plugins: {
                    legend: { display: !split, position: 'bottom' },
                    tooltip: {
                        filter: (item) => item.raw !== null,
                        callbacks: {
                            footer: (items) => `Total: ${items.reduce((sum, i) => sum + (i.raw ?? 0), 0).toLocaleString()}`,
                        },
                    },
                },
            },
        };
    };

    const render = () => {
        wrapper.style.height = state.mode === 'split'
            ? `${Math.max(baseHeight, data.datasets.length * 70 + 40)}px`
            : `${baseHeight}px`;
        chart?.destroy();
        chart = new Chart(canvas, config());

        document.querySelectorAll('[data-metric],[data-mode]').forEach((b) => {
            const active = b.dataset.metric ? b.dataset.metric === state.metric : b.dataset.mode === state.mode;
            b.classList.toggle('is-active', active);
        });
    };

    document.addEventListener('click', (e) => {
        const button = e.target.closest('[data-metric],[data-mode]');
        if (!button) return;
        if (button.dataset.metric) state.metric = button.dataset.metric;
        if (button.dataset.mode) state.mode = button.dataset.mode;
        render();
    });

    render();
}
