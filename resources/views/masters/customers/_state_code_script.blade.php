<script>
(function initCustomerStateCodeSync_{{ $uid }}() {
    const stateSel = document.getElementById('{{ $selectId }}');
    const codeInp = document.getElementById('{{ $codeInputId }}');
    const specialCb = document.getElementById('{{ $specialId }}');
    if (!stateSel || !codeInp) return;
    if (stateSel.dataset.custStateInit === '1') return;
    stateSel.dataset.custStateInit = '1';

    function syncStateCode() {
        const opt = stateSel.options[stateSel.selectedIndex];
        codeInp.value = opt && opt.value ? (opt.dataset.code || '') : '';
    }

    stateSel.addEventListener('change', syncStateCode);
    if (specialCb) {
        specialCb.addEventListener('change', syncStateCode);
    }
    syncStateCode();
})();
</script>
