/**
 * `adminChart`: the chart in an admin chart card (resources/views/components/admin/chart-card.blade.php). Chart.js arrives as its own chunk
 * (./admin-charts.js) the first time a card is drawn, so no other page downloads it. The card ships its labels and datasets once; the canvas is
 * hidden from assistive technology because the card's visually hidden table holds the same numbers.
 */
export default function adminChart(Alpine) {
    Alpine.data('adminChart', (config) => {
        let chart = null;

        return {
            async init() {
                const { drawAdminChart } = await import('./admin-charts.js');

                // The page may have moved on (wire:navigate) while the chunk loaded.
                if (!this.$el.isConnected || !this.$refs.canvas) {
                    return;
                }

                chart = drawAdminChart(this.$refs.canvas, config);
            },

            destroy() {
                chart?.destroy();
                chart = null;
            },
        };
    });
}
