// Sattva Botanical ERP - Main JavaScript

document.addEventListener('DOMContentLoaded', function () {
    // Initialize tooltips
    const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    tooltipTriggerList.map(function (tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl);
    });

    // Auto-hide alerts
    setTimeout(function () {
        const alerts = document.querySelectorAll('.alert-dismissible');
        alerts.forEach(function (alert) {
            const bsAlert = new bootstrap.Alert(alert);
            bsAlert.close();
        });
    }, 5000);

    // Prevent "Blocked aria-hidden on #squareConfirmModal" warning & manage stacked modal z-index
    const confirmModalEl = document.getElementById('squareConfirmModal');
    if (confirmModalEl) {
        confirmModalEl.addEventListener('shown.bs.modal', function () {
            const backdrops = document.querySelectorAll('.modal-backdrop');
            if (backdrops.length > 1) {
                backdrops[backdrops.length - 1].classList.add('confirm-backdrop-top');
            }
        });

        confirmModalEl.addEventListener('hide.bs.modal', function () {
            if (document.activeElement && confirmModalEl.contains(document.activeElement)) {
                document.activeElement.blur();
            }
        });

        confirmModalEl.addEventListener('hidden.bs.modal', function () {
            if (document.querySelector('.modal.show')) {
                document.body.classList.add('modal-open');
            }
        });
    }

    // Upgrade any existing inline modals on the page to match the Reference Add Warehouse modal design
    window.upgradeInlineModals(document);

    // Initialize multi-warehouse pickers and warehouse form handlers
    if (typeof window.initMultiWarehousePickers === 'function') {
        window.initMultiWarehousePickers(document);
    }
    if (typeof window.syncWarehouseFormStates === 'function') {
        window.syncWarehouseFormStates(document);
    }

    // If user directly visited a modal-eligible /create or /edit URL, open it as a modal over the list
    window.handleDirectCreateOrEditUrlVisit();
});

/**
 * Show a Toast notification in #globalToastContainer
 */
window.showSattvaToast = function (message, type = 'success') {
    const container = document.getElementById('globalToastContainer') || document.querySelector('.toast-container');
    if (!container || !message) return;

    const bgClass = type === 'error' || type === 'danger' ? 'text-bg-danger' : (type === 'warning' ? 'text-bg-warning' : 'text-bg-success');
    const iconClass = type === 'error' || type === 'danger' ? 'bi-exclamation-triangle-fill' : 'bi-check-circle-fill';

    const toastEl = document.createElement('div');
    toastEl.className = `toast show align-items-center ${bgClass} border-0 shadow mb-2`;
    toastEl.setAttribute('role', 'alert');
    toastEl.setAttribute('aria-live', 'assertive');
    toastEl.setAttribute('aria-atomic', 'true');
    toastEl.innerHTML = `
        <div class="d-flex">
            <div class="toast-body d-flex align-items-center gap-2">
                <i class="bi ${iconClass} fs-5"></i>
                <span>${message}</span>
            </div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
        </div>
    `;
    container.appendChild(toastEl);

    setTimeout(function () {
        toastEl.classList.remove('show');
        setTimeout(() => toastEl.remove(), 300);
    }, 4500);
};

/**
 * Synchronize CSRF token across meta tag and all hidden _token form inputs
 */
window.syncCsrfToken = function (token) {
    if (!token) return;
    const meta = document.querySelector('meta[name="csrf-token"]');
    if (meta) {
        meta.setAttribute('content', token);
    }
    document.querySelectorAll('input[name="_token"]').forEach(function (input) {
        input.value = token;
    });
};

/**
 * Fetch the live session CSRF token so cached/stale pages never trigger 419 Page Expired
 */
window.refreshCsrfToken = async function () {
    try {
        const res = await fetch('/csrf-token', {
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            cache: 'no-store',
        });
        if (!res.ok) return null;
        const data = await res.json();
        if (data && data.token) {
            window.syncCsrfToken(data.token);
        }
        return data;
    } catch (e) {
        return null;
    }
};

/**
 * Universal Square Confirmation Banner Modal Function
 */
window.openConfirmModal = function (options) {
    const modalEl = document.getElementById('squareConfirmModal');
    if (!modalEl) return;

    const iconBox = document.getElementById('modalIconBox');
    const titleEl = document.getElementById('modalTitle');
    const subTitleEl = document.getElementById('modalSubTitle');
    const reasonContainer = document.getElementById('modalReasonContainer');
    const reasonInput = document.getElementById('modalReasonInput');
    const confirmBtn = document.getElementById('modalConfirmBtn');
    const modalForm = document.getElementById('modalConfirmForm');
    const methodInput = document.getElementById('modalMethodInput');

    titleEl.textContent = options.title || 'Confirm Action';
    subTitleEl.textContent = options.subTitle || options.message || 'Are you sure you want to proceed?';
    confirmBtn.textContent = options.confirmText || 'Confirm';

    iconBox.className = 'modal-square-icon-box ' + (options.iconBoxClass || 'bg-danger-subtle text-danger');
    if (options.iconHtml) {
        iconBox.innerHTML = options.iconHtml;
    } else if (options.icon) {
        const iconName = options.icon.startsWith('bi-') ? options.icon : ('bi-' + options.icon);
        const iconColor = options.iconColor ? ` style="color: ${options.iconColor};"` : '';
        iconBox.innerHTML = `<i class="bi ${iconName}"${iconColor}></i>`;
    } else {
        iconBox.innerHTML = '<i class="bi bi-exclamation-triangle"></i>';
    }

    const btnClass = options.confirmBtnClass || options.confirmClass || 'btn-danger rounded-pill';
    confirmBtn.className = 'btn px-4 py-2 font-weight-bold ' + btnClass;

    if (options.reasonRequired) {
        if (reasonContainer) {
            reasonContainer.classList.remove('d-none');
            reasonInput.setAttribute('required', 'required');
            reasonInput.placeholder = options.reasonPlaceholder || 'Enter reason (mandatory)...';
            reasonInput.value = '';
        }
    } else {
        if (reasonContainer) {
            reasonContainer.classList.add('d-none');
            reasonInput.removeAttribute('required');
            reasonInput.value = '';
        }
    }

    if (options.formAction && typeof options.formAction === 'string' && (options.formAction.startsWith('/') || options.formAction.startsWith('http'))) {
        modalForm.action = options.formAction;
    } else if (!options.onConfirm) {
        modalForm.action = '';
    }

    if (options.method && options.method.toUpperCase() !== 'POST') {
        methodInput.value = options.method.toUpperCase();
    } else {
        methodInput.value = 'POST';
    }

    const currentMetaToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    const modalTokenInput = modalForm.querySelector('input[name="_token"]');
    if (modalTokenInput && currentMetaToken) {
        modalTokenInput.value = currentMetaToken;
    }

    confirmBtn.disabled = false;

    const token = modalTokenInput ? modalTokenInput.value : currentMetaToken;
    const isMastersDelete = (methodInput.value || '').toUpperCase() === 'DELETE'
        && typeof window.isMastersRoutePath === 'function'
        && window.isMastersRoutePath(modalForm.action);

    modalForm.onsubmit = async function (e) {
        if (document.activeElement && modalEl.contains(document.activeElement)) {
            document.activeElement.blur();
        }
        if (options.onConfirm && typeof options.onConfirm === 'function') {
            e.preventDefault();
            const bsModal = bootstrap.Modal.getInstance(modalEl);
            if (bsModal) bsModal.hide();
            options.onConfirm(reasonInput ? reasonInput.value : '');
            return;
        }

        e.preventDefault();
        confirmBtn.disabled = true;

        if (isMastersDelete) {
            const origConfirmHtml = confirmBtn.innerHTML;
            confirmBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Deleting...';
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || token || '';
            const formData = new FormData(modalForm);
            if (csrfToken) {
                formData.set('_token', csrfToken);
            }

            try {
                let res = await fetch(modalForm.action, {
                    method: 'POST',
                    body: formData,
                    credentials: 'same-origin',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                });

                if (res.status === 419) {
                    const info = await window.refreshCsrfToken();
                    if (info && info.authenticated === false) {
                        window.location.href = '/login';
                        return;
                    }
                    if (info && info.token) {
                        formData.set('_token', info.token);
                        res = await fetch(modalForm.action, {
                            method: 'POST',
                            body: formData,
                            credentials: 'same-origin',
                            headers: {
                                'X-Requested-With': 'XMLHttpRequest',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': info.token,
                            },
                        });
                    }
                }

                const data = await res.json().catch(() => ({}));
                const bsModal = bootstrap.Modal.getInstance(modalEl);
                if (bsModal) bsModal.hide();

                if (res.status === 419 && data.redirect) {
                    window.location.href = data.redirect;
                    return;
                }

                if (!res.ok || data.success === false) {
                    if (typeof window.showSattvaToast === 'function') {
                        window.showSattvaToast(data.message || 'Unable to delete record.', 'error');
                    }
                    return;
                }

                window.clearModalPrefetchCache?.();
                window.clearMasterFragmentCache?.();
                if (typeof window.showSattvaToast === 'function') {
                    window.showSattvaToast(data.message || 'Deleted successfully.', 'success');
                }

                const dynModalEl = document.getElementById('sattvaDynamicFormModal');
                const wasOpenInModal = Boolean(dynModalEl && dynModalEl.classList.contains('show'));
                if (wasOpenInModal) {
                    bootstrap.Modal.getInstance(dynModalEl)?.hide();
                }

                if (!wasOpenInModal && typeof window.isMastersShowUrl === 'function' && window.isMastersShowUrl(window.location.href)) {
                    window.location.href = data.redirect || modalForm.action.replace(/\/\d+$/, '');
                    return;
                }

                await window.refreshCurrentListView(data.redirect);
            } catch (err) {
                const bsModal = bootstrap.Modal.getInstance(modalEl);
                if (bsModal) bsModal.hide();
                if (typeof window.showSattvaToast === 'function') {
                    window.showSattvaToast('Network error while deleting record.', 'error');
                }
            } finally {
                confirmBtn.innerHTML = origConfirmHtml;
                confirmBtn.disabled = false;
            }
            return;
        }

        const info = await window.refreshCsrfToken();
        if (info && info.authenticated === false) {
            window.location.href = '/login';
            return;
        }
        HTMLFormElement.prototype.submit.call(modalForm);
    };

    const bsModal = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
    bsModal.show();
    window.refreshCsrfToken();
};

/**
 * Helper for Delete confirmation
 */
window.confirmDelete = function (firstArg, secondArg, thirdArg) {
    let url = '';
    let recordName = '';

    if (typeof firstArg === 'string' && (firstArg.startsWith('/') || firstArg.startsWith('http'))) {
        url = firstArg;
        recordName = secondArg || '';
    } else if (thirdArg && (thirdArg instanceof HTMLFormElement || thirdArg.tagName === 'FORM')) {
        url = thirdArg.getAttribute('action') || thirdArg.action;
        recordName = secondArg || '';
    } else if (secondArg && (secondArg instanceof HTMLFormElement || secondArg.tagName === 'FORM')) {
        url = secondArg.getAttribute('action') || secondArg.action;
    } else if (typeof secondArg === 'string' && (secondArg.startsWith('/') || secondArg.startsWith('http'))) {
        url = secondArg;
    }

    if (!url) return;

    window.openConfirmModal({
        title: 'Do you want to delete this?',
        subTitle: 'This action cannot be undone.' + (recordName ? ' Record: ' + recordName : ''),
        iconHtml: '<i class="bi bi-trash-fill"></i>',
        iconBoxClass: 'bg-danger-subtle text-danger',
        confirmText: 'Yes, Delete',
        confirmBtnClass: 'btn-danger rounded-pill',
        formAction: url,
        method: 'DELETE',
        reasonRequired: false,
    });
};

document.addEventListener('click', function (e) {
    const deleteBtn = e.target.closest('[data-url], .btn-action-delete, [data-action="delete"]');
    if (deleteBtn && deleteBtn.dataset.url) {
        e.preventDefault();
        e.stopPropagation();
        const url = deleteBtn.dataset.url;
        const name = deleteBtn.dataset.name || deleteBtn.getAttribute('data-name') || '';
        window.confirmDelete(url, name);
    }
});

/**
 * Helper for Status Toggles, Approvals, Rejections, and General Actions
 */
window.confirmAction = function (message, targetFormOrAction, options = {}) {
    let form = null;
    let actionUrl = null;

    if (targetFormOrAction instanceof HTMLFormElement || (targetFormOrAction && targetFormOrAction.tagName === 'FORM')) {
        form = targetFormOrAction;
    } else if (typeof targetFormOrAction === 'string' && document.getElementById(targetFormOrAction)) {
        const el = document.getElementById(targetFormOrAction);
        if (el.tagName === 'FORM') form = el;
    } else if (typeof targetFormOrAction === 'string' && (targetFormOrAction.startsWith('/') || targetFormOrAction.startsWith('http'))) {
        actionUrl = targetFormOrAction;
    }

    window.openConfirmModal({
        title: options.title || 'Confirm Action',
        subTitle: message || 'Are you sure you want to proceed?',
        iconHtml: options.iconHtml || '<i class="bi bi-question-circle-fill"></i>',
        iconBoxClass: options.iconBoxClass || 'bg-success-subtle text-success',
        confirmText: options.confirmText || 'Confirm',
        confirmBtnClass: options.confirmBtnClass || 'btn-success rounded-pill',
        formAction: actionUrl,
        onConfirm: async function () {
            if (form && typeof form.submit === 'function') {
                const info = await window.refreshCsrfToken();
                if (info && info.authenticated === false) {
                    window.location.href = '/login';
                    return;
                }
                HTMLFormElement.prototype.submit.call(form);
            } else if (options.onConfirm && typeof options.onConfirm === 'function') {
                options.onConfirm();
            }
        }
    });
};

/**
 * Helper for Edit confirmation ("Do you want to update this?")
 * Appears ABOVE the form modal (z-index 1085) and submits via AJAX if inside a modal
 */
window.confirmEdit = function (firstArg, secondArg) {
    let targetForm = null;
    let title = 'Do you want to update this?';
    let subTitle = 'Please confirm to save the changes.';

    if (secondArg && typeof secondArg === 'object' && (secondArg instanceof HTMLFormElement || secondArg.tagName === 'FORM')) {
        targetForm = secondArg;
        if (typeof firstArg === 'string' && firstArg.trim() !== '') {
            title = firstArg;
        }
    } else if (firstArg && typeof firstArg === 'object' && (firstArg instanceof HTMLFormElement || firstArg.tagName === 'FORM')) {
        targetForm = firstArg;
        if (typeof secondArg === 'string' && secondArg.trim() !== '') {
            subTitle = 'Changes will be saved for: ' + secondArg;
        }
    } else if (typeof firstArg === 'string') {
        const foundEl = document.getElementById(firstArg);
        if (foundEl && foundEl.tagName === 'FORM') {
            targetForm = foundEl;
        }
        if (typeof secondArg === 'string' && secondArg.trim() !== '') {
            subTitle = 'Changes will be saved for: ' + secondArg;
        } else if (secondArg && typeof secondArg === 'object' && secondArg.tagName === 'FORM') {
            targetForm = secondArg;
            title = firstArg;
        }
    }

    window.openConfirmModal({
        title: title,
        subTitle: subTitle,
        iconHtml: '<i class="bi bi-pencil-square"></i>',
        iconBoxClass: 'bg-primary-subtle text-success',
        confirmText: 'Yes, Update',
        confirmBtnClass: 'btn-success rounded-pill',
        reasonRequired: false,
        onConfirm: function () {
            if (!targetForm && typeof firstArg === 'string' && document.getElementById(firstArg)) {
                targetForm = document.getElementById(firstArg);
            }
            if (!targetForm) return;

            if (targetForm.closest('.modal') || targetForm.classList.contains('sattva-ajax-form')) {
                targetForm.dataset.editConfirmed = '1';
                window.submitModalFormAjax(targetForm);
            } else {
                targetForm.submit();
            }
        }
    });
};

/**
 * Toggle Fullscreen
 */
window.toggleFullscreen = function () {
    if (!document.fullscreenElement) {
        document.documentElement.requestFullscreen();
    } else if (document.exitFullscreen) {
        document.exitFullscreen();
    }
};

/**
 * Anti-Autofill & Password Eye Toggle for User Forms (Page Load, pageshow, show.bs.modal)
 */
window.clearAntiAutofillFields = function (root) {
    const scope = root || document;
    scope.querySelectorAll('.anti-autofill-username, .anti-autofill-password').forEach(function (el) {
        el.value = '';
        el.setAttribute('readonly', 'readonly');
    });
};

document.addEventListener('DOMContentLoaded', function () {
    window.clearAntiAutofillFields(document);
    setTimeout(function () { window.clearAntiAutofillFields(document); }, 60);
});

window.addEventListener('pageshow', function (e) {
    window.clearAntiAutofillFields(document);
    if (e.persisted) {
        window.refreshCsrfToken();
    }
});

document.addEventListener('show.bs.modal', function (e) {
    if (e.target) {
        window.clearAntiAutofillFields(e.target);
    }
});

document.addEventListener('click', function (e) {
    const eyeBtn = e.target.closest('.password-eye-toggle');
    if (!eyeBtn) return;
    e.preventDefault();

    let input = null;
    const targetId = eyeBtn.getAttribute('data-target');
    if (targetId) {
        input = document.getElementById(targetId);
    }
    if (!input) {
        const wrapper = eyeBtn.closest('.position-relative, .input-group');
        if (wrapper) {
            input = wrapper.querySelector('input[type="password"], input[type="text"]');
        }
    }
    if (!input) return;

    const icon = eyeBtn.querySelector('i');
    if (input.type === 'password') {
        input.type = 'text';
        if (icon) {
            icon.classList.remove('bi-eye');
            icon.classList.add('bi-eye-slash');
        }
    } else {
        input.type = 'password';
        if (icon) {
            icon.classList.remove('bi-eye-slash');
            icon.classList.add('bi-eye');
        }
    }
});

// ============================================================================
// CHANGE 4: UNIVERSAL REUSABLE FORM MODAL ENGINE (REFERENCE ADD WAREHOUSE)
// ============================================================================

/**
 * Check if a URL belongs to any /masters/* route (scoped optimization boundary)
 */
window.isMastersRoutePath = function (rawUrl) {
    try {
        const u = new URL(rawUrl || window.location.href, window.location.origin);
        if (u.origin !== window.location.origin) return false;
        return /^\/masters(\/|$)/.test(u.pathname);
    } catch (e) {
        return false;
    }
};

/**
 * Check if a URL is a Masters detail/view route (/masters/{resource}/{id})
 */
window.isMastersShowUrl = function (rawUrl) {
    if (!rawUrl) return false;
    try {
        const u = new URL(rawUrl, window.location.origin);
        if (u.origin !== window.location.origin) return false;
        const path = u.pathname.replace(/\/+$/, '');
        return /^\/masters\/[^/]+\/\d+$/.test(path);
    } catch (e) {
        return false;
    }
};

/**
 * Check if a URL belongs to the Change 4 modal scope
 * KEEP AS FULL PAGES: Role Add/Edit, Recipe Builder wizard, Production Execution, BMR, Reconciliation, QC Review, reports
 */
window.isModalEligibleFormUrl = function (rawUrl) {
    if (!rawUrl) return false;
    let path = '';
    try {
        const u = new URL(rawUrl, window.location.origin);
        if (u.origin !== window.location.origin) return false;
        path = u.pathname.replace(/\/+$/, '');
    } catch (e) {
        return false;
    }

    // Explicitly excluded full-page screens
    if (
        path.startsWith('/admin/roles') ||
        path.includes('/builder/') ||
        path.includes('/execute') ||
        path.includes('/execution') ||
        path.includes('/bmr') ||
        path.includes('/reconcil') ||
        path.startsWith('/qc') ||
        path.startsWith('/reports') ||
        path.includes('/allocate') ||
        path.includes('/requirements')
    ) {
        return false;
    }

    // Eligible /create, /edit, /opening-entry, /from-po/* routes
    if (
        /\/(create|edit)$/.test(path) ||
        path === '/inventory/stock/opening-entry' ||
        path.startsWith('/purchase/grn/from-po/')
    ) {
        return true;
    }

    return false;
};

/**
 * Determine modal size class based on route path:
 * - modal-xl for documents with item grids (PR, PO, GRN, Sales Order, Invoices)
 * - modal-lg (~860px, 2-3 columns) for multi-column masters/forms (Recipe, Opening Stock, Product, Material, Supplier, Customer, Equipment, Parameter, QC Test, Stage, Warehouse, Location, User, Plans, Batches, Transfers, Adjustments, Costing, Commercial)
 * - standard (~650px) for short forms
 */
document.addEventListener('click', async function (e) {
    const toggleBtn = e.target.closest('#toggleNewWhTypeBtn');
    if (toggleBtn) {
        const box = document.getElementById('inlineNewWhTypeBox');
        const input = document.getElementById('newWhTypeNameInput');
        if (box) {
            box.classList.toggle('d-none');
            if (!box.classList.contains('d-none') && input) {
                input.focus();
            }
        }
        return;
    }

    const saveBtn = e.target.closest('#saveNewWhTypeBtn');
    if (saveBtn) {
        const input = document.getElementById('newWhTypeNameInput');
        const errEl = document.getElementById('newWhTypeError');
        const selectEl = document.getElementById('whTypeSelect');
        const box = document.getElementById('inlineNewWhTypeBox');
        const name = (input?.value || '').trim();
        if (!name) {
            if (errEl) {
                errEl.textContent = 'Enter a warehouse type name.';
                errEl.classList.remove('d-none');
            }
            return;
        }
        if (errEl) errEl.classList.add('d-none');
        saveBtn.disabled = true;
        try {
            const url = saveBtn.dataset.storeUrl || '/masters/warehouses/types';
            const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
            const res = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': token,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({ name: name })
            });
            const data = await res.json();
            if (!res.ok) {
                if (errEl) {
                    errEl.textContent = data.message || (data.errors?.name?.[0]) || 'Failed to add type.';
                    errEl.classList.remove('d-none');
                }
            } else if (data.warehouse_type && selectEl) {
                const wt = data.warehouse_type;
                const opt = new Option(`${wt.name} (${wt.code})`, wt.id, true, true);
                opt.dataset.typeName = wt.name;
                selectEl.add(opt);
                selectEl.value = wt.id;
                if (typeof window.initSattvaSelects === 'function') {
                    window.initSattvaSelects(selectEl.closest('form') || document);
                }
                selectEl.dispatchEvent(new Event('change', { bubbles: true }));
                if (input) input.value = '';
                if (box) box.classList.add('d-none');
            }
        } catch (err) {
            if (errEl) {
                errEl.textContent = 'Network error adding warehouse type.';
                errEl.classList.remove('d-none');
            }
        } finally {
            saveBtn.disabled = false;
        }
    }
});

function escapeLsHtml(val) {
    return String(val ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function sanitizeLsWhCode(code) {
    return String(code || '').replace(/[^A-Za-z0-9]/g, '').toUpperCase();
}

function formatLsSegment(prefix, seqNum, digits, fmt) {
    const p = prefix || '';
    const d = Math.max(1, parseInt(digits || '2', 10));
    const n = Math.max(1, parseInt(seqNum || '1', 10));
    if (fmt === 'ALPHA') {
        let num = n - 1;
        let alpha = '';
        do {
            alpha = String.fromCharCode(65 + (num % 26)) + alpha;
            num = Math.floor(num / 26) - 1;
        } while (num >= 0);
        return p + alpha;
    }
    if (fmt === 'NUMERIC') {
        return p + String(n);
    }
    return p + String(n).padStart(d, '0');
}

function syncLocationStructureHeader(root) {
    const scope = root || document;
    const formRoot = scope.querySelector('#structureFormRoot') || (scope.id === 'structureFormRoot' ? scope : null);
    const isEdit = formRoot?.dataset?.isEdit === '1';
    const whCache = formRoot ? (formRoot._whInfoCache = formRoot._whInfoCache || new Map()) : new Map();

    const cfgEl = scope.querySelector('#lsDisplayConfigId');
    const whCodeEl = scope.querySelector('#lsDisplayWhCode');
    const whNameEl = scope.querySelector('#lsDisplayWhName');
    const verEl = scope.querySelector('#lsDisplayVersion');

    if (isEdit) {
        const whSel = scope.querySelector('#structureWarehouseSelect');
        const whOpt = whSel && whSel.selectedIndex >= 0 ? whSel.options[whSel.selectedIndex] : null;
        const whCode = whOpt?.dataset?.code || whCodeEl?.value || 'WH';
        const whName = whOpt?.dataset?.name || whNameEl?.value || '';
        if (whCodeEl && whOpt?.value) {
            whCodeEl.value = whCode;
            whCodeEl.title = whCode;
        }
        if (whNameEl && whOpt?.value) {
            whNameEl.value = whName;
            whNameEl.title = whName;
        }
        return { whCode: whCode || 'WH', whName: whName || '', extraCount: 0 };
    }

    const checked = Array.from(scope.querySelectorAll('#structureWarehousesPicker .multi-wh-input:checked, .multi-wh-picker .multi-wh-input:checked'));
    if (checked.length === 0) {
        if (whCodeEl) { whCodeEl.value = '-'; whCodeEl.title = '-'; }
        if (whNameEl) { whNameEl.value = '-'; whNameEl.title = '-'; }
        if (verEl) { verEl.value = '-'; verEl.title = '-'; }
        if (cfgEl) { cfgEl.value = 'Auto (LSC-<WH>-V1)'; cfgEl.title = 'Auto (LSC-<WH>-V1)'; }
        return { whCode: 'WH', whName: '', extraCount: 0 };
    }

    const selectedList = checked.map(cb => ({
        id: String(cb.value),
        code: cb.dataset.code || '',
        name: cb.dataset.name || '',
    }));

    const codesStr = selectedList.map(w => w.code).filter(Boolean).join(', ') || '-';
    const namesStr = selectedList.map(w => w.name).filter(Boolean).join(', ') || '-';
    if (whCodeEl) { whCodeEl.value = codesStr; whCodeEl.title = codesStr; }
    if (whNameEl) { whNameEl.value = namesStr; whNameEl.title = namesStr; }

    function applyVersionDisplays() {
        if (selectedList.length === 1) {
            const wh = selectedList[0];
            const info = whCache.get(wh.id);
            const nextVer = info?.next_version ?? null;
            const verText = nextVer ? `V${nextVer}` : 'Fetching...';
            const cfgText = nextVer ? `LSC-${sanitizeLsWhCode(wh.code)}-V${nextVer}` : `LSC-${sanitizeLsWhCode(wh.code)}-V...`;
            if (verEl) { verEl.value = verText; verEl.title = verText; }
            if (cfgEl) { cfgEl.value = cfgText; cfgEl.title = cfgText; }
        } else {
            const verParts = [];
            const cfgParts = [];
            selectedList.forEach(wh => {
                const info = whCache.get(wh.id);
                const nextVer = info?.next_version ?? null;
                verParts.push(nextVer ? `${wh.code}: V${nextVer}` : `${wh.code}: ...`);
                cfgParts.push(nextVer ? `LSC-${sanitizeLsWhCode(wh.code)}-V${nextVer}` : `LSC-${sanitizeLsWhCode(wh.code)}-V...`);
            });
            const verStr = verParts.join(', ');
            const cfgStr = cfgParts.join(', ');
            if (verEl) { verEl.value = verStr; verEl.title = verStr; }
            if (cfgEl) { cfgEl.value = cfgStr; cfgEl.title = cfgStr; }
        }
    }

    applyVersionDisplays();

    const urlTpl = formRoot?.dataset?.warehouseInfoUrlTemplate || '';
    const missing = selectedList.filter(wh => !whCache.has(wh.id));
    if (urlTpl && missing.length > 0 && formRoot) {
        const reqSeq = (formRoot._whFetchSeq = (formRoot._whFetchSeq || 0) + 1);
        Promise.all(missing.map(wh => {
            const url = urlTpl.replace('__WH_ID__', encodeURIComponent(wh.id));
            return fetch(url, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            })
                .then(res => (res.ok ? res.json() : null))
                .then(data => {
                    if (data && data.id) {
                        whCache.set(String(data.id), data);
                    }
                })
                .catch(() => null);
        })).then(() => {
            if (formRoot._whFetchSeq !== reqSeq || !document.body.contains(formRoot)) return;
            applyVersionDisplays();
        });
    }

    return {
        whCode: selectedList[0].code || 'WH',
        whName: selectedList[0].name || '',
        extraCount: Math.max(0, selectedList.length - 1),
    };
}

function syncRowAllowInventoryStorage(row, canOverride, forceSyncDefault) {
    if (!row) return;
    const typeSel = row.querySelector('.ls-type');
    const invSel = row.querySelector('.ls-inv-storage');
    const fallbackInput = row.querySelector('.ls-inv-storage-fallback');
    const lockNote = row.querySelector('.ls-inv-lock-note');
    if (!typeSel || !invSel) return;

    const isLevelsLocked = typeSel.disabled;
    if (isLevelsLocked) {
        invSel.disabled = true;
        if (fallbackInput) fallbackInput.disabled = true;
        return;
    }

    const opt = typeSel.selectedIndex >= 0 ? typeSel.options[typeSel.selectedIndex] : null;
    const hasType = Boolean(opt && opt.value);
    const masterAllows = !hasType || opt.dataset.allowInv === '1';

    if (forceSyncDefault && hasType) {
        invSel.value = masterAllows ? '1' : '0';
    }

    if (hasType && !masterAllows && !canOverride) {
        invSel.value = '0';
        invSel.disabled = true;
        if (fallbackInput) {
            fallbackInput.disabled = false;
            fallbackInput.value = '0';
        }
        if (lockNote) lockNote.classList.remove('d-none');
    } else {
        invSel.disabled = false;
        if (fallbackInput) fallbackInput.disabled = true;
        if (lockNote) lockNote.classList.add('d-none');
    }
}

function syncRowRequiredAndVisuals(row, isInactive, isLevelsLocked) {
    if (!row) return;
    row.classList.toggle('bg-light', isInactive);
    row.classList.toggle('opacity-75', isInactive);
    if (isLevelsLocked) return;

    row.querySelectorAll('.ls-type, .ls-children, .ls-prefix, .ls-start, .ls-digits').forEach(el => {
        if (isInactive) {
            el.removeAttribute('required');
        } else if (el.dataset.wasRequired === '1') {
            el.setAttribute('required', 'required');
        }
    });
}

function buildLsFormTreeNodesHtml(nodes) {
    if (!nodes || nodes.length === 0) return '';
    return nodes.map(node => {
        const hasKids = node.children && node.children.length > 0;
        const invBadge = node.allowInv
            ? '<span class="badge bg-success-subtle text-success-emphasis">Inv: Yes</span>'
            : '<span class="badge bg-light text-muted border">Inv: No</span>';

        let bodyHtml = '';
        if (hasKids) {
            bodyHtml += `<div class="py-1"><span class="badge bg-light text-dark border me-1">Sample #1</span><code>${escapeLsHtml(node.firstCode)}</code></div>`;
            bodyHtml += buildLsFormTreeNodesHtml(node.children);
            if (node.remaining > 0 || (node.secondCode && node.lastCode && node.secondCode !== node.lastCode)) {
                bodyHtml += '<div class="text-muted py-1">';
                if (node.secondCode) bodyHtml += `<code>${escapeLsHtml(node.secondCode)}</code> `;
                if (node.remaining > 0) bodyHtml += `<span class="mx-1">&hellip; (${node.remaining.toLocaleString()} more under parent) &hellip;</span> `;
                if (node.lastCode && node.lastCode !== node.firstCode && node.lastCode !== node.secondCode) {
                    bodyHtml += `<code>${escapeLsHtml(node.lastCode)}</code>`;
                }
                bodyHtml += '</div>';
            } else if (node.secondCode) {
                bodyHtml += `<div class="py-1"><code>${escapeLsHtml(node.secondCode)}</code></div>`;
            }
        } else {
            bodyHtml += '<div class="d-flex flex-wrap align-items-center gap-1 py-1">';
            if (node.childrenCount <= 4) {
                node.sampleCodes.forEach(code => {
                    bodyHtml += `<code>${escapeLsHtml(code)}</code>`;
                });
            } else {
                if (node.firstCode) bodyHtml += `<code>${escapeLsHtml(node.firstCode)}</code>`;
                if (node.secondCode) bodyHtml += `<code>${escapeLsHtml(node.secondCode)}</code>`;
                if (node.remaining > 0) bodyHtml += `<span class="text-muted mx-1">&hellip; (${node.remaining.toLocaleString()} more) &hellip;</span>`;
                if (node.lastCode && node.lastCode !== node.firstCode) bodyHtml += `<code>${escapeLsHtml(node.lastCode)}</code>`;
            }
            bodyHtml += '</div>';
        }

        return `
            <div class="ms-3 ps-2 border-start mt-2 ls-tree-node">
                <div class="d-flex align-items-center flex-wrap gap-2 py-1">
                    <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-1 ls-tree-toggle" aria-expanded="true" title="Expand/Collapse Level"><i class="bi bi-chevron-down"></i></button>
                    <span class="fw-semibold text-dark">Seq ${node.activeSeq} &middot; ${escapeLsHtml(node.typeName)}</span>
                    <span class="text-muted">(${escapeLsHtml(node.typeCode)})</span>
                    <span class="badge bg-light text-dark border">${node.childrenCount.toLocaleString()} / parent</span>
                    <span class="badge bg-success-subtle text-success-emphasis">Expected: ${node.levelExpected.toLocaleString()}</span>
                    ${invBadge}
                </div>
                <div class="ls-tree-children ms-3 ps-2 border-start">${bodyHtml}</div>
            </div>
        `;
    }).join('');
}

function renderLsFormTreePreview(root, whInfo, activeNodes, issues, totalExpected) {
    const scope = root || document;
    const badgeEl = scope.querySelector('#lsTreeValidationBadge');
    const issuesEl = scope.querySelector('#lsTreeValidationIssues');
    const activeCountEl = scope.querySelector('#lsTreeActiveLevels');
    const totalEl = scope.querySelector('#lsTreeExpectedTotal');
    const bodyEl = scope.querySelector('#lsFormTreeBody');

    if (activeCountEl) activeCountEl.textContent = String(activeNodes.length);
    if (totalEl) totalEl.textContent = totalExpected.toLocaleString();

    const isValid = issues.length === 0 && activeNodes.length > 0;
    if (badgeEl) {
        badgeEl.className = 'badge ' + (isValid
            ? 'bg-success-subtle text-success-emphasis'
            : 'bg-danger-subtle text-danger-emphasis');
        badgeEl.textContent = isValid
            ? 'Valid Hierarchy'
            : `${issues.length} Validation Issue(s)`;
    }
    if (issuesEl) {
        if (issues.length > 0) {
            issuesEl.innerHTML = '<ul class="mb-0 ps-3">' + issues.map(msg => `<li>${escapeLsHtml(msg)}</li>`).join('') + '</ul>';
            issuesEl.classList.remove('d-none');
        } else {
            issuesEl.innerHTML = '';
            issuesEl.classList.add('d-none');
        }
    }
    if (!bodyEl) return;

    if (activeNodes.length === 0) {
        bodyEl.innerHTML = '<div class="text-muted">Configure at least one active hierarchy level above to preview the dynamic warehouse storage tree.</div>';
        return;
    }

    const byParent = {};
    activeNodes.forEach(node => {
        const key = node.parentId || '0';
        if (!byParent[key]) byParent[key] = [];
        byParent[key].push(node);
    });
    const assignedIds = new Set();
    function attachChildren(parentKey) {
        const list = byParent[parentKey] || [];
        return list.map(item => {
            assignedIds.add(item.typeId);
            return Object.assign({}, item, { children: attachChildren(item.typeId) });
        });
    }
    const rootTreeNodes = attachChildren('0');
    // Append any disconnected nodes (due to out-of-order parent while editing) at root level so preview still shows them
    activeNodes.forEach(node => {
        if (!assignedIds.has(node.typeId)) {
            rootTreeNodes.push(Object.assign({}, node, { children: [] }));
        }
    });

    const whLabel = whInfo.whName ? `${whInfo.whCode} – ${whInfo.whName}` : whInfo.whCode;
    const multiBadge = whInfo.extraCount > 0
        ? `<span class="badge bg-info-subtle text-info-emphasis">+${whInfo.extraCount} more warehouse(s)</span>`
        : '';

    bodyEl.innerHTML = `
        <div class="ls-tree-node">
            <div class="d-flex align-items-center flex-wrap gap-2 py-1">
                <button type="button" class="btn btn-sm btn-outline-success py-0 px-1 ls-tree-toggle" aria-expanded="true" title="Expand/Collapse Warehouse"><i class="bi bi-chevron-down"></i></button>
                <span class="fw-bold text-dark">Warehouse: ${escapeLsHtml(whLabel)}</span>
                ${multiBadge}
                <span class="badge bg-light text-dark border">${activeNodes.length} Active Level(s)</span>
                <span class="badge bg-success text-white">Expected Total: ${totalExpected.toLocaleString()}</span>
            </div>
            <div class="ls-tree-children">${buildLsFormTreeNodesHtml(rootTreeNodes)}</div>
        </div>
    `;
}

window.recalcLocationStructure = function (container) {
    const root = container || document;
    const tbody = root.querySelector('#structureLevelsBody');
    const whInfo = syncLocationStructureHeader(root);
    if (!tbody) return;

    const formRoot = root.querySelector('#structureFormRoot') || (root.id === 'structureFormRoot' ? root : null);
    const canOverride = formRoot?.dataset?.canOverrideInv === '1';
    const whCode = whInfo.whCode || 'WH';

    const rows = Array.from(tbody.querySelectorAll('tr.structure-level-row'));
    const countByType = {};
    const sampleByType = {};
    const seenTypes = new Set();
    const canHaveChildrenMap = {};
    const prefixScopeSet = new Set();
    const activeNodes = [];
    const issues = [];
    let totalExpected = 0;
    let activeSeq = 0;

    rows.forEach((tr, index) => {
        const seqInput = tr.querySelector('.ls-seq');
        if (seqInput) seqInput.value = index + 1;

        const typeSel = tr.querySelector('.ls-type');
        const parentSel = tr.querySelector('.ls-parent');
        const childrenInput = tr.querySelector('.ls-children');
        const prefixInput = tr.querySelector('.ls-prefix');
        const startInput = tr.querySelector('.ls-start');
        const digitsInput = tr.querySelector('.ls-digits');
        const fmtSel = tr.querySelector('.ls-format');
        const sepInput = tr.querySelector('.ls-sep');
        const invSel = tr.querySelector('.ls-inv-storage');
        const statusSel = tr.querySelector('.ls-status');
        const expectedBadge = tr.querySelector('.ls-expected-badge');
        const sampleBadge = tr.querySelector('.ls-sample-code');

        const isLevelsLocked = Boolean(typeSel && typeSel.disabled);
        const rowStatus = statusSel?.value === 'Inactive' ? 'Inactive' : 'Active';
        const isInactive = rowStatus === 'Inactive';

        syncRowRequiredAndVisuals(tr, isInactive, isLevelsLocked);
        syncRowAllowInventoryStorage(tr, canOverride, false);

        if (isInactive) {
            if (expectedBadge) {
                expectedBadge.textContent = '0';
                expectedBadge.className = 'badge bg-secondary-subtle text-secondary-emphasis ls-expected-badge';
            }
            if (sampleBadge) sampleBadge.textContent = 'Inactive';
            return;
        }

        activeSeq++;
        const typeId = typeSel?.value || '';
        const typeOpt = typeSel && typeSel.selectedIndex >= 0 ? typeSel.options[typeSel.selectedIndex] : null;
        const typeName = typeOpt?.dataset?.typeName || (typeOpt?.text || 'Select Type');
        const typeCode = typeOpt?.dataset?.typeCode || '-';
        const canHaveChildren = !typeOpt || typeOpt.dataset.canHaveChildren !== '0';
        const allowMulti = !typeOpt || typeOpt.dataset.allowMulti !== '0';
        const parentId = parentSel?.value || '';
        const children = Math.max(0, parseInt(childrenInput?.value || '0', 10));
        const start = parseInt(startInput?.value || '1', 10);
        const digits = parseInt(digitsInput?.value || '2', 10);
        const prefix = (prefixInput?.value || '').trim();
        const sep = sepInput?.value ?? '-';
        const fmt = fmtSel?.value || 'NUMERIC_PADDED';

        if (!typeId) {
            issues.push(`Row ${index + 1}: Location Type is required.`);
        } else {
            if (seenTypes.has(typeId)) {
                issues.push(`Level ${activeSeq} (${typeName}): Duplicate Location Type in hierarchy.`);
            }
            if (activeSeq === 1 && parentId) {
                issues.push(`Level 1 (${typeName}): Must have Warehouse (Root) as parent.`);
            } else if (parentId) {
                if (parentId === typeId) {
                    issues.push(`Level ${activeSeq} (${typeName}): Cannot be its own parent.`);
                } else if (!seenTypes.has(parentId)) {
                    issues.push(`Level ${activeSeq} (${typeName}): Parent must appear as an earlier Active level.`);
                } else if (canHaveChildrenMap[parentId] === false) {
                    issues.push(`Level ${activeSeq} (${typeName}): Selected parent type cannot have child locations.`);
                }
            }
            if (children < 1) {
                issues.push(`Level ${activeSeq} (${typeName}): Number of Children must be >= 1.`);
            } else if (!allowMulti && children > 1) {
                issues.push(`Level ${activeSeq} (${typeName}): Only 1 child per parent allowed for this type.`);
            }
            if (isNaN(start) || start < 1 || isNaN(digits) || digits < 1 || digits > 6) {
                issues.push(`Level ${activeSeq} (${typeName}): Starting number >= 1 and digits between 1 and 6 required.`);
            }
            if (!prefix) {
                issues.push(`Level ${activeSeq} (${typeName}): Location Code Prefix is required.`);
            } else {
                const scopeKey = `${parentId || '0'}:${prefix.toUpperCase()}`;
                if (prefixScopeSet.has(scopeKey)) {
                    issues.push(`Level ${activeSeq} (${typeName}): Duplicate prefix '${prefix}' under same parent.`);
                }
                prefixScopeSet.add(scopeKey);
            }
            seenTypes.add(typeId);
            canHaveChildrenMap[typeId] = canHaveChildren;
        }

        const parentCount = parentId ? (countByType[parentId] || 1) : 1;
        const levelExpected = typeId && children > 0 ? parentCount * children : 0;
        if (typeId) countByType[typeId] = levelExpected;
        totalExpected += levelExpected;

        if (expectedBadge) {
            expectedBadge.textContent = levelExpected.toLocaleString();
            expectedBadge.className = 'badge bg-success-subtle text-success-emphasis ls-expected-badge';
        }

        const safeStart = Math.max(1, isNaN(start) ? 1 : start);
        const safeDigits = Math.max(1, Math.min(6, isNaN(digits) ? 2 : digits));
        const parentSample = parentId ? (sampleByType[parentId] || whCode) : whCode;
        const firstCode = typeId ? `${parentSample}${sep}${formatLsSegment(prefix, safeStart, safeDigits, fmt)}` : '-';
        const secondCode = typeId && children >= 2 ? `${parentSample}${sep}${formatLsSegment(prefix, safeStart + 1, safeDigits, fmt)}` : null;
        const lastCode = typeId && children >= 1 ? `${parentSample}${sep}${formatLsSegment(prefix, safeStart + children - 1, safeDigits, fmt)}` : null;

        if (typeId) sampleByType[typeId] = firstCode;
        if (sampleBadge) sampleBadge.textContent = firstCode;

        if (typeId) {
            const sampleCodes = [];
            if (children > 0 && children <= 4) {
                for (let k = 0; k < children; k++) {
                    sampleCodes.push(`${parentSample}${sep}${formatLsSegment(prefix, safeStart + k, safeDigits, fmt)}`);
                }
            }
            activeNodes.push({
                activeSeq,
                typeId,
                parentId,
                typeName,
                typeCode,
                childrenCount: children,
                levelExpected,
                allowInv: invSel ? invSel.value === '1' : false,
                firstCode,
                secondCode,
                lastCode,
                sampleCodes,
                remaining: children <= 4 ? 0 : Math.max(0, children - 3),
            });
        }
    });

    if (activeSeq === 0) {
        issues.unshift('At least one Active hierarchy level is required.');
    }

    const totalEl = root.querySelector('#structureTotalExpected');
    const warnEl = root.querySelector('#structureLargeScaleWarning');
    if (totalEl) totalEl.textContent = totalExpected.toLocaleString();
    if (warnEl) warnEl.classList.toggle('d-none', totalExpected <= 10000);

    renderLsFormTreePreview(root, whInfo, activeNodes, issues, totalExpected);
};

document.addEventListener('DOMContentLoaded', function () {
    if (document.getElementById('structureLevelsBody') || document.getElementById('structureFormRoot')) {
        window.recalcLocationStructure(document);
    }
});

document.addEventListener('click', function (e) {
    const treeToggleBtn = e.target.closest('.ls-tree-toggle');
    if (treeToggleBtn) {
        const node = treeToggleBtn.closest('.ls-tree-node');
        const kids = node ? node.querySelector(':scope > .ls-tree-children') : null;
        if (kids) {
            const isHidden = kids.classList.toggle('d-none');
            treeToggleBtn.setAttribute('aria-expanded', isHidden ? 'false' : 'true');
            const icon = treeToggleBtn.querySelector('i');
            if (icon) icon.className = isHidden ? 'bi bi-chevron-right' : 'bi bi-chevron-down';
        }
        return;
    }

    const panelToggleBtn = e.target.closest('.ls-tree-panel-toggle');
    if (panelToggleBtn) {
        const targetSel = panelToggleBtn.dataset.target;
        const panel = targetSel ? document.querySelector(targetSel) : null;
        if (panel) {
            const isHidden = panel.classList.toggle('d-none');
            panelToggleBtn.setAttribute('aria-expanded', isHidden ? 'false' : 'true');
            const icon = panelToggleBtn.querySelector('i');
            if (icon) icon.className = isHidden ? 'bi bi-chevron-right' : 'bi bi-chevron-down';
        }
        return;
    }

    const expandAllBtn = e.target.closest('.ls-tree-expand-all');
    if (expandAllBtn) {
        const container = expandAllBtn.dataset.treeContainer
            ? document.querySelector(expandAllBtn.dataset.treeContainer)
            : expandAllBtn.closest('.card');
        if (container) {
            container.querySelectorAll('.ls-tree-children').forEach(el => el.classList.remove('d-none'));
            container.querySelectorAll('.ls-tree-toggle').forEach(btn => {
                btn.setAttribute('aria-expanded', 'true');
                const icon = btn.querySelector('i');
                if (icon) icon.className = 'bi bi-chevron-down';
            });
        }
        return;
    }

    const collapseAllBtn = e.target.closest('.ls-tree-collapse-all');
    if (collapseAllBtn) {
        const container = collapseAllBtn.dataset.treeContainer
            ? document.querySelector(collapseAllBtn.dataset.treeContainer)
            : collapseAllBtn.closest('.card');
        if (container) {
            container.querySelectorAll('.ls-tree-children').forEach(el => el.classList.add('d-none'));
            container.querySelectorAll('.ls-tree-toggle').forEach(btn => {
                btn.setAttribute('aria-expanded', 'false');
                const icon = btn.querySelector('i');
                if (icon) icon.className = 'bi bi-chevron-right';
            });
        }
        return;
    }

    const addRowBtn = e.target.closest('#addStructureLevelBtn');
    if (addRowBtn) {
        const form = addRowBtn.closest('form') || document;
        const tbody = form.querySelector('#structureLevelsBody');
        const tpl = form.querySelector('#structureLevelRowTemplate');
        if (!tbody || !tpl) return;
        let maxIdx = -1;
        tbody.querySelectorAll('[name^="levels["]').forEach(inp => {
            const m = inp.name.match(/^levels\[(\d+)\]/);
            if (m) maxIdx = Math.max(maxIdx, parseInt(m[1], 10));
        });
        const nextIdx = maxIdx + 1;
        const html = tpl.innerHTML.replace(/__IDX__/g, String(nextIdx));
        const temp = document.createElement('tbody');
        temp.innerHTML = html.trim();
        const newRow = temp.firstElementChild;
        if (newRow) {
            tbody.appendChild(newRow);
            if (typeof window.initSattvaSelects === 'function') {
                window.initSattvaSelects(newRow);
            }
            window.recalcLocationStructure(form);
        }
        return;
    }

    const delRowBtn = e.target.closest('.ls-remove-row');
    if (delRowBtn) {
        const tbody = delRowBtn.closest('#structureLevelsBody');
        if (tbody && tbody.querySelectorAll('tr.structure-level-row').length > 1) {
            const form = delRowBtn.closest('form') || document;
            delRowBtn.closest('tr.structure-level-row').remove();
            window.recalcLocationStructure(form);
        }
    }
});

document.addEventListener('change', function (e) {
    const target = e.target;
    if (!target) return;
    if (target.classList.contains('ls-type')) {
        const row = target.closest('tr.structure-level-row');
        const form = target.closest('form') || document;
        const formRoot = form.querySelector('#structureFormRoot') || document.getElementById('structureFormRoot');
        const canOverride = formRoot?.dataset?.canOverrideInv === '1';
        const opt = target.options[target.selectedIndex];
        if (row && opt && opt.value) {
            const prefixInput = row.querySelector('.ls-prefix');
            const digitsInput = row.querySelector('.ls-digits');
            const fmtSel = row.querySelector('.ls-format');
            const sepInput = row.querySelector('.ls-sep');
            const prevDefault = prefixInput?.dataset?.lastDefaultPrefix || '';
            if (prefixInput && (!prefixInput.value || prefixInput.value === prevDefault)) {
                prefixInput.value = opt.dataset.prefix || '';
                prefixInput.dataset.lastDefaultPrefix = opt.dataset.prefix || '';
            }
            if (digitsInput && opt.dataset.digits) digitsInput.value = opt.dataset.digits;
            if (fmtSel && opt.dataset.format) {
                fmtSel.value = opt.dataset.format;
                if (typeof window.initSattvaSelects === 'function') window.initSattvaSelects(row);
            }
            if (sepInput && opt.dataset.separator !== undefined) sepInput.value = opt.dataset.separator;
            syncRowAllowInventoryStorage(row, canOverride, true);
            if (typeof window.initSattvaSelects === 'function') window.initSattvaSelects(row);
        } else if (row) {
            syncRowAllowInventoryStorage(row, canOverride, false);
        }
    }
    if (target.closest('#structureLevelsBody') || target.id === 'structureWarehouseSelect' || target.closest('#structureWarehousesPicker')) {
        window.recalcLocationStructure(target.closest('form') || document);
    }
});

document.addEventListener('input', function (e) {
    if (e.target && e.target.closest('#structureLevelsBody')) {
        window.recalcLocationStructure(e.target.closest('form') || document);
    }
});

window.resolveModalSizeClasses = function (rawUrl) {
    let path = '';
    try {
        path = new URL(rawUrl, window.location.origin).pathname;
    } catch (e) {
        path = rawUrl || '';
    }

    if (
        path.startsWith('/purchase/requisitions') ||
        path.startsWith('/purchase/orders') ||
        path.startsWith('/purchase/grn') ||
        path.startsWith('/sales/orders') ||
        path.startsWith('/sales/invoices') ||
        path.startsWith('/masters/companies') ||
        path.startsWith('/masters/customers') ||
        path.startsWith('/masters/suppliers') ||
        path.startsWith('/masters/materials') ||
        path.startsWith('/masters/warehouses') ||
        path.startsWith('/masters/location-structures') ||
        path.startsWith('/masters/bulk-locations') ||
        path.startsWith('/inventory/transfers')
    ) {
        return ['modal-xl', 'sattva-modal-xl'];
    }

    if (path.startsWith('/masters/products')) {
        return ['modal-xl', 'sattva-modal-xl', 'product-master-modal'];
    }

    if (
        path.startsWith('/recipe') ||
        path.startsWith('/inventory/stock') ||
        path.startsWith('/inventory/adjustments') ||
        path.startsWith('/inventory/recovery') ||
        path.startsWith('/inventory/waste') ||
        path.startsWith('/masters/material-categories') ||
        path.startsWith('/masters/equipments') ||
        path.startsWith('/masters/parameters') ||
        path.startsWith('/masters/qc-tests') ||
        path.startsWith('/masters/stages') ||
        path.startsWith('/masters/warehouses') ||
        path.startsWith('/masters/location-types') ||
        path.startsWith('/masters/locations') ||
        path.startsWith('/masters/states') ||
        path.startsWith('/admin/users') ||
        path.startsWith('/production/plans') ||
        path.startsWith('/production/batches') ||
        path.startsWith('/sales/dispatch') ||
        path.startsWith('/sales/purchase-invoices') ||
        path.startsWith('/sales/notes') ||
        path.startsWith('/sales/payments') ||
        path.startsWith('/sales/receipts') ||
        path.startsWith('/costing/expenses')
    ) {
        return ['modal-lg', 'sattva-modal-lg'];
    }

    return ['sattva-modal-standard'];
};

/**
 * Convert Active/Inactive <select name="status"> inside modal into the Reference "Active" checkbox
 */
window.normalizeModalStatusField = function (formEl) {
    if (!formEl) return;
    const statusSelect = formEl.querySelector('select[name="status"]');
    if (!statusSelect || statusSelect.dataset.keepSelect === '1' || formEl.dataset.keepStatusSelect === '1') return;

    const options = Array.from(statusSelect.options).map(o => o.value);
    if (options.length === 2 && options.includes('Active') && options.includes('Inactive')) {
        const isChecked = statusSelect.value !== 'Inactive';
        // Never select an enclosing .row or multi-field container; only target this single field's column/group
        const colWrapper = statusSelect.closest('[class*="col-"]');
        const mbWrapper = statusSelect.closest('.mb-3, .mb-4');
        let wrapper = statusSelect.parentElement;
        if (colWrapper && formEl.contains(colWrapper) && !colWrapper.classList.contains('row')) {
            wrapper = colWrapper;
        } else if (mbWrapper && formEl.contains(mbWrapper) && !mbWrapper.classList.contains('row') && !mbWrapper.querySelector('.row, [class*="col-"]')) {
            wrapper = mbWrapper;
        }
        if (wrapper && !wrapper.classList.contains('row')) {
            const cbId = 'modalActiveCheck_' + Math.floor(Math.random() * 100000);
            wrapper.innerHTML = `
                <input type="hidden" name="status" value="Inactive">
                <div class="form-check mt-2">
                    <input class="form-check-input" type="checkbox" name="status" value="Active" id="${cbId}" ${isChecked ? 'checked' : ''}>
                    <label class="form-check-label fw-semibold" for="${cbId}" style="text-transform: none !important; font-size: 14px !important;">Active</label>
                </div>
            `;
        }
    }
};

/**
 * Upgrade existing inline modals (#addPlantModal, #addWhModal, etc.) to match reference styling & AJAX submission
 */
window.upgradeInlineModals = function (root) {
    const scope = root || document;
    scope.querySelectorAll('.modal:not(#squareConfirmModal):not(#sattvaDynamicFormModal)').forEach(function (modalEl) {
        const dialog = modalEl.querySelector('.modal-dialog');
        const form = modalEl.querySelector('form');
        if (dialog) {
            dialog.classList.add('modal-dialog-centered', 'modal-dialog-scrollable');
            const hasMultiCols = modalEl.querySelector('.col-4, .col-md-4, .col-3, .col-md-3') || modalEl.querySelectorAll('.row .form-select').length >= 2;
            if (hasMultiCols && !dialog.classList.contains('modal-xl')) {
                dialog.classList.remove('sattva-modal-standard');
                dialog.classList.add('modal-lg', 'sattva-modal-lg');
            } else if (!dialog.classList.contains('modal-lg') && !dialog.classList.contains('modal-xl')) {
                dialog.classList.add('sattva-modal-standard');
            }
        }
        if (form) {
            form.classList.add('sattva-ajax-form');
            window.normalizeModalStatusField(form);
        }
    });
};

/**
 * Clear validation errors inside a form
 */
window.clearFormValidationErrors = function (form) {
    if (!form) return;
    const scope = form.closest('.modal-body') || form;
    scope.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));
    scope.querySelectorAll('.modal-field-error, .modal-general-error').forEach(el => el.remove());
};

/**
 * Render validation errors under each field inside the modal
 */
window.renderFormValidationErrors = function (form, errors, generalMessage) {
    window.clearFormValidationErrors(form);

    if (errors && typeof errors === 'object') {
        Object.keys(errors).forEach(function (fieldKey) {
            const messages = Array.isArray(errors[fieldKey]) ? errors[fieldKey] : [errors[fieldKey]];
            const firstMsg = messages[0];

            if (fieldKey === '_general') {
                generalMessage = firstMsg;
                return;
            }

            // Try exact name match or bracket notation
            const bracketName = fieldKey.includes('.')
                ? fieldKey.split('.').map((p, i) => (i === 0 ? p : `[${p}]`)).join('')
                : fieldKey;

            let field = form.querySelector(`[name="${fieldKey}"]:not([type="hidden"])`)
                || form.querySelector(`[name="${bracketName}"]:not([type="hidden"])`)
                || form.querySelector(`[name^="${fieldKey}["]:not([type="hidden"])`);

            if (field) {
                const whPicker = field.closest('.multi-wh-picker');
                if (whPicker) {
                    const whToggle = whPicker.querySelector('.multi-wh-toggle');
                    if (whToggle) {
                        whToggle.classList.add('is-invalid');
                        const errDiv = document.createElement('div');
                        errDiv.className = 'invalid-feedback d-block modal-field-error';
                        errDiv.textContent = firstMsg;
                        whPicker.parentElement.appendChild(errDiv);
                        return;
                    }
                }

                const pickerToggle = field.closest('.supplier-products-picker')?.querySelector('.supplier-products-toggle');
                if (pickerToggle) {
                    pickerToggle.classList.add('is-invalid');
                    const errDiv = document.createElement('div');
                    errDiv.className = 'invalid-feedback d-block modal-field-error';
                    errDiv.textContent = firstMsg;
                    field.closest('.supplier-products-picker').parentElement.appendChild(errDiv);
                    return;
                }

                field.classList.add('is-invalid');
                const errDiv = document.createElement('div');
                errDiv.className = 'invalid-feedback d-block modal-field-error';
                errDiv.textContent = firstMsg;

                const inputWrapper = field.closest('.position-relative, .input-group');
                if (inputWrapper && inputWrapper.parentElement) {
                    inputWrapper.parentElement.appendChild(errDiv);
                } else if (field.parentElement) {
                    field.parentElement.appendChild(errDiv);
                }
            }
        });
    }

    if (generalMessage) {
        const alertDiv = document.createElement('div');
        alertDiv.className = 'alert alert-danger py-2 px-3 small mb-3 modal-general-error';
        alertDiv.innerHTML = `<i class="bi bi-exclamation-circle-fill me-1"></i> ${generalMessage}`;
        const modalBody = form.closest('.modal')?.querySelector('.modal-body') || form;
        modalBody.prepend(alertDiv);
    }
};

/**
 * Refresh the list page table in-place after modal save
 */
window.refreshCurrentListView = async function (fallbackRedirectUrl) {
    let targetUrl = window.location.href;
    if (window.isModalEligibleFormUrl(targetUrl)) {
        try {
            const u = new URL(targetUrl, window.location.origin);
            const cleanPath = u.pathname.replace(/\/+$/, '').replace(/\/(create|\d+\/edit)$/, '');
            targetUrl = fallbackRedirectUrl || (u.origin + cleanPath);
        } catch (e) {
            targetUrl = fallbackRedirectUrl || targetUrl.replace(/\/(create|\d+\/edit)(\?.*)?$/, '');
        }
    }

    if (typeof window.clearMasterFragmentCache === 'function') {
        window.clearMasterFragmentCache();
    }

    const reqHeaders = { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' };
    if (window.isMastersRoutePath(targetUrl)) {
        reqHeaders['X-Sattva-Master-Refresh'] = '1';
    }

    try {
        const res = await fetch(targetUrl, {
            headers: reqHeaders,
            credentials: 'same-origin',
        });
        if (res.ok) {
            const html = await res.text();
            const parser = new DOMParser();
            const doc = parser.parseFromString(html, 'text/html');
            const newMain = doc.querySelector('.main-content');
            const currentMain = document.querySelector('.main-content');
            const freshToken = doc.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
            if (freshToken) {
                window.syncCsrfToken(freshToken);
            }

            if (newMain && currentMain) {
                // Preserve toast container while updating main content
                const toastContainer = document.getElementById('globalToastContainer');
                Array.from(currentMain.children).forEach(child => {
                    if (child.id !== 'globalToastContainer') {
                        child.remove();
                    }
                });
                Array.from(newMain.children).forEach(child => {
                    if (child.id !== 'globalToastContainer') {
                        currentMain.appendChild(child);
                    }
                });
                if (window.location.href !== targetUrl) {
                    window.history.pushState({}, doc.title || document.title, targetUrl);
                }
                window.upgradeInlineModals(currentMain);
                if (typeof window.initMultiWarehousePickers === 'function') {
                    window.initMultiWarehousePickers(currentMain);
                }
                return;
            }
        }
    } catch (err) {
        console.error('List refresh fallback:', err);
    }

    window.location.href = fallbackRedirectUrl || targetUrl;
};

/**
 * Submit a modal form via AJAX with FormData (supporting file uploads & field validation errors)
 */
window.submitModalFormAjax = async function (form) {
    if (!form) return;

    const methodOverride = form.querySelector('input[name="_method"]')?.value?.toUpperCase() || '';
    const isEdit = methodOverride === 'PUT' || methodOverride === 'PATCH' || form.dataset.isEdit === '1';

    // Show Square Confirmation Banner ("Do you want to update this?") ABOVE the form modal on Edit
    if (isEdit && form.dataset.editConfirmed !== '1' && form.dataset.skipConfirm !== '1') {
        const confirmTitle = form.dataset.confirmTitle || 'Do you want to update this?';
        window.confirmEdit(confirmTitle, form);
        return;
    }
    delete form.dataset.editConfirmed;
    delete form.dataset.skipConfirm;

    const isSaveAndNew = form.dataset.saveAndNew === '1';
    const saveAndNewReloadUrl = form.dataset.saveAndNewUrl || '';
    delete form.dataset.saveAndNew;

    window.clearFormValidationErrors(form);

    const modalEl = form.closest('.modal');
    const modalFooter = modalEl?.querySelector('.modal-footer');
    const submitBtn = modalEl?.querySelector('#sattvaDynamicFormModalSubmitBtn, .modal-footer button[type="submit"], .modal-footer .btn-save, .modal-footer .btn-primary-sattva');
    const saveAndNewBtn = modalFooter?.querySelector('[data-save-and-new-btn="1"]');
    const extraBtns = modalFooter ? Array.from(modalFooter.querySelectorAll('.sattva-dynamic-extra-btn')) : [];
    const activeSpinnerBtn = (isSaveAndNew && saveAndNewBtn) ? saveAndNewBtn : submitBtn;
    const originalBtnHtml = activeSpinnerBtn ? activeSpinnerBtn.innerHTML : null;

    if (submitBtn) submitBtn.disabled = true;
    extraBtns.forEach(btn => { btn.disabled = true; });
    if (activeSpinnerBtn) {
        activeSpinnerBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving...';
    }

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const formData = new FormData(form);
    if (csrfToken) {
        formData.set('_token', csrfToken);
    }

    try {
        let res = await fetch(form.action, {
            method: 'POST',
            body: formData,
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
        });

        if (res.status === 419) {
            const info = await window.refreshCsrfToken();
            if (info && info.authenticated === false) {
                window.location.href = '/login';
                return;
            }
            if (info && info.token) {
                formData.set('_token', info.token);
                res = await fetch(form.action, {
                    method: 'POST',
                    body: formData,
                    credentials: 'same-origin',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': info.token,
                    },
                });
            }
        }

        let data = {};
        try {
            data = await res.json();
        } catch (e) {
            data = {};
        }

        if (res.status === 419 && data.redirect) {
            window.location.href = data.redirect;
            return;
        }

        if (res.status === 422 || (!res.ok && data.errors)) {
            window.renderFormValidationErrors(form, data.errors || {}, data.message);
            return;
        }

        if (!res.ok) {
            window.renderFormValidationErrors(form, {}, data.message || 'An error occurred while saving.');
            return;
        }

        if (isSaveAndNew && modalEl) {
            window.showSattvaToast(data.message || 'Saved successfully.', 'success');
            await window.refreshCurrentListView(data.redirect);
            const reloadUrl = saveAndNewReloadUrl || data.redirect;
            if (reloadUrl) {
                await window.openUrlInFormModal(reloadUrl);
            }
            return;
        }

        // Success: close modal, show toast, refresh list
        if (modalEl) {
            const bsModal = bootstrap.Modal.getInstance(modalEl);
            if (bsModal) bsModal.hide();
        }

        window.showSattvaToast(data.message || 'Saved successfully.', 'success');
        await window.refreshCurrentListView(data.redirect);
    } catch (error) {
        window.renderFormValidationErrors(form, {}, 'Network error. Please try again.');
    } finally {
        if (activeSpinnerBtn && originalBtnHtml !== null) {
            activeSpinnerBtn.innerHTML = originalBtnHtml;
        }
        if (submitBtn) submitBtn.disabled = false;
        extraBtns.forEach(btn => { btn.disabled = false; });
    }
};

/**
 * Intercept form submit inside any modal (except #squareConfirmModal)
 */
document.addEventListener('submit', function (e) {
    const form = e.target;
    if (!form || form.id === 'modalConfirmForm' || form.id === 'logoutForm') return;

    // Only intercept POST/PUT/PATCH forms inside a form modal
    const modalEl = form.closest('.modal:not(#squareConfirmModal)');
    if (!modalEl) return;

    const method = (form.getAttribute('method') || 'GET').toUpperCase();
    if (method === 'GET') return;

    e.preventDefault();
    window.submitModalFormAjax(form);
});

/**
 * Mount a fetched or direct /create or /edit form into #sattvaDynamicFormModal
 */
window.setupDynamicModalForm = function (modalEl, mainContent, form, url, executeScripts) {
    const titleEl = document.getElementById('sattvaDynamicFormModalTitle');
    const bodyEl = document.getElementById('sattvaDynamicFormModalBody');
    const submitBtn = document.getElementById('sattvaDynamicFormModalSubmitBtn');
    const modalFooter = document.getElementById('sattvaDynamicFormModalFooter');

    const isEdit = url.replace(/\/+$/, '').endsWith('/edit')
        || !!form.querySelector('input[name="_method"][value="PUT"], input[name="_method"][value="PATCH"]');
    form.dataset.isEdit = isEdit ? '1' : '0';
    form.classList.add('sattva-ajax-form');

    if (modalFooter) {
        modalFooter.querySelectorAll('.sattva-dynamic-extra-btn').forEach(b => b.remove());
    }

    // Locate the form's bottom Cancel/Save bar before removing it so we never match in-body buttons like "+ Add Level"
    const bottomBars = Array.from(form.querySelectorAll('.d-flex.justify-content-end, .d-flex.justify-content-between.pt-3'));
    let lastBar = null;
    for (let i = bottomBars.length - 1; i >= 0; i--) {
        if (bottomBars[i].querySelector('a.btn, button[type="submit"], button.btn-primary-sattva, button[data-primary-submit="1"]')) {
            lastBar = bottomBars[i];
            break;
        }
    }

    const actionScope = lastBar || form;
    const innerSubmitBtn = actionScope.querySelector('button[data-primary-submit="1"]')
        || (lastBar ? lastBar.querySelector('button[type="submit"]:not([data-draft-btn]):not([data-save-and-new-btn]), button.btn-primary-sattva:not([data-draft-btn]):not([data-save-and-new-btn])') : null)
        || form.querySelector('button[type="submit"]:not([data-draft-btn]):not([data-save-and-new-btn])');
    const innerDraftBtn = actionScope.querySelector('button[data-draft-btn="1"]');
    const innerSaveAndNewBtn = actionScope.querySelector('button[data-save-and-new-btn="1"]');

    const submitLabel = innerSubmitBtn ? innerSubmitBtn.textContent.trim() : (isEdit ? 'Save Changes' : 'Save');
    const submitActionName = innerSubmitBtn?.getAttribute('name') || '';
    const submitActionValue = innerSubmitBtn?.getAttribute('value') || '';
    const submitConfirmTitle = innerSubmitBtn?.dataset?.confirmTitle || form.dataset.confirmTitle || '';

    const draftHtml = innerDraftBtn ? innerDraftBtn.innerHTML : '';
    const draftActionName = innerDraftBtn?.getAttribute('name') || '';
    const draftActionValue = innerDraftBtn?.getAttribute('value') || '';

    const saveAndNewHtml = innerSaveAndNewBtn ? innerSaveAndNewBtn.innerHTML : '';
    const saveAndNewActionName = innerSaveAndNewBtn?.getAttribute('name') || '';
    const saveAndNewActionValue = innerSaveAndNewBtn?.getAttribute('value') || 'save_and_new';

    if (lastBar) {
        lastBar.remove();
    }

    window.normalizeModalStatusField(form);

    const inlineScripts = (executeScripts && mainContent)
        ? Array.from(mainContent.querySelectorAll('script'))
            .filter(function (s) { return !s.src; })
            .map(function (s) { return s.textContent; })
        : [];

    bodyEl.innerHTML = '';
    bodyEl.scrollTop = 0;
    bodyEl.appendChild(form);

    if (inlineScripts.length) {
        // Collect inline scripts BEFORE moving <form> out of mainContent so scripts inside <form> also run
        inlineScripts.forEach(function (code) {
            const newScript = document.createElement('script');
            newScript.textContent = code;
            bodyEl.appendChild(newScript);
        });
    }
    if (window.initUomPrecisionInputs) {
        window.initUomPrecisionInputs(bodyEl);
    }

    window.clearAntiAutofillFields(bodyEl);
    if (typeof window.initMultiWarehousePickers === 'function') {
        window.initMultiWarehousePickers(bodyEl);
    }
    if (typeof window.syncWarehouseFormStates === 'function') {
        window.syncWarehouseFormStates(bodyEl);
    }
    if (typeof window.recalcLocationStructure === 'function') {
        window.recalcLocationStructure(form);
    }

    function setFormHiddenField(targetForm, fieldName, fieldValue) {
        if (!targetForm || !fieldName) return;
        let inp = targetForm.querySelector(`input[type="hidden"][name="${fieldName}"]`)
            || targetForm.querySelector(`input[name="${fieldName}"]`);
        if (!inp) {
            inp = document.createElement('input');
            inp.type = 'hidden';
            inp.name = fieldName;
            targetForm.appendChild(inp);
        }
        inp.value = fieldValue;
    }

    if (innerDraftBtn && modalFooter && submitBtn) {
        const draftBtnClone = document.createElement('button');
        draftBtnClone.type = 'button';
        draftBtnClone.className = 'btn btn-outline-success sattva-dynamic-extra-btn';
        draftBtnClone.style.height = '42px';
        draftBtnClone.style.borderRadius = '12px';
        draftBtnClone.style.fontWeight = '600';
        draftBtnClone.innerHTML = draftHtml;
        draftBtnClone.onclick = function () {
            const activeForm = bodyEl.querySelector('form');
            if (!activeForm) return;
            delete activeForm.dataset.saveAndNew;
            if (draftActionName) {
                setFormHiddenField(activeForm, draftActionName, draftActionValue);
            } else {
                const actionInp = activeForm.querySelector('input[name="save_action"]');
                if (actionInp) actionInp.value = 'draft';
            }
            activeForm.dataset.skipConfirm = '1';
            if (typeof activeForm.reportValidity === 'function' && !activeForm.reportValidity()) {
                return;
            }
            window.submitModalFormAjax(activeForm);
        };
        modalFooter.insertBefore(draftBtnClone, submitBtn);
    }

    if (innerSaveAndNewBtn && modalFooter && submitBtn) {
        const saveNewBtnClone = document.createElement('button');
        saveNewBtnClone.type = 'button';
        saveNewBtnClone.dataset.saveAndNewBtn = '1';
        saveNewBtnClone.className = 'btn btn-outline-success sattva-dynamic-extra-btn';
        saveNewBtnClone.style.height = '42px';
        saveNewBtnClone.style.borderRadius = '12px';
        saveNewBtnClone.style.fontWeight = '600';
        saveNewBtnClone.innerHTML = saveAndNewHtml;
        saveNewBtnClone.onclick = function () {
            const activeForm = bodyEl.querySelector('form');
            if (!activeForm) return;
            if (saveAndNewActionName) {
                setFormHiddenField(activeForm, saveAndNewActionName, saveAndNewActionValue);
            } else {
                setFormHiddenField(activeForm, 'save_action', 'save_and_new');
            }
            activeForm.dataset.skipConfirm = '1';
            if (typeof activeForm.reportValidity === 'function' && !activeForm.reportValidity()) {
                return;
            }
            activeForm.dataset.saveAndNew = '1';
            activeForm.dataset.saveAndNewUrl = url;
            window.submitModalFormAjax(activeForm);
        };
        modalFooter.insertBefore(saveNewBtnClone, submitBtn);
    }

    if (submitBtn) {
        submitBtn.classList.remove('d-none');
        submitBtn.textContent = submitLabel || 'Save';
        submitBtn.onclick = function () {
            const activeForm = bodyEl.querySelector('form');
            if (!activeForm) return;
            delete activeForm.dataset.saveAndNew;
            if (submitActionName) {
                setFormHiddenField(activeForm, submitActionName, submitActionValue);
            } else {
                const actionInp = activeForm.querySelector('input[name="save_action"]');
                if (actionInp && innerDraftBtn) actionInp.value = 'finalize';
            }

            if (submitConfirmTitle) {
                activeForm.dataset.confirmTitle = submitConfirmTitle;
            } else if (innerDraftBtn && activeForm.dataset.isEdit === '1' && activeForm.querySelector('#materialSaveActionInput')) {
                activeForm.dataset.confirmTitle = 'Do you want to finalize this material?';
            } else {
                delete activeForm.dataset.confirmTitle;
            }

            if (typeof activeForm.reportValidity === 'function' && !activeForm.reportValidity()) {
                return;
            }
            window.submitModalFormAjax(activeForm);
        };
    }

    if (titleEl && !titleEl.textContent.trim()) {
        titleEl.textContent = 'Form';
    }
};

window._sattvaModalPrefetch = window._sattvaModalPrefetch || new Map();

/**
 * Open a /create or /edit URL inside the reusable #sattvaDynamicFormModal component
 */
window.openUrlInFormModal = async function (url) {
    const modalEl = document.getElementById('sattvaDynamicFormModal');
    if (!modalEl) {
        window.location.href = url;
        return;
    }

    const dialogEl = modalEl.querySelector('.modal-dialog');
    const titleEl = document.getElementById('sattvaDynamicFormModalTitle');
    const bodyEl = document.getElementById('sattvaDynamicFormModalBody');
    const submitBtn = document.getElementById('sattvaDynamicFormModalSubmitBtn');
    const modalFooter = document.getElementById('sattvaDynamicFormModalFooter');

    delete modalEl.dataset.viewMode;

    // Configure modal size
    dialogEl.classList.remove('modal-lg', 'modal-xl', 'sattva-modal-standard', 'sattva-modal-lg', 'sattva-modal-xl', 'product-master-modal');
    window.resolveModalSizeClasses(url).forEach(cls => dialogEl.classList.add(cls));

    if (modalFooter) {
        modalFooter.querySelectorAll('.sattva-dynamic-extra-btn').forEach(b => b.remove());
    }
    if (submitBtn) {
        submitBtn.onclick = null;
    }

    const reqSeq = (window._sattvaModalReqSeq = (window._sattvaModalReqSeq || 0) + 1);
    const bsModal = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);

    try {
        const resHtml = await window.fetchModalFormHtml(url);
        if (window._sattvaModalReqSeq !== reqSeq) return;

        if (!resHtml.ok) {
            titleEl.textContent = 'Error';
            bodyEl.innerHTML = `<div class="alert alert-danger mb-0">Unable to load form (HTTP ${resHtml.status}).</div>`;
            if (submitBtn) submitBtn.classList.add('d-none');
            if (!modalEl.classList.contains('show')) bsModal.show();
            return;
        }

        const parser = new DOMParser();
        const doc = parser.parseFromString(resHtml.html, 'text/html');

        const mainContent = doc.querySelector('.main-content') || doc.body;
        const pageTitle = mainContent.querySelector('.page-title, h2, h1')?.textContent?.trim()
            || doc.title.replace(/\s*-\s*Sattva Botanical.*$/i, '').trim()
            || 'Form';

        const form = mainContent.querySelector('form');
        if (!form) {
            titleEl.textContent = pageTitle;
            bodyEl.innerHTML = mainContent.innerHTML;
            if (submitBtn) submitBtn.classList.add('d-none');
            if (!modalEl.classList.contains('show')) bsModal.show();
            return;
        }

        titleEl.textContent = pageTitle;
        window.setupDynamicModalForm(modalEl, mainContent, form, url, true);
        if (!modalEl.classList.contains('show')) bsModal.show();
    } catch (err) {
        if (window._sattvaModalReqSeq !== reqSeq) return;
        titleEl.textContent = 'Error';
        bodyEl.innerHTML = '<div class="alert alert-danger mb-0">Failed to load form content.</div>';
        if (submitBtn) submitBtn.classList.add('d-none');
        if (!modalEl.classList.contains('show')) bsModal.show();
    }
};

/**
 * Open a Masters detail (/masters/{resource}/{id}) URL inside #sattvaDynamicFormModal
 */
window.openUrlInViewModal = async function (url) {
    const modalEl = document.getElementById('sattvaDynamicFormModal');
    if (!modalEl) {
        window.location.href = url;
        return;
    }

    const dialogEl = modalEl.querySelector('.modal-dialog');
    const titleEl = document.getElementById('sattvaDynamicFormModalTitle');
    const bodyEl = document.getElementById('sattvaDynamicFormModalBody');
    const submitBtn = document.getElementById('sattvaDynamicFormModalSubmitBtn');
    const modalFooter = document.getElementById('sattvaDynamicFormModalFooter');

    modalEl.dataset.viewMode = '1';

    dialogEl.classList.remove('modal-lg', 'modal-xl', 'sattva-modal-standard', 'sattva-modal-lg', 'sattva-modal-xl', 'product-master-modal');
    const sizeClasses = window.resolveModalSizeClasses(url);
    if (sizeClasses.includes('modal-xl')) {
        sizeClasses.forEach(cls => dialogEl.classList.add(cls));
    } else {
        dialogEl.classList.add('modal-lg', 'sattva-modal-lg');
    }

    if (modalFooter) {
        modalFooter.querySelectorAll('.sattva-dynamic-extra-btn').forEach(b => b.remove());
    }
    if (submitBtn) {
        submitBtn.onclick = null;
        submitBtn.classList.add('d-none');
    }

    const reqSeq = (window._sattvaModalReqSeq = (window._sattvaModalReqSeq || 0) + 1);
    const bsModal = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);

    try {
        const resHtml = await window.fetchModalFormHtml(url);
        if (window._sattvaModalReqSeq !== reqSeq) return;

        if (!resHtml.ok) {
            titleEl.textContent = 'Error';
            bodyEl.innerHTML = `<div class="alert alert-danger mb-0">Unable to load details (HTTP ${resHtml.status}).</div>`;
            if (!modalEl.classList.contains('show')) bsModal.show();
            return;
        }

        const parser = new DOMParser();
        const doc = parser.parseFromString(resHtml.html, 'text/html');
        const mainContent = doc.querySelector('.main-content') || doc.body;
        const pageTitle = mainContent.querySelector('.page-title, h2, h1')?.textContent?.trim()
            || doc.title.replace(/\s*-\s*Sattva Botanical.*$/i, '').trim()
            || 'Details';

        const inlineScripts = Array.from(mainContent.querySelectorAll('script'))
            .filter(s => !s.src)
            .map(s => s.textContent);
        mainContent.querySelectorAll('script').forEach(s => s.remove());

        titleEl.textContent = pageTitle;
        bodyEl.innerHTML = '';
        bodyEl.scrollTop = 0;

        Array.from(mainContent.children).forEach(child => {
            if (child.id !== 'globalToastContainer') {
                bodyEl.appendChild(child);
            }
        });

        // Wire inner "Back" index buttons inside View modal to dismiss the modal cleanly
        bodyEl.querySelectorAll('a[href]').forEach(a => {
            try {
                const targetPath = new URL(a.getAttribute('href'), window.location.origin).pathname.replace(/\/+$/, '');
                if (/^\/masters\/[^/]+$/.test(targetPath) && (a.classList.contains('btn-outline-secondary') || a.classList.contains('btn-light') || /back/i.test(a.textContent || ''))) {
                    a.addEventListener('click', function (ev) {
                        ev.preventDefault();
                        bsModal.hide();
                    });
                }
            } catch (err) {
                // ignore malformed href
            }
        });

        if (inlineScripts.length) {
            inlineScripts.forEach(code => {
                const s = document.createElement('script');
                s.textContent = code;
                bodyEl.appendChild(s);
            });
        }

        if (typeof window.initMultiWarehousePickers === 'function') {
            window.initMultiWarehousePickers(bodyEl);
        }

        if (!modalEl.classList.contains('show')) bsModal.show();
    } catch (err) {
        if (window._sattvaModalReqSeq !== reqSeq) return;
        titleEl.textContent = 'Error';
        bodyEl.innerHTML = '<div class="alert alert-danger mb-0">Failed to load record details.</div>';
        if (!modalEl.classList.contains('show')) bsModal.show();
    }
};

window.clearModalPrefetchCache = function () {
    window._sattvaModalPrefetch.clear();
};

if (typeof window.refreshCurrentListView === 'function') {
    const _origRefreshListView = window.refreshCurrentListView;
    window.refreshCurrentListView = async function () {
        window.clearModalPrefetchCache();
        return _origRefreshListView.apply(this, arguments);
    };
}

window.fetchModalFormHtml = function (url) {
    const cache = window._sattvaModalPrefetch;
    const isDynamicRecord = /\/\d+(?:\/edit)?(?:\?|$)/i.test(url);
    const ttlMs = isDynamicRecord ? 4000 : 15000;
    const existing = cache.get(url);

    if (existing && (Date.now() - existing.ts) < ttlMs) {
        if (isDynamicRecord) {
            cache.delete(url);
        }
        return existing.promise;
    }

    const entry = { ts: Date.now(), promise: null, done: false };
    const promise = fetch(url, {
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'X-Sattva-Modal': '1',
            'Accept': 'text/html',
        },
        credentials: 'same-origin',
    }).then(async function (res) {
        entry.done = true;
        if (!res.ok) {
            cache.delete(url);
            return { ok: false, status: res.status, html: '' };
        }
        const html = await res.text();
        return { ok: true, status: res.status, html: html };
    }).catch(function (err) {
        cache.delete(url);
        throw err;
    });

    entry.promise = promise;
    cache.set(url, entry);
    return promise;
};

function triggerModalLinkPrefetch(e) {
    const link = e.target && e.target.closest ? e.target.closest('a[href]') : null;
    if (!link || link.closest('.navbar, .sidebar')) return;
    const href = link.getAttribute('href');
    const isFormUrl = window.isModalEligibleFormUrl(href);
    const isMasterViewUrl = !isFormUrl && typeof window.isMastersShowUrl === 'function' && window.isMastersShowUrl(href);
    if (!isFormUrl && !isMasterViewUrl) return;

    const absUrl = link.href;
    const existing = window._sattvaModalPrefetch.get(absUrl);
    if (existing && (Date.now() - existing.ts) < 4000) return;

    window.fetchModalFormHtml(absUrl).catch(function () {});
}

document.addEventListener('pointerdown', triggerModalLinkPrefetch, { passive: true });
document.addEventListener('mouseover', triggerModalLinkPrefetch, { passive: true });
document.addEventListener('focusin', triggerModalLinkPrefetch, { passive: true });
document.addEventListener('submit', function () {
    window.clearModalPrefetchCache();
}, true);

/**
 * Intercept clicks on Add (/create), Edit (/edit), and Masters View (/{id}) links
 */
document.addEventListener('click', function (e) {
    const link = e.target.closest('a[href]');
    if (!link) return;
    if (e.ctrlKey || e.metaKey || e.shiftKey || link.target === '_blank' || link.hasAttribute('download')) return;
    if (link.hasAttribute('data-no-modal') || link.closest('#sattvaDynamicFormModalFooter, .modal-footer')) return;

    const href = link.getAttribute('href');
    if (window.isModalEligibleFormUrl(href)) {
        e.preventDefault();
        window.openUrlInFormModal(link.href);
        return;
    }

    if (!link.closest('.navbar, .sidebar') && typeof window.isMastersShowUrl === 'function' && window.isMastersShowUrl(href)) {
        e.preventDefault();
        window.openUrlInViewModal(link.href);
    }
});

/**
 * When a user directly visits a modal-eligible /create or /edit URL in the browser,
 * load the index list behind it and open the form inside #sattvaDynamicFormModal
 */
window.handleDirectCreateOrEditUrlVisit = async function () {
    const currentPath = window.location.pathname.replace(/\/+$/, '');
    if (!window.isModalEligibleFormUrl(window.location.href)) return;

    const mainContent = document.querySelector('.main-content');
    const form = mainContent?.querySelector('form');
    if (!form) return;

    const modalEl = document.getElementById('sattvaDynamicFormModal');
    if (!modalEl) return;

    const dialogEl = modalEl.querySelector('.modal-dialog');
    const titleEl = document.getElementById('sattvaDynamicFormModalTitle');

    dialogEl.classList.remove('modal-lg', 'modal-xl', 'sattva-modal-standard', 'sattva-modal-lg', 'sattva-modal-xl', 'product-master-modal');
    window.resolveModalSizeClasses(currentPath).forEach(cls => dialogEl.classList.add(cls));

    const pageTitle = mainContent.querySelector('.page-title, h2, h1')?.textContent?.trim() || 'Form';
    titleEl.textContent = pageTitle;

    const backLink = mainContent.querySelector('a[href]')?.getAttribute('href')
        || currentPath.replace(/\/(create|\d+\/edit)$/, '');

    window.setupDynamicModalForm(modalEl, mainContent, form, currentPath, false);

    const bsModal = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
    bsModal.show();

    // Load the list page in the background behind the opened modal
    if (backLink && backLink !== window.location.href) {
        await window.refreshCurrentListView(backLink);
    }
};

// ============================================================================
// CUSTOM CONTAINED SELECT DROPDOWN ENGINE
// Keeps all .form-select dropdown menus strictly below the select box ("square box")
// with exact matching width so they never overflow outside the box or modal.
// ============================================================================
(function () {
    let activeSelect = null;
    let activeMenu = null;
    let lastMousedownTime = 0;

    function closeSattvaSelectMenu(restoreFocus = false) {
        const prevSelect = activeSelect;
        if (activeSelect) {
            activeSelect.classList.remove('sattva-select-open');
            activeSelect = null;
        }
        if (activeMenu) {
            activeMenu.remove();
            activeMenu = null;
        }
        if (restoreFocus && prevSelect && document.body.contains(prevSelect)) {
            prevSelect.focus({ preventScroll: true });
        }
    }

    function selectCustomOption(targetSelect, idx, value) {
        if (targetSelect) {
            targetSelect.selectedIndex = idx;
            targetSelect.value = value;
            if (targetSelect.options[idx]) {
                targetSelect.options[idx].selected = true;
            }
        }
        closeSattvaSelectMenu(true);
        if (!targetSelect) return;
        targetSelect.dispatchEvent(new Event('input', { bubbles: true }));
        targetSelect.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function positionSattvaSelectMenu() {
        if (!activeSelect || !activeMenu) return;
        if (!document.body.contains(activeSelect)) {
            closeSattvaSelectMenu();
            return;
        }

        const rect = activeSelect.getBoundingClientRect();
        if (rect.width === 0 && rect.height === 0) {
            closeSattvaSelectMenu();
            return;
        }

        const boxWidth = Math.round(rect.width);
        const topPos = Math.round(rect.bottom + 2);
        const modalContent = activeSelect.closest('.modal-content');
        const containerRect = modalContent
            ? modalContent.getBoundingClientRect()
            : { left: 8, right: window.innerWidth - 8, bottom: window.innerHeight - 12 };
        const containerWidth = modalContent
            ? (containerRect.right - containerRect.left)
            : window.innerWidth;
        const maxAllowedWidth = Math.max(boxWidth, Math.floor(containerWidth - 24));

        activeMenu.style.width = 'max-content';
        activeMenu.style.minWidth = boxWidth + 'px';
        activeMenu.style.maxWidth = Math.min(560, maxAllowedWidth) + 'px';

        const menuWidth = Math.ceil(activeMenu.getBoundingClientRect().width || boxWidth);
        const minLeft = Math.round((modalContent ? containerRect.left : 0) + 12);
        const maxLeft = Math.round((modalContent ? containerRect.right : window.innerWidth) - menuWidth - 12);
        const desiredLeft = Math.round(rect.left);
        const leftPos = Math.max(minLeft, Math.min(desiredLeft, Math.max(minLeft, maxLeft)));

        activeMenu.style.left = leftPos + 'px';
        activeMenu.style.top = topPos + 'px';

        if (modalContent) {
            const availInsideModal = Math.floor(containerRect.bottom - topPos - 8);
            activeMenu.style.maxHeight = Math.max(120, Math.min(260, availInsideModal)) + 'px';
        } else {
            const availViewport = Math.floor(window.innerHeight - topPos - 12);
            activeMenu.style.maxHeight = Math.max(120, Math.min(280, availViewport)) + 'px';
        }
    }

    function openSattvaSelectMenu(selectEl) {
        if (!selectEl || selectEl.disabled) return;
        closeSattvaSelectMenu();

        // If inside a scrollable modal body and too close to its bottom edge, scroll down slightly so menu has room below the box
        const modalBody = selectEl.closest('.modal-body');
        if (modalBody && modalBody.scrollHeight > modalBody.clientHeight) {
            const selRect = selectEl.getBoundingClientRect();
            const bodyRect = modalBody.getBoundingClientRect();
            const spaceBelow = bodyRect.bottom - selRect.bottom;
            if (spaceBelow < 160) {
                modalBody.scrollTop += (160 - spaceBelow);
            }
        }

        activeSelect = selectEl;
        activeSelect.classList.add('sattva-select-open');

        const menu = document.createElement('div');
        menu.className = 'sattva-custom-select-menu';
        menu.setAttribute('role', 'listbox');
        // Prevent Bootstrap Modal FocusTrap on document from stealing focus away from the search input
        menu.addEventListener('focusin', function (e) {
            e.stopPropagation();
        });

        const visibleOptions = Array.from(selectEl.options).filter(opt => !opt.hidden);
        const hasRemoteSearch = typeof selectEl._sattvaRemoteSearch === 'function';
        const showSearch = hasRemoteSearch
            || selectEl.dataset.searchable === '1'
            || (selectEl.dataset.searchable !== '0' && visibleOptions.length > 5);

        let searchInput = null;
        let emptyEl = null;

        if (showSearch) {
            const searchWrap = document.createElement('div');
            searchWrap.className = 'sattva-custom-select-search-wrap';
            searchInput = document.createElement('input');
            searchInput.type = 'text';
            searchInput.className = 'sattva-custom-select-search';
            searchInput.placeholder = hasRemoteSearch ? 'Type to search...' : 'Search...';
            searchInput.autocomplete = 'off';

            searchInput.addEventListener('mousedown', function (e) {
                e.stopPropagation();
            });
            searchInput.addEventListener('click', function (e) {
                e.stopPropagation();
                searchInput.focus({ preventScroll: true });
            });

            searchWrap.appendChild(searchInput);
            menu.appendChild(searchWrap);
        }

        const optionsHost = document.createElement('div');
        menu.appendChild(optionsHost);

        function renderOptionNodes(highlightQuery = '') {
            optionsHost.innerHTML = '';
            let renderedCount = 0;
            Array.from(selectEl.options).forEach(function (opt, idx) {
                if (opt.hidden) return;
                const item = document.createElement('div');
                item.className = 'sattva-custom-select-option';
                item.setAttribute('role', 'option');
                item.dataset.index = String(idx);
                item.dataset.value = opt.value;
                item.textContent = opt.text;

                if (opt.disabled) {
                    item.classList.add('is-disabled');
                }
                if (idx === selectEl.selectedIndex) {
                    item.classList.add('is-selected');
                }

                item.addEventListener('mousedown', function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    if (opt.disabled) return;
                    selectCustomOption(activeSelect, idx, opt.value);
                });

                item.addEventListener('click', function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    if (opt.disabled || !activeMenu || !activeSelect) return;
                    selectCustomOption(activeSelect, idx, opt.value);
                });

                optionsHost.appendChild(item);
                renderedCount++;
            });

            if (emptyEl) {
                emptyEl.classList.toggle('d-none', renderedCount > 0);
            }
            if (highlightQuery) {
                const firstEnabled = optionsHost.querySelector('.sattva-custom-select-option:not(.is-disabled)');
                if (firstEnabled) firstEnabled.classList.add('is-highlighted');
            }
        }

        if (showSearch && searchInput) {
            emptyEl = document.createElement('div');
            emptyEl.className = 'sattva-custom-select-empty d-none';
            emptyEl.textContent = 'No matching options';
            menu.appendChild(emptyEl);
        }

        renderOptionNodes();

        if (showSearch && searchInput) {
            const getVisibleEnabledItems = () => Array.from(optionsHost.querySelectorAll('.sattva-custom-select-option:not(.is-disabled)'))
                .filter(el => el.style.display !== 'none');

            function filterLoadedOptionsLocally(q) {
                let visibleCount = 0;
                optionsHost.querySelectorAll('.sattva-custom-select-option').forEach(function (optEl) {
                    optEl.classList.remove('is-highlighted');
                    const txt = (optEl.textContent || '').toLowerCase();
                    const matches = !q || txt.includes(q);
                    optEl.style.display = matches ? '' : 'none';
                    if (matches) visibleCount++;
                });
                if (emptyEl) {
                    emptyEl.classList.toggle('d-none', visibleCount > 0);
                }
                if (q) {
                    const firstMatch = getVisibleEnabledItems()[0];
                    if (firstMatch) firstMatch.classList.add('is-highlighted');
                }
            }

            let remoteTimer = null;
            let remoteSeq = 0;

            searchInput.addEventListener('input', function () {
                const rawQ = this.value.trim();
                const q = rawQ.toLowerCase();
                filterLoadedOptionsLocally(q);

                if (hasRemoteSearch) {
                    if (remoteTimer) clearTimeout(remoteTimer);
                    const curSeq = ++remoteSeq;
                    remoteTimer = setTimeout(async function () {
                        try {
                            await selectEl._sattvaRemoteSearch(rawQ);
                            if (activeMenu !== menu || activeSelect !== selectEl || curSeq !== remoteSeq) return;
                            renderOptionNodes(q);
                            positionSattvaSelectMenu();
                        } catch (err) {
                            // keep locally filtered view if aborted or errored
                        }
                    }, 180);
                }
            });

            searchInput.addEventListener('keydown', function (e) {
                if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                    e.preventDefault();
                    e.stopPropagation();
                    const items = getVisibleEnabledItems();
                    if (!items.length) return;
                    const curIdx = items.findIndex(el => el.classList.contains('is-highlighted'));
                    items.forEach(el => el.classList.remove('is-highlighted'));
                    const nextIdx = e.key === 'ArrowDown'
                        ? (curIdx + 1) % items.length
                        : (curIdx <= 0 ? items.length - 1 : curIdx - 1);
                    items[nextIdx].classList.add('is-highlighted');
                    items[nextIdx].scrollIntoView({ block: 'nearest' });
                } else if (e.key === 'Enter') {
                    e.preventDefault();
                    e.stopPropagation();
                    const targetItem = optionsHost.querySelector('.sattva-custom-select-option.is-highlighted:not(.is-disabled)')
                        || getVisibleEnabledItems()[0];
                    if (targetItem) {
                        selectCustomOption(activeSelect, Number(targetItem.dataset.index), targetItem.dataset.value);
                    }
                } else if (e.key === 'Escape') {
                    e.preventDefault();
                    e.stopPropagation();
                    closeSattvaSelectMenu(true);
                }
            });
        }

        // Mount inside the enclosing Bootstrap .modal (outside .modal-dialog) so Modal FocusTrap allows search input focus
        const hostModal = selectEl.closest('.modal');
        activeMenu = menu;
        (hostModal || document.body).appendChild(menu);
        positionSattvaSelectMenu();

        if (showSearch && searchInput) {
            requestAnimationFrame(() => searchInput.focus({ preventScroll: true }));
            setTimeout(() => {
                if (activeMenu === menu && document.activeElement !== searchInput) {
                    searchInput.focus({ preventScroll: true });
                }
            }, 30);
        }

        const selectedItem = menu.querySelector('.sattva-custom-select-option.is-selected');
        if (selectedItem) {
            selectedItem.scrollIntoView({ block: 'nearest' });
        }
    }

    document.addEventListener('mousedown', function (e) {
        if (activeMenu && (activeMenu === e.target || activeMenu.contains(e.target))) {
            return;
        }

        const selectEl = e.target.closest('select.form-select:not([multiple])');
        if (selectEl) {
            if (selectEl.disabled) return;
            e.preventDefault();
            lastMousedownTime = Date.now();
            selectEl.focus({ preventScroll: true });

            if (activeSelect === selectEl) {
                closeSattvaSelectMenu();
            } else {
                openSattvaSelectMenu(selectEl);
            }
            return;
        }

        if (activeMenu) {
            closeSattvaSelectMenu();
        }
    }, true);

    document.addEventListener('click', function (e) {
        if (activeMenu && (activeMenu === e.target || activeMenu.contains(e.target))) {
            return;
        }
        const selectEl = e.target.closest('select.form-select:not([multiple])');
        if (!selectEl || selectEl.disabled) return;
        e.preventDefault();

        if (Date.now() - lastMousedownTime > 300) {
            if (activeSelect === selectEl) {
                closeSattvaSelectMenu();
            } else {
                openSattvaSelectMenu(selectEl);
            }
        }
    }, true);

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' || e.key === 'Tab') {
            if (activeMenu) {
                closeSattvaSelectMenu(e.key === 'Escape');
            }
            return;
        }

        const selectEl = e.target.closest && e.target.closest('select.form-select:not([multiple])');
        if (!selectEl || selectEl.disabled) return;

        if (e.key === ' ' || e.key === 'Enter' || e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            if (e.key === 'Enter' && !activeMenu && selectEl.form && (selectEl.form.getAttribute('method') || 'GET').toUpperCase() === 'GET') {
                return;
            }
            e.preventDefault();
            if (activeSelect !== selectEl || !activeMenu) {
                openSattvaSelectMenu(selectEl);
                return;
            }

            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                const delta = e.key === 'ArrowDown' ? 1 : -1;
                const nextIdx = Math.max(0, Math.min(selectEl.options.length - 1, selectEl.selectedIndex + delta));
                if (nextIdx !== selectEl.selectedIndex && !selectEl.options[nextIdx].disabled) {
                    selectEl.selectedIndex = nextIdx;
                    selectEl.value = selectEl.options[nextIdx].value;
                    selectEl.dispatchEvent(new Event('input', { bubbles: true }));
                    selectEl.dispatchEvent(new Event('change', { bubbles: true }));
                    openSattvaSelectMenu(selectEl);
                }
            } else if (e.key === 'Enter') {
                closeSattvaSelectMenu(true);
            }
        }
    }, true);

    window.addEventListener('scroll', function (e) {
        if (!activeMenu) return;
        if (e.target === activeMenu || activeMenu.contains(e.target)) return;
        positionSattvaSelectMenu();
    }, true);

    window.addEventListener('resize', function () {
        if (activeMenu) {
            positionSattvaSelectMenu();
        }
    });

    document.addEventListener('hide.bs.modal', function () {
        closeSattvaSelectMenu();
    });

    document.addEventListener('submit', function () {
        closeSattvaSelectMenu();
    }, true);
})();

// ============================================================================
// GLOBAL 10-CHARACTER VALIDATION & INPUT ENFORCEMENT FOR MOBILE & PAN
// ============================================================================
(function () {
    const mobileSelector = 'input[name="mobile"], input[name="phone"], input[name="contact_number"]';
    const panSelector = 'input[name="pan"]';

    function enforceMobileAndPanAttributes(root) {
        const scope = root || document;
        scope.querySelectorAll(mobileSelector).forEach(function (el) {
            el.setAttribute('maxlength', '10');
            el.setAttribute('minlength', '10');
            el.setAttribute('pattern', '[0-9]{10}');
            el.setAttribute('inputmode', 'numeric');
        });
        scope.querySelectorAll(panSelector).forEach(function (el) {
            el.setAttribute('maxlength', '10');
            el.setAttribute('minlength', '10');
            el.setAttribute('pattern', '[A-Za-z0-9]{10}');
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        enforceMobileAndPanAttributes(document);
    });

    document.addEventListener('show.bs.modal', function (e) {
        if (e.target) {
            enforceMobileAndPanAttributes(e.target);
        }
    });

    document.addEventListener('input', function (e) {
        const el = e.target;
        if (!el || el.tagName !== 'INPUT') return;

        if (el.matches(mobileSelector)) {
            const cleaned = el.value.replace(/\D/g, '').slice(0, 10);
            if (el.value !== cleaned) {
                el.value = cleaned;
            }
            if (cleaned.length > 0 && cleaned.length < 10) {
                el.setCustomValidity('Mobile number must be exactly 10 digits.');
            } else {
                el.setCustomValidity('');
            }
        } else if (el.matches(panSelector)) {
            const cleaned = el.value.replace(/[^a-zA-Z0-9]/g, '').toUpperCase().slice(0, 10);
            if (el.value !== cleaned) {
                el.value = cleaned;
            }
            if (cleaned.length > 0 && cleaned.length < 10) {
                el.setCustomValidity('PAN number must be exactly 10 alphanumeric characters.');
            } else {
                el.setCustomValidity('');
            }
        }
    });

    function stepForPrecision(precision) {
        const p = Math.max(0, Math.min(4, parseInt(precision, 10)));
        if (isNaN(p)) return '0.01';
        return p === 0 ? '1' : '0.' + '0'.repeat(p - 1) + '1';
    }

    function applyPrecisionToInput(input, precision) {
        if (!input) return;
        const p = Math.max(0, Math.min(4, parseInt(precision, 10)));
        if (isNaN(p)) return;
        input.setAttribute('step', stepForPrecision(p));
        input.dataset.activeUomPrecision = String(p);
    }

    function syncUomStepFromSelect(selectEl) {
        if (!selectEl) return;
        const opt = selectEl.options[selectEl.selectedIndex];
        if (!opt || opt.dataset.uomPrecision === undefined || opt.dataset.uomPrecision === '') return;

        const targetSelector = selectEl.dataset.uomStepTarget;
        if (targetSelector) {
            document.querySelectorAll(targetSelector).forEach(function (inp) {
                applyPrecisionToInput(inp, opt.dataset.uomPrecision);
            });
            return;
        }

        const container = selectEl.closest('tr, .lot-alloc-row, form');
        if (!container) return;
        container.querySelectorAll('input[data-uom-qty]').forEach(function (inp) {
            applyPrecisionToInput(inp, opt.dataset.uomPrecision);
        });
    }

    function initUomPrecisionInputs(root) {
        const scope = root && root.querySelectorAll ? root : document;
        scope.querySelectorAll('input[data-fixed-uom-precision]').forEach(function (inp) {
            applyPrecisionToInput(inp, inp.dataset.fixedUomPrecision);
        });
        scope.querySelectorAll('select.uom-select, select[data-uom-step-target], select.lot-select').forEach(function (sel) {
            syncUomStepFromSelect(sel);
        });
    }

    window.initUomPrecisionInputs = initUomPrecisionInputs;
    window.syncUomStepFromSelect = syncUomStepFromSelect;

    document.addEventListener('DOMContentLoaded', function () {
        initUomPrecisionInputs(document);
    });
    document.addEventListener('show.bs.modal', function (e) {
        if (e.target) initUomPrecisionInputs(e.target);
    });
    document.addEventListener('change', function (e) {
        const el = e.target;
        if (!el || el.tagName !== 'SELECT') return;
        if (el.matches('select.uom-select, select[data-uom-step-target], select.lot-select')) {
            syncUomStepFromSelect(el);
        }
    });
})();

/**
 * Global debounced live-search and instant select/date auto-filtering
 * across all master & module list GET filter forms without losing cursor focus.
 */
(function () {
    const LIVE_FILTER_DEBOUNCE_MS = 220;
    const MASTER_FRAGMENT_CACHE_TTL_MS = 10000;
    const formTimers = new WeakMap();
    const formControllers = new WeakMap();
    const masterFragmentCache = new Map();

    window.clearMasterFragmentCache = function () {
        masterFragmentCache.clear();
    };

    function isLiveFilterForm(form) {
        if (!form || form.tagName !== 'FORM') return false;
        if ((form.getAttribute('method') || 'GET').toUpperCase() !== 'GET') return false;
        if (form.hasAttribute('data-no-live-filter')) return false;
        if (!form.closest('.main-content')) return false;
        if (form.querySelector('select[onchange*="submit"]')) return false;
        return Boolean(form.querySelector('button.btn-dark-filter, input[name="search"], input[name="lot_number"]'));
    }

    function isMastersLiveForm(form) {
        if (!form) return false;
        const action = form.getAttribute('action') || window.location.pathname;
        return typeof window.isMastersRoutePath === 'function' && window.isMastersRoutePath(action);
    }

    function clearLiveFilterInputs(form) {
        if (!form) return;
        Array.from(form.elements).forEach(function (el) {
            if (!el.name) return;
            if (el.tagName === 'SELECT') {
                el.selectedIndex = 0;
                el.value = el.options[0] ? el.options[0].value : '';
            } else if (el.type === 'checkbox' || el.type === 'radio') {
                el.checked = false;
            } else if (el.type !== 'hidden') {
                el.value = '';
            }
        });
        if (typeof window.initMultiWarehousePickers === 'function') {
            window.initMultiWarehousePickers(form);
        }
    }

    function isTextFilterInput(el) {
        if (!el || el.tagName !== 'INPUT') return false;
        const type = (el.getAttribute('type') || 'text').toLowerCase();
        return type === 'text' || type === 'search' || type === 'number';
    }

    function isInstantFilterControl(el) {
        if (!el) return false;
        if (el.tagName === 'SELECT') return true;
        if (el.tagName !== 'INPUT') return false;
        const type = (el.getAttribute('type') || 'text').toLowerCase();
        return type === 'date' || type === 'checkbox' || type === 'radio';
    }

    function buildFilterUrl(form) {
        const baseAction = form.getAttribute('action') || window.location.pathname;
        const url = new URL(baseAction, window.location.origin);
        const params = new URLSearchParams(new FormData(form));
        params.delete('page');
        url.search = params.toString();
        return url.toString();
    }

    function findMatchingDocForm(doc, liveForm) {
        const allLive = Array.from(document.querySelectorAll('form'));
        const allDoc = Array.from(doc.querySelectorAll('form'));
        const liveIdx = allLive.indexOf(liveForm);
        const livePath = new URL(liveForm.getAttribute('action') || window.location.pathname, window.location.origin).pathname;

        const byAction = allDoc.find(function (f) {
            if ((f.getAttribute('method') || 'GET').toUpperCase() !== 'GET') return false;
            const path = new URL(f.getAttribute('action') || window.location.pathname, window.location.origin).pathname;
            return path === livePath;
        });
        return byAction || allDoc[liveIdx] || null;
    }

    function isResultSibling(el) {
        return el && el.nodeType === 1
            && !el.classList.contains('modal')
            && el.tagName !== 'SCRIPT'
            && el.tagName !== 'STYLE';
    }

    function getSiblingsAfter(el) {
        const out = [];
        let cur = el ? el.nextElementSibling : null;
        while (cur) {
            if (isResultSibling(cur)) {
                out.push(cur);
            }
            cur = cur.nextElementSibling;
        }
        return out;
    }

    function syncFormInputsFromDoc(liveForm, docForm) {
        if (!liveForm || !docForm) return;
        Array.from(liveForm.elements).forEach(function (el) {
            if (!el.name || el.type === 'hidden') return;
            let match = null;
            if ((el.type === 'checkbox' || el.type === 'radio') && el.name.endsWith('[]')) {
                match = docForm.querySelector('[name="' + CSS.escape(el.name) + '"][value="' + CSS.escape(el.value) + '"]');
            } else {
                match = docForm.querySelector('[name="' + CSS.escape(el.name) + '"]');
            }
            if (!match) return;
            if (el.tagName === 'SELECT') {
                el.selectedIndex = match.selectedIndex >= 0 ? match.selectedIndex : 0;
                el.value = match.value;
            } else if (el.type === 'checkbox' || el.type === 'radio') {
                el.checked = match.checked;
            } else {
                el.value = match.value;
            }
        });
        if (typeof window.initMultiWarehousePickers === 'function') {
            window.initMultiWarehousePickers(liveForm);
        }
    }

    function syncTabContent(oldTabContent, newTabContent) {
        const activePane = oldTabContent.querySelector('.tab-pane.active');
        const activeId = activePane ? activePane.id : null;
        oldTabContent.querySelectorAll('.tab-pane').forEach(function (oldPane) {
            if (!oldPane.id || oldPane.id === 'tabTreeView') return;
            const newPane = newTabContent.querySelector('#' + CSS.escape(oldPane.id));
            if (!newPane) return;
            oldPane.innerHTML = newPane.innerHTML;
            if (activeId) {
                const isActive = oldPane.id === activeId;
                oldPane.classList.toggle('show', isActive);
                oldPane.classList.toggle('active', isActive);
            }
        });
    }

    function syncTabNavLabels(oldNav, newNav) {
        const oldBtns = oldNav.querySelectorAll('[data-bs-target], a.nav-link');
        const newBtns = newNav.querySelectorAll('[data-bs-target], a.nav-link');
        if (oldBtns.length !== newBtns.length) return;
        oldBtns.forEach(function (btn, idx) {
            btn.innerHTML = newBtns[idx].innerHTML;
            if (btn.tagName === 'A' && newBtns[idx].hasAttribute('href')) {
                btn.setAttribute('href', newBtns[idx].getAttribute('href'));
            }
        });
    }

    function updateExportLinks(doc) {
        const liveExports = document.querySelectorAll('.main-content a[href*="export"]');
        const docExports = doc.querySelectorAll('.main-content a[href*="export"]');
        if (liveExports.length === docExports.length) {
            liveExports.forEach(function (a, i) {
                a.setAttribute('href', docExports[i].getAttribute('href') || '#');
            });
        }
    }

    function applyLiveFilterHtml(liveForm, html, requestUrl, shouldSyncInputs) {
        const parser = new DOMParser();
        const doc = parser.parseFromString(html, 'text/html');
        const docForm = findMatchingDocForm(doc, liveForm);
        if (!docForm) {
            window.location.href = requestUrl;
            return;
        }

        if (shouldSyncInputs) {
            syncFormInputsFromDoc(liveForm, docForm);
        }

        updateExportLinks(doc);

        const liveTabList = document.getElementById('tabListView');
        const docTabList = doc.getElementById('tabListView');
        if (liveTabList && docTabList) {
            liveTabList.innerHTML = docTabList.innerHTML;
        } else {
            const liveFormCard = liveForm.closest('.card') || liveForm;
            const docFormCard = docForm.closest('.card') || docForm;
            const liveParent = liveFormCard.parentElement;
            const oldSibs = getSiblingsAfter(liveFormCard);
            const newSibs = getSiblingsAfter(docFormCard);

            if (oldSibs.length === newSibs.length && oldSibs.length > 0) {
                oldSibs.forEach(function (oldEl, i) {
                    const newEl = newSibs[i];
                    if (oldEl.classList.contains('nav-tabs') && newEl.classList.contains('nav-tabs')) {
                        syncTabNavLabels(oldEl, newEl);
                    } else if (oldEl.classList.contains('tab-content') && newEl.classList.contains('tab-content')) {
                        syncTabContent(oldEl, newEl);
                    } else if (oldEl.tagName === newEl.tagName) {
                        oldEl.className = newEl.className;
                        oldEl.innerHTML = newEl.innerHTML;
                    } else {
                        oldEl.replaceWith(newEl.cloneNode(true));
                    }
                });
            } else if (liveParent) {
                const insertBeforeNode = oldSibs.length ? oldSibs[oldSibs.length - 1].nextSibling : liveFormCard.nextSibling;
                oldSibs.forEach(function (el) { el.remove(); });
                newSibs.forEach(function (el) {
                    liveParent.insertBefore(el.cloneNode(true), insertBeforeNode);
                });
            }
        }

        try {
            window.history.replaceState({}, '', requestUrl);
        } catch (e) {
            // ignore history error
        }

        if (typeof window.initUomPrecisionInputs === 'function') {
            window.initUomPrecisionInputs(liveForm.closest('.container-fluid, .container, .main-content') || document);
        }
        if (typeof window.initMultiWarehousePickers === 'function') {
            window.initMultiWarehousePickers(liveForm);
        }
    }

    function fetchMasterFragmentHtml(requestUrl, signal) {
        const existing = masterFragmentCache.get(requestUrl);
        if (existing && (Date.now() - existing.ts) < MASTER_FRAGMENT_CACHE_TTL_MS) {
            if (existing.html !== undefined) {
                return Promise.resolve({ ok: true, html: existing.html });
            }
            if (existing.promise) {
                return existing.promise;
            }
        }

        const entry = { ts: Date.now(), html: undefined, promise: null };
        const headers = {
            'X-Requested-With': 'XMLHttpRequest',
            'X-Sattva-Master-Fragment': '1',
            'Accept': 'text/html',
        };
        const fetchOpts = { method: 'GET', credentials: 'same-origin', headers: headers };
        if (signal) fetchOpts.signal = signal;

        const promise = fetch(requestUrl, fetchOpts).then(async function (res) {
            if (!res.ok) {
                masterFragmentCache.delete(requestUrl);
                return { ok: false, status: res.status, html: '' };
            }
            const html = await res.text();
            entry.html = html;
            entry.ts = Date.now();
            return { ok: true, status: res.status, html: html };
        }).catch(function (err) {
            masterFragmentCache.delete(requestUrl);
            throw err;
        });

        entry.promise = promise;
        masterFragmentCache.set(requestUrl, entry);
        return promise;
    }

    async function runLiveFilter(form, customUrl, shouldSyncInputs) {
        if (!form) return;
        const prevTimer = formTimers.get(form);
        if (prevTimer) {
            clearTimeout(prevTimer);
            formTimers.delete(form);
        }

        const prevController = formControllers.get(form);
        if (prevController) {
            prevController.abort();
        }

        const controller = new AbortController();
        formControllers.set(form, controller);

        const requestUrl = customUrl || buildFilterUrl(form);
        const isMasters = isMastersLiveForm(form);
        const liveFormCard = form.closest('.card') || form;
        const resultSibs = getSiblingsAfter(liveFormCard);

        if (isMasters) {
            const cached = masterFragmentCache.get(requestUrl);
            if (cached && cached.html !== undefined && (Date.now() - cached.ts) < MASTER_FRAGMENT_CACHE_TTL_MS) {
                applyLiveFilterHtml(form, cached.html, requestUrl, Boolean(shouldSyncInputs));
                return;
            }
        }

        const fadeTimer = setTimeout(function () {
            resultSibs.forEach(function (el) { el.style.opacity = '0.6'; });
        }, isMasters ? 250 : 120);

        try {
            let ok = false;
            let html = '';

            if (isMasters) {
                const resObj = await fetchMasterFragmentHtml(requestUrl, controller.signal);
                ok = resObj.ok;
                html = resObj.html;
            } else {
                const res = await fetch(requestUrl, {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'text/html'
                    },
                    signal: controller.signal
                });
                ok = res.ok;
                if (ok) html = await res.text();
            }

            clearTimeout(fadeTimer);
            resultSibs.forEach(function (el) { el.style.opacity = ''; });

            if (!ok) {
                if (!controller.signal.aborted) {
                    window.location.href = requestUrl;
                }
                return;
            }

            if (controller.signal.aborted) return;
            applyLiveFilterHtml(form, html, requestUrl, Boolean(shouldSyncInputs));
        } catch (err) {
            clearTimeout(fadeTimer);
            resultSibs.forEach(function (el) { el.style.opacity = ''; });
            if (err && err.name === 'AbortError') return;
        }
    }

    function prefetchMasterPaginationLink(e) {
        const pageLink = e.target && e.target.closest ? e.target.closest('.pagination a.page-link[href]') : null;
        if (!pageLink) return;
        if (!pageLink.closest('#tabListView, .card-sattva')) return;
        if (typeof window.isMastersRoutePath !== 'function' || !window.isMastersRoutePath(pageLink.href)) return;
        const existing = masterFragmentCache.get(pageLink.href);
        if (existing && (Date.now() - existing.ts) < MASTER_FRAGMENT_CACHE_TTL_MS) return;
        fetchMasterFragmentHtml(pageLink.href).catch(function () {});
    }

    document.addEventListener('pointerdown', prefetchMasterPaginationLink, { passive: true });
    document.addEventListener('mouseover', prefetchMasterPaginationLink, { passive: true });

    document.addEventListener('input', function (e) {
        const el = e.target;
        if (!isTextFilterInput(el)) return;
        const form = el.form;
        if (!isLiveFilterForm(form)) return;

        const prevTimer = formTimers.get(form);
        if (prevTimer) clearTimeout(prevTimer);

        if (isMastersLiveForm(form)) {
            if ((el.value || '') === '') {
                runLiveFilter(form);
                return;
            }
            const timer = setTimeout(function () {
                runLiveFilter(form);
            }, 40);
            formTimers.set(form, timer);
            return;
        }

        const timer = setTimeout(function () {
            runLiveFilter(form);
        }, LIVE_FILTER_DEBOUNCE_MS);
        formTimers.set(form, timer);
    });

    document.addEventListener('change', function (e) {
        const el = e.target;
        if (el && el.id === 'locSelectAll') {
            document.querySelectorAll('.loc-row-check').forEach(function (cb) {
                cb.checked = el.checked;
            });
            return;
        }
        if (!isInstantFilterControl(el)) return;
        const form = el.form;
        if (!isLiveFilterForm(form)) return;
        runLiveFilter(form);
    });

    document.addEventListener('submit', function (e) {
        const form = e.target;
        if (!isLiveFilterForm(form)) return;
        e.preventDefault();
        if (isMastersLiveForm(form)) {
            window.clearMasterFragmentCache();
        }
        runLiveFilter(form);
    });

    document.addEventListener('click', function (e) {
        const resetLink = e.target.closest && e.target.closest('a.btn[href]');
        if (resetLink) {
            const form = resetLink.closest('form');
            if (isLiveFilterForm(form)) {
                e.preventDefault();
                if (isMastersLiveForm(form)) {
                    clearLiveFilterInputs(form);
                }
                runLiveFilter(form, resetLink.href, true);
                return;
            }
        }

        const pageLink = e.target.closest && e.target.closest('.pagination a.page-link[href]');
        if (pageLink) {
            const mainContent = pageLink.closest('.main-content');
            const filterForms = mainContent ? Array.from(mainContent.querySelectorAll('form')).filter(isLiveFilterForm) : [];
            const filterForm = filterForms.find(function (f) {
                return Boolean(f.compareDocumentPosition(pageLink) & Node.DOCUMENT_POSITION_FOLLOWING);
            }) || filterForms[0];
            if (filterForm && pageLink.closest('#tabListView, .card-sattva')) {
                e.preventDefault();
                runLiveFilter(filterForm, pageLink.href, false);
            }
        }
    });
})();

// ============================================================================
// WAREHOUSE MASTER FORM: DYNAMIC CODE PREFIX & CONDITIONAL CHANGE REASON
// ============================================================================
(function () {
    let whCodeFetchSeq = 0;

    window.syncWarehouseFormStates = function (root) {
        const scope = root && root.querySelectorAll ? root : document;
        scope.querySelectorAll('[data-wh-edit-watch="1"]').forEach(function (watchRoot) {
            const form = watchRoot.closest('form') || watchRoot;
            const reasonWrap = form.querySelector('#whChangeReasonWrap');
            if (!reasonWrap) return;

            const reasonInput = form.querySelector('#whChangeReasonInput');
            const origCode = (watchRoot.dataset.origCode || '').trim();
            const origTracking = watchRoot.dataset.origTracking || '0';
            const origDefault = watchRoot.dataset.origDefault || '0';
            const origStatus = watchRoot.dataset.origStatus || 'Active';

            const codeInput = form.querySelector('[name="code"]');
            const curCode = codeInput ? codeInput.value.trim() : origCode;

            const trackSel = form.querySelector('select[name="detailed_location_tracking"]')
                || form.querySelector('input[name="detailed_location_tracking"]');
            const curTracking = trackSel ? trackSel.value : origTracking;

            const defSel = form.querySelector('[name="is_default"]');
            const curDefault = defSel ? defSel.value : origDefault;

            const statusCb = form.querySelector('input[type="checkbox"][name="status"]');
            const statusSel = form.querySelector('select[name="status"]');
            const curStatus = statusCb
                ? (statusCb.checked ? 'Active' : 'Inactive')
                : (statusSel ? statusSel.value : origStatus);

            const hasTrackedChange = curCode !== origCode
                || curTracking !== origTracking
                || curDefault !== origDefault
                || curStatus !== origStatus;
            const hasReasonErrorOrValue = Boolean(
                reasonInput && (reasonInput.classList.contains('is-invalid') || reasonInput.value.trim() !== '')
            );

            reasonWrap.classList.toggle('d-none', !(hasTrackedChange || hasReasonErrorOrValue));
        });
    };

    document.addEventListener('input', function (e) {
        const el = e.target;
        if (!el) return;

        if (el.id === 'whCodeInput') {
            const cur = el.value.trim();
            const suggested = (el.dataset.suggestedCode || '').trim();
            el.dataset.userEdited = (cur !== '' && cur !== suggested) ? '1' : '0';
        }

        if (el.closest('[data-wh-edit-watch="1"]')) {
            window.syncWarehouseFormStates(el.closest('form') || document);
        }
    });

    document.addEventListener('change', async function (e) {
        const el = e.target;
        if (!el) return;

        if (el.closest('[data-wh-edit-watch="1"]')) {
            window.syncWarehouseFormStates(el.closest('form') || document);
        }

        if (el.id === 'whTypeSelect') {
            const form = el.closest('form') || document;
            const codeInput = form.querySelector('#whCodeInput');
            if (!codeInput || codeInput.readOnly || codeInput.dataset.autoCode !== '1') return;
            if (codeInput.dataset.userEdited === '1') return;

            const opt = el.options[el.selectedIndex];
            const selectedVal = el.value;
            const typeName = opt?.dataset?.typeName || '';
            const prefix = opt?.dataset?.prefix || '';

            if (prefix && /^WH-[A-Z0-9]+-(\d+)$/i.test(codeInput.value.trim())) {
                const match = codeInput.value.trim().match(/^WH-[A-Z0-9]+-(\d+)$/i);
                if (match) {
                    const quickCode = prefix + match[1];
                    codeInput.value = quickCode;
                    codeInput.dataset.suggestedCode = quickCode;
                }
            }

            const nextCodeUrl = codeInput.dataset.nextCodeUrl;
            if (!nextCodeUrl) return;

            const reqSeq = ++whCodeFetchSeq;
            const qs = new URLSearchParams();
            if (selectedVal) qs.set('warehouse_type_id', selectedVal);
            if (typeName) qs.set('type', typeName);

            try {
                const res = await fetch(`${nextCodeUrl}?${qs.toString()}`, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });
                if (!res.ok) return;
                const data = await res.json();
                if (reqSeq !== whCodeFetchSeq) return;
                if (codeInput.dataset.userEdited === '1') return;
                if (el.value !== selectedVal) return;
                if (data && data.code) {
                    codeInput.value = data.code;
                    codeInput.dataset.suggestedCode = data.code;
                }
            } catch (err) {
                // Keep quick prefix preview on network error
            }
        }
    });
})();

// ============================================================================
// REUSABLE MULTI-WAREHOUSE CHECKBOX DROPDOWN ENGINE
// Supports both #sattvaDynamicFormModal (FocusTrap-safe) and list filter bars
// ============================================================================
(function () {
    let activePicker = null;
    let activeMenu = null;

    function getPickerInputs(picker) {
        return picker ? Array.from(picker.querySelectorAll('.multi-wh-input')) : [];
    }

    function syncPickerDisplay(picker) {
        if (!picker) return;
        const summaryEl = picker.querySelector('.multi-wh-summary');
        const chipsWrap = picker.querySelector('.multi-wh-chips');
        const inputs = getPickerInputs(picker);
        const checked = inputs.filter(cb => cb.checked);
        const placeholder = picker.dataset.placeholder || 'Select Warehouses';
        const showChips = picker.dataset.showChips !== '0';
        const isDisabled = picker.dataset.disabled === '1';

        if (summaryEl) {
            if (checked.length === 0) {
                summaryEl.textContent = placeholder;
                summaryEl.classList.add('text-muted');
            } else if (checked.length === 1) {
                summaryEl.textContent = checked[0].dataset.label || '1 warehouse selected';
                summaryEl.classList.remove('text-muted');
            } else {
                summaryEl.textContent = `${checked.length} warehouses selected`;
                summaryEl.classList.remove('text-muted');
            }
        }

        if (chipsWrap) {
            chipsWrap.innerHTML = '';
            if (showChips && checked.length > 0) {
                chipsWrap.classList.remove('d-none');
                checked.forEach(function (cb) {
                    const chip = document.createElement('span');
                    chip.className = 'badge bg-success-subtle text-success-emphasis border border-success-subtle d-inline-flex align-items-center gap-1 multi-wh-chip';
                    chip.dataset.value = cb.value;

                    const labelSpan = document.createElement('span');
                    labelSpan.className = 'text-truncate';
                    labelSpan.style.maxWidth = '170px';
                    labelSpan.textContent = cb.dataset.label || cb.value;
                    chip.appendChild(labelSpan);

                    if (!isDisabled) {
                        const remBtn = document.createElement('button');
                        remBtn.type = 'button';
                        remBtn.className = 'btn-close multi-wh-chip-remove';
                        remBtn.dataset.value = cb.value;
                        remBtn.style.fontSize = '0.5rem';
                        remBtn.setAttribute('aria-label', 'Remove ' + (cb.dataset.label || cb.value));
                        chip.appendChild(remBtn);
                    }

                    chipsWrap.appendChild(chip);
                });
            } else {
                chipsWrap.classList.add('d-none');
            }
        }

        if (activePicker === picker && activeMenu) {
            const countEl = activeMenu.querySelector('.multi-wh-menu-count');
            if (countEl) {
                countEl.textContent = `${checked.length} of ${inputs.length} selected`;
            }
            const checkedSet = new Set(checked.map(cb => cb.value));
            activeMenu.querySelectorAll('.multi-wh-option-cb').forEach(function (optCb) {
                optCb.checked = checkedSet.has(optCb.value);
            });
        }
    }

    function closeMultiWhMenu(restoreFocus = false) {
        const prevToggle = activePicker ? activePicker.querySelector('.multi-wh-toggle') : null;
        if (prevToggle) {
            prevToggle.classList.remove('sattva-select-open');
            prevToggle.setAttribute('aria-expanded', 'false');
        }
        if (activeMenu) {
            activeMenu.remove();
            activeMenu = null;
        }
        activePicker = null;
        if (restoreFocus && prevToggle && document.body.contains(prevToggle)) {
            prevToggle.focus({ preventScroll: true });
        }
    }

    function positionMultiWhMenu() {
        if (!activePicker || !activeMenu) return;
        const toggleBtn = activePicker.querySelector('.multi-wh-toggle');
        if (!toggleBtn || !document.body.contains(toggleBtn)) {
            closeMultiWhMenu();
            return;
        }

        const rect = toggleBtn.getBoundingClientRect();
        if (rect.width === 0 && rect.height === 0) {
            closeMultiWhMenu();
            return;
        }

        const modalContent = toggleBtn.closest('.modal-content');
        const containerRect = modalContent
            ? modalContent.getBoundingClientRect()
            : { left: 8, right: window.innerWidth - 8, top: 8, bottom: window.innerHeight - 8 };
        const containerWidth = modalContent
            ? (containerRect.right - containerRect.left)
            : window.innerWidth;

        const minWidth = Math.max(Math.round(rect.width), 260);
        const maxWidth = Math.min(460, Math.max(minWidth, Math.floor(containerWidth - 24)));
        activeMenu.style.minWidth = minWidth + 'px';
        activeMenu.style.maxWidth = maxWidth + 'px';
        activeMenu.style.width = Math.max(minWidth, Math.min(maxWidth, Math.round(rect.width))) + 'px';

        const menuRect = activeMenu.getBoundingClientRect();
        const menuWidth = Math.ceil(menuRect.width || minWidth);
        const minLeft = Math.round((modalContent ? containerRect.left : 0) + 12);
        const maxLeft = Math.round((modalContent ? containerRect.right : window.innerWidth) - menuWidth - 12);
        const leftPos = Math.max(minLeft, Math.min(Math.round(rect.left), Math.max(minLeft, maxLeft)));
        activeMenu.style.left = leftPos + 'px';

        const spaceBelow = Math.floor(containerRect.bottom - rect.bottom - 10);
        const spaceAbove = Math.floor(rect.top - containerRect.top - 10);
        const optionsList = activeMenu.querySelector('.multi-wh-options-list');

        if (spaceBelow < 180 && spaceAbove > spaceBelow) {
            if (optionsList) {
                optionsList.style.maxHeight = Math.max(110, Math.min(220, spaceAbove - 92)) + 'px';
            }
            const updatedHeight = Math.ceil(activeMenu.getBoundingClientRect().height);
            activeMenu.style.top = Math.max(8, Math.round(rect.top - updatedHeight - 4)) + 'px';
        } else {
            if (optionsList) {
                optionsList.style.maxHeight = Math.max(110, Math.min(240, spaceBelow - 92)) + 'px';
            }
            activeMenu.style.top = Math.round(rect.bottom + 4) + 'px';
        }
    }

    function openMultiWhMenu(picker) {
        if (!picker || picker.dataset.disabled === '1') return;
        const toggleBtn = picker.querySelector('.multi-wh-toggle');
        if (!toggleBtn || toggleBtn.disabled) return;

        // If inside a scrollable modal body and too close to bottom edge, scroll slightly for comfortable view
        const modalBody = picker.closest('.modal-body');
        if (modalBody && modalBody.scrollHeight > modalBody.clientHeight) {
            const pRect = toggleBtn.getBoundingClientRect();
            const bRect = modalBody.getBoundingClientRect();
            const spaceBelow = bRect.bottom - pRect.bottom;
            if (spaceBelow < 180) {
                modalBody.scrollTop += (180 - spaceBelow);
            }
        }

        closeMultiWhMenu();
        activePicker = picker;
        toggleBtn.classList.add('sattva-select-open');
        toggleBtn.setAttribute('aria-expanded', 'true');

        const inputs = getPickerInputs(picker);
        const menu = document.createElement('div');
        menu.className = 'multi-wh-menu';
        menu.setAttribute('role', 'dialog');

        menu.addEventListener('focusin', function (e) {
            e.stopPropagation();
        });
        menu.addEventListener('mousedown', function (e) {
            e.stopPropagation();
        });

        const header = document.createElement('div');
        header.className = 'multi-wh-menu-header';

        const searchInput = document.createElement('input');
        searchInput.type = 'text';
        searchInput.className = 'form-control form-control-sm multi-wh-search';
        searchInput.placeholder = 'Search warehouses...';
        searchInput.autocomplete = 'off';
        searchInput.dataset.noLiveFilter = '1';
        header.appendChild(searchInput);

        const actionsBar = document.createElement('div');
        actionsBar.className = 'multi-wh-menu-actions';

        const btnGroup = document.createElement('div');
        btnGroup.className = 'd-flex align-items-center gap-2';

        const selectAllBtn = document.createElement('button');
        selectAllBtn.type = 'button';
        selectAllBtn.className = 'btn btn-link btn-sm p-0 text-success text-decoration-none fw-semibold multi-wh-select-all';
        selectAllBtn.textContent = 'Select All';

        const sep = document.createElement('span');
        sep.className = 'text-muted';
        sep.textContent = '|';

        const clearAllBtn = document.createElement('button');
        clearAllBtn.type = 'button';
        clearAllBtn.className = 'btn btn-link btn-sm p-0 text-secondary text-decoration-none multi-wh-clear-all';
        clearAllBtn.textContent = 'Clear';

        btnGroup.appendChild(selectAllBtn);
        btnGroup.appendChild(sep);
        btnGroup.appendChild(clearAllBtn);

        const countSpan = document.createElement('span');
        countSpan.className = 'text-muted multi-wh-menu-count';
        const checkedCount = inputs.filter(cb => cb.checked).length;
        countSpan.textContent = `${checkedCount} of ${inputs.length} selected`;

        actionsBar.appendChild(btnGroup);
        actionsBar.appendChild(countSpan);
        header.appendChild(actionsBar);
        menu.appendChild(header);

        const optionsList = document.createElement('div');
        optionsList.className = 'multi-wh-options-list';

        const optionRows = [];
        const uidBase = picker.id || ('wh_' + Math.floor(Math.random() * 100000));

        inputs.forEach(function (realCb, idx) {
            const rowLabel = document.createElement('label');
            const cbId = `${uidBase}_opt_${idx}`;
            rowLabel.className = 'multi-wh-option';
            rowLabel.setAttribute('for', cbId);
            rowLabel.dataset.search = realCb.dataset.search || (realCb.dataset.label || '').toLowerCase();

            const optCb = document.createElement('input');
            optCb.type = 'checkbox';
            optCb.className = 'form-check-input multi-wh-option-cb';
            optCb.id = cbId;
            optCb.value = realCb.value;
            optCb.checked = realCb.checked;

            const textSpan = document.createElement('span');
            textSpan.className = 'multi-wh-option-label';
            textSpan.textContent = realCb.dataset.label || realCb.value;

            optCb.addEventListener('change', function () {
                realCb.checked = optCb.checked;
                syncPickerDisplay(picker);
                positionMultiWhMenu();
                realCb.dispatchEvent(new Event('change', { bubbles: true }));
            });

            rowLabel.appendChild(optCb);
            rowLabel.appendChild(textSpan);
            optionsList.appendChild(rowLabel);
            optionRows.push({ row: rowLabel, optCb: optCb, realCb: realCb });
        });

        const emptyEl = document.createElement('div');
        emptyEl.className = 'multi-wh-empty text-muted small text-center py-2 ' + (inputs.length === 0 ? '' : 'd-none');
        emptyEl.textContent = inputs.length === 0 ? 'No warehouses available' : 'No matching warehouses';

        menu.appendChild(optionsList);
        menu.appendChild(emptyEl);

        searchInput.addEventListener('input', function () {
            const q = searchInput.value.trim().toLowerCase();
            let visible = 0;
            optionRows.forEach(function (item) {
                const matches = !q || item.row.dataset.search.includes(q);
                item.row.classList.toggle('d-none', !matches);
                if (matches) visible++;
            });
            emptyEl.classList.toggle('d-none', visible > 0);
        });

        searchInput.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                e.preventDefault();
                e.stopPropagation();
                closeMultiWhMenu(true);
            }
        });

        selectAllBtn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            let firstChanged = null;
            optionRows.forEach(function (item) {
                if (!item.row.classList.contains('d-none') && !item.realCb.checked) {
                    item.realCb.checked = true;
                    item.optCb.checked = true;
                    if (!firstChanged) firstChanged = item.realCb;
                }
            });
            syncPickerDisplay(picker);
            positionMultiWhMenu();
            if (firstChanged) {
                firstChanged.dispatchEvent(new Event('change', { bubbles: true }));
            }
        });

        clearAllBtn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            let firstChanged = null;
            optionRows.forEach(function (item) {
                if (item.realCb.checked) {
                    item.realCb.checked = false;
                    item.optCb.checked = false;
                    if (!firstChanged) firstChanged = item.realCb;
                }
            });
            syncPickerDisplay(picker);
            positionMultiWhMenu();
            if (firstChanged) {
                firstChanged.dispatchEvent(new Event('change', { bubbles: true }));
            }
        });

        const hostModal = picker.closest('.modal');
        activeMenu = menu;
        (hostModal || document.body).appendChild(menu);
        positionMultiWhMenu();

        requestAnimationFrame(() => searchInput.focus({ preventScroll: true }));
        setTimeout(() => {
            if (activeMenu === menu && document.activeElement !== searchInput) {
                searchInput.focus({ preventScroll: true });
            }
        }, 30);
    }

    window.initMultiWarehousePickers = function (root) {
        const scope = root && root.querySelectorAll ? root : document;
        scope.querySelectorAll('.multi-wh-picker').forEach(syncPickerDisplay);
    };

    document.addEventListener('click', function (e) {
        const remBtn = e.target.closest && e.target.closest('.multi-wh-chip-remove');
        if (remBtn) {
            e.preventDefault();
            e.stopPropagation();
            const picker = remBtn.closest('.multi-wh-picker');
            if (!picker || picker.dataset.disabled === '1') return;
            const val = remBtn.dataset.value;
            const realCb = getPickerInputs(picker).find(cb => cb.value === val);
            if (realCb) {
                realCb.checked = false;
                syncPickerDisplay(picker);
                if (activePicker === picker) positionMultiWhMenu();
                realCb.dispatchEvent(new Event('change', { bubbles: true }));
            }
            return;
        }

        const toggleBtn = e.target.closest && e.target.closest('.multi-wh-toggle');
        if (toggleBtn) {
            e.preventDefault();
            e.stopPropagation();
            const picker = toggleBtn.closest('.multi-wh-picker');
            if (!picker) return;
            if (activePicker === picker && activeMenu) {
                closeMultiWhMenu();
            } else {
                openMultiWhMenu(picker);
            }
            return;
        }

        if (activeMenu && !activeMenu.contains(e.target) && (!activePicker || !activePicker.contains(e.target))) {
            closeMultiWhMenu();
        }
    });

    document.addEventListener('mousedown', function (e) {
        if (!activeMenu) return;
        if (activeMenu.contains(e.target)) return;
        if (activePicker && activePicker.contains(e.target)) return;
        closeMultiWhMenu();
    }, true);

    document.addEventListener('keydown', function (e) {
        if (!activeMenu) return;
        if (e.key === 'Escape' || e.key === 'Tab') {
            closeMultiWhMenu(e.key === 'Escape');
        }
    });

    window.addEventListener('scroll', function (e) {
        if (!activeMenu) return;
        if (e.target === activeMenu || activeMenu.contains(e.target)) return;
        positionMultiWhMenu();
    }, true);

    window.addEventListener('resize', function () {
        if (activeMenu) positionMultiWhMenu();
    });

    document.addEventListener('hide.bs.modal', function () {
        closeMultiWhMenu();
    });

    document.addEventListener('submit', function () {
        closeMultiWhMenu();
    }, true);

    document.addEventListener('reset', function (e) {
        const form = e.target;
        if (form && form.tagName === 'FORM') {
            setTimeout(() => window.initMultiWarehousePickers(form), 0);
        }
    });
})();
