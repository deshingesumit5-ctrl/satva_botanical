<script>
(function () {
    document.querySelectorAll('.supplier-products-picker').forEach(function (box) {
        if (box.dataset.init === '1') return;
        box.dataset.init = '1';

        const toggleBtn = box.querySelector('.supplier-products-toggle');
        const summarySpan = box.querySelector('.supplier-products-summary');
        const chipsWrap = box.querySelector('.supplier-products-chips');
        const menu = box.querySelector('.supplier-products-menu');
        const searchInput = box.querySelector('.supplier-products-search');
        const options = Array.from(box.querySelectorAll('.supplier-product-option'));

        function syncSelection() {
            chipsWrap.innerHTML = '';
            const checked = options
                .map(opt => opt.querySelector('.supplier-product-cb'))
                .filter(cb => cb && cb.checked);

            if (checked.length === 0) {
                summarySpan.textContent = 'Select Products / Materials';
                summarySpan.classList.add('text-muted');
                return;
            }

            summarySpan.textContent = checked.length + ' selected';
            summarySpan.classList.remove('text-muted');

            checked.forEach(cb => {
                const chip = document.createElement('span');
                chip.className = 'badge bg-success-subtle text-success-emphasis border border-success-subtle d-inline-flex align-items-center gap-1';
                chip.innerHTML = `<span class="text-truncate" style="max-width: 170px;">${cb.dataset.label}</span><button type="button" class="btn-close" style="font-size: 0.5rem;" aria-label="Remove"></button>`;
                chip.querySelector('button').addEventListener('click', function (e) {
                    e.stopPropagation();
                    cb.checked = false;
                    syncSelection();
                });
                chipsWrap.appendChild(chip);
            });
        }

        toggleBtn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            const isHidden = menu.classList.contains('d-none');
            menu.classList.toggle('d-none', !isHidden);
            toggleBtn.setAttribute('aria-expanded', isHidden ? 'true' : 'false');
            if (isHidden && searchInput) {
                setTimeout(() => searchInput.focus(), 20);
            }
        });

        if (searchInput) {
            searchInput.addEventListener('input', function () {
                const q = searchInput.value.trim().toLowerCase();
                options.forEach(opt => {
                    const text = opt.dataset.search || '';
                    opt.classList.toggle('d-none', q !== '' && !text.includes(q));
                });
            });
        }

        options.forEach(opt => {
            const cb = opt.querySelector('.supplier-product-cb');
            if (cb) {
                cb.addEventListener('change', syncSelection);
            }
        });

        document.addEventListener('click', function (e) {
            if (!box.contains(e.target)) {
                menu.classList.add('d-none');
                toggleBtn.setAttribute('aria-expanded', 'false');
            }
        });

        syncSelection();
    });
})();
</script>
