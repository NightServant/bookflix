/**
 * Chart.js for the admin chart cards only: imported on demand by admin-chart.js. Only the parts a line or a bar chart uses are registered.
 * Series take the token colours in order (accent, subtle ink, success, muted ink), or the one a dataset names with `tone`; the brand red is
 * never a series colour. A dataset with `stack` is stacked with the others of that stack. Counts are whole numbers, so the axis is too.
 */
import {
    BarController,
    BarElement,
    CategoryScale,
    Chart,
    Legend,
    LinearScale,
    LineController,
    LineElement,
    PointElement,
    Tooltip,
} from 'chart.js';

Chart.register(BarController, BarElement, LineController, LineElement, PointElement, LinearScale, CategoryScale, Tooltip, Legend);

const token = (name, fallback) => getComputedStyle(document.documentElement).getPropertyValue(name).trim() || fallback;

const TONES = {
    accent: ['--color-accent-electric', '#4061e7'],
    subtle: ['--color-ink-subtle', '#b3b3b3'],
    success: ['--color-success', '#46d369'],
    muted: ['--color-ink-muted', '#808080'],
};

const ORDER = ['accent', 'subtle', 'success', 'muted'];

// Chart.js calls a tick callback with the chart's scale as `this`.
function shortLabel(value) {
    const label = String(this.getLabelForValue(value));

    return label.length > 18 ? `${label.slice(0, 17)}…` : label;
}

export function drawAdminChart(canvas, { type, labels, datasets }) {
    const grid = token('--color-hairline', '#414141');
    const muted = token('--color-ink-subtle', '#b3b3b3');
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const stacked = datasets.some((dataset) => dataset.stack);
    const line = type === 'line';

    return new Chart(canvas, {
        type: line ? 'line' : 'bar',
        data: {
            labels,
            datasets: datasets.map((dataset, index) => {
                const colour = token(...TONES[dataset.tone ?? ORDER[index % ORDER.length]]);

                return {
                    label: dataset.label,
                    data: dataset.data,
                    stack: dataset.stack,
                    borderColor: colour,
                    backgroundColor: colour,
                    borderWidth: line ? 2 : 0,
                    borderRadius: line ? 0 : 2,
                    pointRadius: 0,
                    pointHoverRadius: 4,
                    tension: 0,
                    maxBarThickness: 18,
                };
            }),
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: reduced ? false : { duration: 250 },
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: {
                    display: datasets.length > 1,
                    position: 'bottom',
                    labels: { color: muted, boxWidth: 10, boxHeight: 10 },
                },
                tooltip: { displayColors: datasets.length > 1 },
            },
            scales: {
                // A long name (a staff pick's) is shortened along the axis; its tooltip and the card's table keep it whole.
                x: { stacked, grid: { display: false }, border: { color: grid }, ticks: { color: muted, maxRotation: 0, autoSkip: true, maxTicksLimit: 6, callback: shortLabel } },
                y: { stacked, beginAtZero: true, grid: { color: grid }, border: { display: false }, ticks: { color: muted, precision: 0, maxTicksLimit: 5 } },
            },
        },
    });
}
