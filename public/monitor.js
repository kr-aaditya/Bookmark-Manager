(() => {
    const status = document.getElementById('sync');
    const count = document.querySelector('[data-count="members"]');
    const initial = count.textContent;
    let loading = false;
    async function refresh() {
        if (document.hidden || loading) return;
        loading = true;
        try {
            const response = await fetch('admin.php?monitor=1', {cache: 'no-store'});
            if (!response.ok) throw new Error();
            const data = await response.json();
            document.querySelectorAll('[data-count]').forEach(node => {
                node.textContent = data[node.dataset.count];
            });
            const peak = Math.max(1, ...data.days.map(day => day.count));
            document.querySelectorAll('.chart > div').forEach((column, index) => {
                const day = data.days[index];
                column.querySelector('strong').textContent = day.count;
                column.querySelector('span').style.height = (76 * day.count / peak) + 'px';
                column.querySelector('small').textContent = day.label;
            });
            status.textContent = 'Updated ' + data.updated + ' IST · Refreshes every 30 seconds';
            if (initial !== count.textContent) {
                document.getElementById('reloadAccounts').textContent = 'New accounts available · Refresh list';
            }
        } catch {
            status.textContent = 'Update failed. Reload to check your session.';
        } finally {
            loading = false;
        }
    }
    setInterval(refresh, 30000);
    document.addEventListener('visibilitychange', refresh);
})();
