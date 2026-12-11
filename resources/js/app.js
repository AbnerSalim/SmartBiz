
import './bootstrap';

import Chart from 'chart.js/auto';

document.addEventListener('DOMContentLoaded', () => {
    const canvas = document.getElementById('energyChart');

    if (!canvas) return;

    // Get actual database values from Blade.
    const labels = JSON.parse(canvas.dataset.labels || '[]');
    const values = JSON.parse(canvas.dataset.values || '[]');
    const isDay = canvas.dataset.period === 'day';

    new Chart(canvas, {
        type: isDay ? 'bar' : 'line',
        data: {
            labels: labels,
            datasets: [{
                label: isDay ? 'Daily total (kWh)' : 'Estimated kWh',
                data: values,
                borderColor: '#2563eb',
                backgroundColor: isDay ? 'rgba(37, 99, 235, 0.72)' : 'rgba(37, 99, 235, 0.1)',
                borderRadius: isDay ? 5 : 0,
                barPercentage: 0.45,
                categoryPercentage: 0.6,
                pointRadius: isDay ? 0 : 4,
                pointHoverRadius: 6,
                fill: !isDay,
                tension: 0.4
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: {
                title: {
                    display: isDay,
                    text: isDay ? 'Selected day total' : ''
                },
                legend: {
                    display: true
                }
            },
            scales: {
                y: {
                    beginAtZero: true
                }
            }
        }
    });
});
