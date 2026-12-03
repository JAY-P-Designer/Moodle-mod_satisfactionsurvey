// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Theme-aware wrapper around the embedded Chart.js build.
 *
 * @module     mod_satisfactionsurvey/charts
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define(['mod_satisfactionsurvey/local/chartjs/chart'], function(ChartJS) {
    'use strict';

    const Chart = ChartJS.Chart || ChartJS;

    /** @type {String[]} Accessible categorical palette. */
    const PALETTE = [
        '#0f6cbf', '#e8ab3f', '#357a32', '#ca3120', '#8e5fa8',
        '#00838f', '#b55d0a', '#5b6770', '#c2185b', '#33691e',
    ];

    /**
     * Whether the chart is actually rendered inside a dark Moodle surface.
     *
     * The operating-system colour preference cannot be used here: a browser
     * may prefer dark controls while Moodle is still rendering a light page.
     * That mismatch previously produced almost-white legends and axis labels
     * on white chart cards. Explicit Moodle/Bootstrap theme state is the
     * authoritative source instead.
     *
     * @param {HTMLElement|null} element Chart canvas or another page element.
     * @returns {Boolean}
     */
    const isDark = (element) => {
        const scopedTheme = element?.closest('[data-bs-theme]')?.getAttribute('data-bs-theme');
        if (scopedTheme) {
            return scopedTheme === 'dark';
        }

        const documentTheme = document.documentElement.getAttribute('data-bs-theme')
            || document.body.getAttribute('data-bs-theme');
        if (documentTheme) {
            return documentTheme === 'dark';
        }

        return document.body.classList.contains('theme-dark')
            || document.body.classList.contains('dark-mode');
    };

    /**
     * Colours for N data points.
     *
     * @param {Number} count Number of points.
     * @param {Number} alpha Fill alpha.
     * @returns {String[]}
     */
    const colors = (count, alpha) => Array.from({length: count}, (unused, index) => {
        const hex = PALETTE[index % PALETTE.length];
        if (alpha === undefined) {
            return hex;
        }
        const r = parseInt(hex.slice(1, 3), 16);
        const g = parseInt(hex.slice(3, 5), 16);
        const b = parseInt(hex.slice(5, 7), 16);
        return 'rgba(' + r + ',' + g + ',' + b + ',' + alpha + ')';
    });

    /**
     * Create one chart on a canvas.
     *
     * Supported types: bar, horizontalBar, pie, line, radar, area (line +
     * fill), doughnut.
     *
     * @param {HTMLCanvasElement} canvas Target canvas.
     * @param {String} type Chart type (incl. the virtual "area" type).
     * @param {String[]} labels Axis/category labels.
     * @param {Array<{label: String, values: Number[], backgroundColors?: String[],
     *     borderColors?: String[]}>} datasets Series.
     * @returns {Object} The Chart.js instance.
     */
    const create = (canvas, type, labels, datasets) => {
        const isArea = type === 'area';
        const isHorizontal = type === 'horizontalBar';
        const realtype = isArea ? 'line' : (isHorizontal ? 'bar' : type);
        const circular = realtype === 'pie' || realtype === 'doughnut'
            || realtype === 'radar' || realtype === 'polarArea';
        const dark = isDark(canvas);
        const grid = dark ? 'rgba(255,255,255,.22)' : 'rgba(15,23,42,.13)';
        const text = dark ? '#f8fafc' : '#1f2937';

        const data = {
            labels: labels,
            datasets: datasets.map((series, index) => ({
                label: series.label,
                data: series.values,
                backgroundColor: series.backgroundColors || series.backgroundColor || (circular
                    ? colors(series.values.length, 0.75)
                    : colors(datasets.length, isArea ? 0.25 : 0.75)[index]),
                borderColor: series.borderColors || series.borderColor || (circular
                    ? colors(series.values.length)
                    : colors(datasets.length)[index]),
                borderWidth: 2,
                fill: isArea,
                tension: (realtype === 'line') ? 0.3 : 0,
            })),
        };

        return new Chart(canvas, {
            type: realtype,
            data: data,
            options: {
                responsive: true,
                maintainAspectRatio: false,
                indexAxis: isHorizontal ? 'y' : 'x',
                animation: {duration: 300},
                plugins: {
                    legend: {
                        labels: {
                            color: text,
                            font: {size: 12, weight: '600'},
                            padding: 16,
                            usePointStyle: false,
                        },
                    },
                },
                scales: circular ? {} : {
                    x: {
                        ticks: {color: text, font: {size: 11, weight: '500'}},
                        grid: {color: grid},
                        border: {color: grid},
                        beginAtZero: isHorizontal,
                    },
                    y: {
                        ticks: {color: text, font: {size: 11, weight: '500'}},
                        grid: {color: grid},
                        border: {color: grid},
                        beginAtZero: !isHorizontal,
                    },
                },
            },
        });
    };

    /**
     * PNG snapshot of a chart (for the PDF export).
     *
     * @param {Object} chart Chart.js instance.
     * @returns {String} data: URL.
     */
    const toPng = (chart) => chart.toBase64Image('image/png', 1);

    return {create, toPng, isDark};
});
