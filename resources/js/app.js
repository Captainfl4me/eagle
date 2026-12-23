const prefersDark = window.matchMedia('(prefers-color-scheme: dark)');
const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
const charts = [];
let ChartConstructor;

function cssVar(name, fallback) {
    return getComputedStyle(document.documentElement).getPropertyValue(name).trim() || fallback;
}

function themeColors() {
    return {
        text: cssVar('--theme-text', '#0E2742'),
        muted: cssVar('--theme-muted', '#5B6270'),
        surface: cssVar('--theme-surface', '#ffffff'),
        line: cssVar('--theme-line', '#d1d5db'),
        primary: cssVar('--theme-primary', '#036B9A'),
        spent: cssVar('--theme-chart-spent', '#C2410C'),
        danger: cssVar('--theme-danger', '#B91C1C'),
    };
}

function jsonAttr(element, name) {
    try {
        return JSON.parse(element.getAttribute(name));
    } catch {
        return null;
    }
}

function currencyFormatter() {
    return new Intl.NumberFormat(document.documentElement.dataset.locale || 'en', {
        style: 'currency',
        currency: document.documentElement.dataset.currency || 'USD',
    });
}

async function renderCharts() {
    const envelopeCanvas = document.getElementById('envelope-chart');
    const cashflowCanvas = document.getElementById('cashflow-chart');
    if (!envelopeCanvas && !cashflowCanvas) {
        return;
    }

    ChartConstructor ??= (await import('chart.js/auto')).default;

    for (const chart of charts) {
        chart.destroy();
    }
    charts.length = 0;

    const colors = themeColors();
    const currency = currencyFormatter();
    ChartConstructor.defaults.font.family = getComputedStyle(document.documentElement).getPropertyValue('--font-sans');
    ChartConstructor.defaults.color = colors.muted;

    const animation = prefersReducedMotion.matches ? false : undefined;
    const tooltip = {
        callbacks: {
            label(context) {
                const value = context.parsed.x ?? context.parsed.y;
                return ` ${context.dataset.label ? context.dataset.label + ': ' : ''}${currency.format(value)}`;
            },
        },
    };

    if (envelopeCanvas) {
        const labels = jsonAttr(envelopeCanvas, 'data-labels') ?? [];
        const values = jsonAttr(envelopeCanvas, 'data-values') ?? [];
        charts.push(new ChartConstructor(envelopeCanvas, {
            type: 'bar',
            data: {
                labels,
                datasets: [{
                    label: envelopeCanvas.dataset.datasetLabel || 'Envelope balance',
                    data: values,
                    backgroundColor: values.map((value) => value < 0 ? colors.danger : colors.primary),
                    borderRadius: 4,
                    maxBarThickness: 28,
                }],
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                animation,
                plugins: { legend: { display: false }, tooltip },
                scales: {
                    x: {
                        ticks: { color: colors.muted, callback: (value) => currency.format(value) },
                        grid: { color: colors.line },
                    },
                    y: {
                        ticks: { color: colors.text },
                        grid: { display: false },
                    },
                },
            },
        }));
    }

    if (cashflowCanvas) {
        const labels = jsonAttr(cashflowCanvas, 'data-labels') ?? [];
        const budgeted = jsonAttr(cashflowCanvas, 'data-budgeted') ?? [];
        const realized = jsonAttr(cashflowCanvas, 'data-realized') ?? [];
        charts.push(new ChartConstructor(cashflowCanvas, {
            type: 'bar',
            data: {
                labels,
                datasets: [
                    {
                        label: cashflowCanvas.dataset.labelBudgeted || 'Budgeted',
                        data: budgeted,
                        backgroundColor: colors.primary,
                        borderRadius: 4,
                        maxBarThickness: 28,
                    },
                    {
                        label: cashflowCanvas.dataset.labelSpent || 'Spent (net)',
                        data: realized,
                        backgroundColor: colors.spent,
                        borderRadius: 4,
                        maxBarThickness: 28,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation,
                plugins: {
                    legend: { labels: { color: colors.text, usePointStyle: true, boxWidth: 8 } },
                    tooltip,
                },
                scales: {
                    x: {
                        ticks: { color: colors.muted },
                        grid: { display: false },
                    },
                    y: {
                        ticks: { color: colors.muted, callback: (value) => currency.format(value) },
                        grid: { color: colors.line },
                    },
                },
            },
        }));
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', renderCharts);
} else {
    renderCharts();
}

prefersDark.addEventListener('change', renderCharts);
