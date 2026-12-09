import './bootstrap';

// Progressive UI behavior; authorization and all mutations remain server-side.
const ui = () => {
    const audio = document.querySelector('[data-recording-player]');
    const status = document.querySelector('[data-recording-status]');
    if (audio && status) {
        audio.addEventListener('playing', () => { status.textContent = ''; });
        audio.addEventListener('error', () => { status.textContent = 'Recording could not be played.'; });
        document.querySelectorAll('[data-recording-play]').forEach((button) => {
            button.addEventListener('click', async () => {
                const controls = button.closest('[data-recording-controls]');
                controls.append(audio);
                controls.after(status);
                audio.hidden = false;
                status.textContent = 'Loading recording…';
                audio.src = button.dataset.recordingPlay;
                try {
                    await audio.play();
                } catch (error) {
                    if (error.name !== 'AbortError') status.textContent = 'Recording could not be played.';
                }
            });
        });
    }

    const sidebar = document.getElementById('workspace-sidebar');
    const sidebarNavigation = document.querySelector('.sidebar-navigation');
    const navigationUser = sidebarNavigation?.dataset.navUser ?? 'anonymous';
    const collapsedPreferenceKey = `gwo.sidebar.collapsed.${navigationUser}`;
    const groupPreferenceKey = `gwo.sidebar.expanded-group.${navigationUser}`;
    const menuButton = document.querySelector('[data-sidebar-open]');
    const mobile = window.matchMedia('(max-width: 820px)');
    const collapseButton = document.querySelector('[data-sidebar-toggle]');
    const readPreference = (key) => { try { return localStorage.getItem(key); } catch { return null; } };
    const savePreference = (key, value) => { try { localStorage.setItem(key, value); } catch { /* Storage can be disabled. */ } };
    const setCollapsed = (collapsed) => {
        document.body.classList.toggle('sidebar-collapsed', collapsed);
        collapseButton?.setAttribute('aria-expanded', String(!collapsed));
        collapseButton?.setAttribute('aria-label', collapsed ? 'Expand sidebar' : 'Collapse sidebar');
    };
    setCollapsed(readPreference(collapsedPreferenceKey) === 'true');
    collapseButton?.addEventListener('click', () => {
        const collapsed = !document.body.classList.contains('sidebar-collapsed');
        setCollapsed(collapsed);
        savePreference(collapsedPreferenceKey, String(collapsed));
    });
    const menuGroups = [...document.querySelectorAll('[data-nav-group]')];
    const activeGroup = menuGroups.find((group) => group.querySelector('[aria-current="page"]'));
    const savedGroup = menuGroups.find((group) => group.dataset.navGroup === readPreference(groupPreferenceKey));
    let expandedGroup = activeGroup ?? savedGroup ?? menuGroups[0] ?? null;
    let syncingMenuGroups = false;
    const syncMenuGroups = () => {
        const compact = !mobile.matches && document.body.classList.contains('sidebar-collapsed');
        syncingMenuGroups = true;
        menuGroups.forEach((group) => { group.open = compact || group === expandedGroup; });
        requestAnimationFrame(() => { syncingMenuGroups = false; });
    };
    menuGroups.forEach((group) => {
        group.addEventListener('toggle', () => {
            if (syncingMenuGroups || (!mobile.matches && document.body.classList.contains('sidebar-collapsed'))) return;
            if (group.open) {
                expandedGroup = group;
                savePreference(groupPreferenceKey, group.dataset.navGroup);
                syncingMenuGroups = true;
                menuGroups.forEach((other) => { if (other !== group) other.open = false; });
                requestAnimationFrame(() => { syncingMenuGroups = false; });
            } else if (expandedGroup === group) {
                expandedGroup = null;
                savePreference(groupPreferenceKey, '');
            }
        });
    });
    collapseButton?.addEventListener('click', syncMenuGroups);
    mobile.addEventListener('change', syncMenuGroups);
    syncMenuGroups();
    const setSidebar = (open) => {
        document.body.classList.toggle('sidebar-open', open);
        menuButton?.setAttribute('aria-expanded', String(open));
        if (sidebar) sidebar.inert = mobile.matches && !open;
        if (open) sidebar?.querySelector('a')?.focus();
    };
    const syncSidebar = () => { if (!mobile.matches) setSidebar(false); else if (sidebar) sidebar.inert = !document.body.classList.contains('sidebar-open'); };
    syncSidebar();
    mobile.addEventListener('change', syncSidebar);
    document.querySelectorAll('[data-sidebar-open]').forEach((button) => button.addEventListener('click', () => setSidebar(true)));
    document.querySelectorAll('[data-sidebar-close]').forEach((button) => button.addEventListener('click', () => { setSidebar(false); menuButton?.focus(); }));
    const dialog = document.getElementById('workspace-command');
    const search = dialog?.querySelector('[data-command-search]');
    const items = [...(dialog?.querySelectorAll('[data-command-item]') ?? [])];
    let commandTrigger;
    const filterCommands = () => {
        const query = search?.value.trim().toLocaleLowerCase() ?? '';
        items.forEach((item) => { item.hidden = !item.textContent.toLocaleLowerCase().includes(query); });
        const empty = dialog?.querySelector('.command-empty');
        if (empty) empty.hidden = items.some((item) => !item.hidden);
    };
    const openCommands = (trigger) => {
        if (!dialog) return;
        commandTrigger = trigger ?? document.activeElement;
        if (search) search.value = '';
        filterCommands();
        dialog.showModal();
        search?.focus();
    };
    document.querySelectorAll('[data-command-open]').forEach((button) => button.addEventListener('click', () => openCommands(button)));
    document.querySelectorAll('[data-command-close]').forEach((button) => button.addEventListener('click', () => dialog?.close()));
    dialog?.addEventListener('close', () => commandTrigger?.focus());
    dialog?.addEventListener('click', (event) => { if (event.target === dialog) { const box = dialog.getBoundingClientRect(); if (event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom) dialog.close(); } });
    search?.addEventListener('input', filterCommands);
    dialog?.addEventListener('keydown', (event) => {
        const visible = items.filter((item) => !item.hidden);
        if (event.key === 'Enter' && document.activeElement === search && visible[0]) { event.preventDefault(); visible[0].click(); }
        if (['ArrowDown', 'ArrowUp'].includes(event.key) && visible.length) {
            event.preventDefault();
            const current = visible.indexOf(document.activeElement);
            const next = event.key === 'ArrowDown' ? (current + 1) % visible.length : (current - 1 + visible.length) % visible.length;
            visible[next].focus();
        }
    });
    const connectorDialogs = [...document.querySelectorAll('[data-connector-dialog]')];
    const connectorTriggers = new WeakMap();
    document.querySelectorAll('[data-connector-open]').forEach((trigger) => trigger.addEventListener('click', () => {
        const connectorDialog = document.getElementById(trigger.dataset.connectorOpen);
        if (!(connectorDialog instanceof HTMLDialogElement) || connectorDialog.open) return;
        connectorTriggers.set(connectorDialog, trigger);
        connectorDialog.showModal();
        connectorDialog.querySelector('[data-connector-close]')?.focus();
    }));
    connectorDialogs.forEach((connectorDialog) => {
        connectorDialog.querySelector('[data-connector-close]')?.addEventListener('click', () => connectorDialog.close());
        connectorDialog.addEventListener('close', () => connectorTriggers.get(connectorDialog)?.focus());
        connectorDialog.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                connectorDialog.close();
            }
        });
        connectorDialog.addEventListener('click', (event) => {
            if (event.target !== connectorDialog) return;
            const bounds = connectorDialog.getBoundingClientRect();
            if (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom) connectorDialog.close();
        });
    });
    document.addEventListener('keydown', (event) => {
        if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k' && dialog) { event.preventDefault(); dialog.open ? dialog.close() : openCommands(); }
        if (event.key === 'Escape' && document.body.classList.contains('sidebar-open')) { setSidebar(false); menuButton?.focus(); }
        if (event.key === 'Tab' && document.body.classList.contains('sidebar-open') && sidebar) {
            const focusable = [...sidebar.querySelectorAll('a,button,input,select')].filter((element) => element.getClientRects().length && !element.disabled);
            const first = focusable[0], last = focusable.at(-1);
            if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last?.focus(); }
            if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first?.focus(); }
        }
    });
    const confirmDialog = document.getElementById('workspace-confirm');
    let pendingForm, pendingSubmitter;
    document.querySelectorAll('form[data-confirm]').forEach((form) => form.addEventListener('submit', (event) => {
        if (!confirmDialog || form.dataset.confirmed === 'true') return;
        event.preventDefault();
        pendingForm = form; pendingSubmitter = event.submitter;
        confirmDialog.querySelector('[data-confirm-message]').textContent = form.dataset.confirm;
        confirmDialog.showModal();
        confirmDialog.querySelector('[data-confirm-cancel]').focus();
    }));
    confirmDialog?.querySelector('[data-confirm-cancel]').addEventListener('click', () => confirmDialog.close());
    confirmDialog?.querySelector('[data-confirm-accept]').addEventListener('click', () => {
        const form = pendingForm;
        if (!form) return;
        form.dataset.confirmed = 'true';
        confirmDialog.close();
        form.requestSubmit(pendingSubmitter ?? undefined);
        delete form.dataset.confirmed;
    });
    confirmDialog?.addEventListener('close', () => pendingSubmitter?.focus());
    document.querySelectorAll('[data-password-toggle]').forEach((button) => button.addEventListener('click', () => {
        const input = document.getElementById(button.dataset.passwordToggle);
        if (!input) return;
        const reveal = input.type === 'password';
        input.type = reveal ? 'text' : 'password';
        button.setAttribute('aria-label', reveal ? 'Hide password' : 'Show password');
        button.setAttribute('aria-pressed', String(reveal));
    }));
    document.querySelectorAll('[data-dismiss-notice]').forEach((button) => button.addEventListener('click', () => button.closest('.notice')?.remove()));
    const flashMessages = [...document.querySelectorAll('.notice.success, .notice.error, .alert-success, .alert-danger, [role="alert"], [data-auto-dismiss], .bg-green-50, .bg-red-50')];
    if (flashMessages.length) {
        const popup = document.createElement('div');
        popup.className = 'workspace-flash-popup';
        popup.setAttribute('aria-live', 'polite');
        popup.setAttribute('aria-relevant', 'additions');
        document.body.append(popup);
        flashMessages.forEach((notice) => {
            popup.append(notice);
            window.setTimeout(() => {
                notice.remove();
                if (!popup.childElementCount) popup.remove();
            }, 5000);
        });
    }
    const notificationBell = document.querySelector('[data-notification-bell]');
    const notificationBadge = notificationBell?.querySelector('[data-notification-count]');
    const notificationToast = document.querySelector('[data-notification-toast]');
    const notificationToastLink = notificationToast?.querySelector('[data-notification-toast-link]');
    const notificationToastTitle = notificationToast?.querySelector('[data-notification-toast-title]');
    const notificationToastBody = notificationToast?.querySelector('[data-notification-toast-body]');
    let unreadNotifications = Number(notificationBell?.dataset.unread ?? 0);
    let notificationToastTimer;
    document.querySelector('[data-notification-toast-close]')?.addEventListener('click', () => { notificationToast.hidden = true; });
    const refreshNotifications = async () => {
        if (!notificationBell || document.visibilityState === 'hidden') return;
        try {
            const response = await fetch(notificationBell.dataset.feedUrl, { credentials: 'same-origin', headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (!response.ok) return;
            const data = await response.json();
            const count = Number(data.unread ?? 0);
            if (notificationBadge) {
                notificationBadge.textContent = count > 99 ? '99+' : String(count);
                notificationBadge.hidden = count === 0;
            }
            if (count > unreadNotifications && notificationToast && Array.isArray(data.items)) {
                const newest = data.items.find((item) => item.unread);
                if (newest) {
                    notificationToastTitle.textContent = newest.title || 'New notification';
                    notificationToastBody.textContent = newest.body || '';
                    try {
                        const target = new URL(newest.url || notificationBell.href, window.location.origin);
                        notificationToastLink.href = target.origin === window.location.origin ? target.href : notificationBell.href;
                    } catch { notificationToastLink.href = notificationBell.href; }
                    notificationToast.hidden = false;
                    clearTimeout(notificationToastTimer);
                    notificationToastTimer = setTimeout(() => { notificationToast.hidden = true; }, 5000);
                }
            }
            unreadNotifications = count;
            notificationBell.dataset.unread = String(count);
        } catch { /* Notification polling is optional; the inbox remains available. */ }
    };
    if (notificationBell) {
        window.setInterval(refreshNotifications, 30000);
        document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') refreshNotifications(); });
    }
    analyticsUi();
};
// Analytics and connector-insight decoration. Every figure is rendered by the server; these
// helpers only add hover/keyboard read-outs, count-ups and scroll reveals on top of it.
const motionAllowed = () => !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const formatFigure = (value, decimals) => Number(value).toLocaleString('en-US', {
    minimumFractionDigits: decimals,
    maximumFractionDigits: decimals,
});

const revealOnScroll = () => {
    const targets = [...document.querySelectorAll('[data-reveal]')];
    if (!targets.length) return;
    const reveal = (target) => {
        target.classList.add('is-revealed');
        target.classList.remove('is-reveal-pending');
    };
    if (!('IntersectionObserver' in window) || !motionAllowed()) {
        targets.forEach(reveal);
        return;
    }
    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (!entry.isIntersecting) return;
            reveal(entry.target);
            observer.unobserve(entry.target);
        });
    }, { rootMargin: '0px 0px -6% 0px', threshold: 0.06 });
    targets.forEach((target, index) => {
        target.classList.add('is-reveal-pending');
        const delay = Math.min(index, 6) * 55;
        target.style.transitionDelay = `${delay}ms`;
        // The delay belongs to the reveal only; clearing it keeps hover transitions snappy.
        window.setTimeout(() => { target.style.transitionDelay = ''; }, delay + 700);
        if (target.getBoundingClientRect().top < window.innerHeight) {
            requestAnimationFrame(() => reveal(target));
            return;
        }
        observer.observe(target);
    });
};

const countUpFigures = () => {
    document.querySelectorAll('[data-countup]').forEach((element) => {
        const target = Number(element.dataset.countup);
        if (!Number.isFinite(target)) return;
        const decimals = Number(element.dataset.countupDecimals || 0);
        const prefix = element.dataset.countupPrefix || '';
        const suffix = element.dataset.countupSuffix || '';
        const render = (value) => { element.textContent = `${prefix}${formatFigure(value, decimals)}${suffix}`; };
        render(target);
        if (!motionAllowed() || target === 0) return;
        let started = null;
        const step = (now) => {
            if (started === null) started = now;
            const progress = Math.min(1, (now - started) / 760);
            render(target * (1 - (1 - progress) ** 3));
            if (progress < 1) requestAnimationFrame(step); else render(target);
        };
        render(0);
        requestAnimationFrame(step);
    });
};

const sessionsChart = () => {
    const chart = document.querySelector('[data-line-chart]');
    const svg = chart?.querySelector('svg');
    if (!chart || !svg) return;
    // The same chart renders GA4 sessions and Search Console clicks, so the series labels travel
    // with the markup instead of being hard-coded here.
    const valueLabel = chart.dataset.valueLabel || 'sessions';
    const secondaryLabel = chart.dataset.secondaryLabel || 'active users';
    const points = [...chart.querySelectorAll('[data-point]')].map((node) => ({
        x: Number(node.dataset.x),
        y: Number(node.dataset.y),
        date: node.dataset.date || '',
        value: Number(node.dataset.value ?? node.dataset.sessions ?? 0),
        secondary: Number(node.dataset.secondary ?? node.dataset.users ?? 0),
        label: node.querySelector('[data-point-label]'),
    })).filter((point) => Number.isFinite(point.x) && Number.isFinite(point.y));
    const crosshair = chart.querySelector('[data-chart-crosshair]');
    const dot = chart.querySelector('[data-chart-dot]');
    if (!points.length || !crosshair || !dot) return;

    chart.classList.add('is-interactive');
    const tooltip = chart.querySelector('[data-chart-tooltip]');
    const tooltipValue = tooltip?.querySelector('[data-tooltip-value]');
    const tooltipDate = tooltip?.querySelector('[data-tooltip-date]');
    const tooltipUsers = tooltip?.querySelector('[data-tooltip-users]');
    const live = chart.querySelector('[data-chart-live]');
    const average = Number(chart.dataset.average || 0);
    const plotTop = Number(crosshair.dataset.plotTop || 0);
    const plotBottom = Number(crosshair.dataset.plotBottom || 0);
    let active = -1;

    const show = (index) => {
        const point = points[index];
        if (!point) return;
        if (active !== index) {
            points[active]?.label?.classList.remove('is-active');
            point.label?.classList.add('is-active');
        }
        active = index;
        crosshair.setAttribute('x1', String(point.x));
        crosshair.setAttribute('x2', String(point.x));
        crosshair.setAttribute('y1', String(plotTop));
        crosshair.setAttribute('y2', String(plotBottom));
        dot.setAttribute('cx', String(point.x));
        dot.setAttribute('cy', String(point.y));
        chart.classList.add('is-hovering');

        const delta = average > 0 ? Math.round((point.value - average) / average * 100) : 0;
        if (tooltip) {
            if (tooltipValue) tooltipValue.textContent = `${formatFigure(point.value, 0)} ${valueLabel}`;
            if (tooltipDate) tooltipDate.textContent = point.date;
            if (tooltipUsers) tooltipUsers.textContent = `${formatFigure(point.secondary, 0)} ${secondaryLabel} · ${delta >= 0 ? '+' : ''}${delta}% vs average`;
            const viewBox = svg.viewBox.baseVal;
            const left = viewBox.width > 0 ? (point.x / viewBox.width) * 100 : 0;
            const top = viewBox.height > 0 ? (point.y / viewBox.height) * 100 : 0;
            tooltip.style.left = `clamp(74px, ${left}%, calc(100% - 74px))`;
            tooltip.style.top = `${top}%`;
            tooltip.classList.toggle('is-below', top < 26);
            tooltip.classList.add('is-visible');
        }
        if (live) {
            live.textContent = `${point.date}: ${point.value} ${valueLabel}, ${point.secondary} ${secondaryLabel}, ${Math.abs(delta)} percent ${delta >= 0 ? 'above' : 'below'} the daily average.`;
        }
    };

    const hide = () => {
        active = -1;
        points.forEach((point) => point.label?.classList.remove('is-active'));
        chart.classList.remove('is-hovering');
        tooltip?.classList.remove('is-visible');
    };

    const nearest = (clientX) => {
        const bounds = svg.getBoundingClientRect();
        const width = svg.viewBox.baseVal.width || bounds.width || 1;
        const svgX = ((clientX - bounds.left) / Math.max(1, bounds.width)) * width;
        let best = 0;
        let distance = Infinity;
        points.forEach((point, index) => {
            const candidate = Math.abs(point.x - svgX);
            if (candidate < distance) { distance = candidate; best = index; }
        });
        return best;
    };

    chart.addEventListener('pointermove', (event) => show(nearest(event.clientX)));
    chart.addEventListener('pointerleave', hide);
    chart.addEventListener('focus', () => show(active < 0 ? 0 : active));
    chart.addEventListener('blur', hide);
    chart.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
            event.preventDefault();
            const from = active < 0 ? 0 : active;
            show(Math.min(points.length - 1, Math.max(0, from + (event.key === 'ArrowRight' ? 1 : -1))));
        } else if (event.key === 'Home') {
            event.preventDefault();
            show(0);
        } else if (event.key === 'End') {
            event.preventDefault();
            show(points.length - 1);
        } else if (event.key === 'Escape') {
            hide();
        }
    });
    chart.querySelectorAll('[data-chart-toggle]').forEach((button) => {
        button.addEventListener('click', () => {
            const pressed = button.getAttribute('aria-pressed') !== 'false';
            button.setAttribute('aria-pressed', String(!pressed));
            chart.classList.toggle(`is-${button.dataset.chartToggle}-hidden`, pressed);
        });
    });
};

const channelHighlight = () => {
    document.querySelectorAll('[data-donut]').forEach((donut) => {
        const hole = donut.querySelector('.marketing-donut-hole');
        const holeValue = donut.querySelector('[data-donut-value]');
        const holeLabel = donut.querySelector('[data-donut-label]');
        if (!hole || !holeValue || !holeLabel) return;
        const rows = [...document.querySelectorAll('[data-channel-index]')];
        const segments = [...donut.querySelectorAll('[data-segment]')];
        if (!rows.length || !segments.length) return;
        const totalValue = holeValue.textContent;
        const totalLabel = holeLabel.textContent;
        const linked = [...segments, ...rows];

        const clear = () => {
            donut.classList.remove('is-dimmed');
            hole.classList.remove('is-active');
            linked.forEach((node) => node.classList.remove('is-active'));
            holeValue.textContent = totalValue;
            holeLabel.textContent = totalLabel;
        };
        const focus = (index) => {
            donut.classList.add('is-dimmed');
            hole.classList.add('is-active');
            linked.forEach((node) => node.classList.toggle('is-active', (node.dataset.segment ?? node.dataset.channelIndex) === index));
            const source = rows.find((node) => node.dataset.channelIndex === index);
            if (!source) return;
            holeValue.textContent = source.dataset.channelValue || totalValue;
            holeLabel.textContent = source.dataset.channelLabel || totalLabel;
        };

        linked.forEach((node) => {
            const index = node.dataset.segment ?? node.dataset.channelIndex;
            node.addEventListener('pointerenter', () => focus(index));
            node.addEventListener('pointerleave', clear);
            node.addEventListener('focus', () => focus(index));
            node.addEventListener('blur', clear);
        });
        donut.addEventListener('pointerleave', clear);
    });
};

const analyticsUi = () => {
    revealOnScroll();
    countUpFigures();
    sessionsChart();
    channelHighlight();
};


if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ui); else ui();
