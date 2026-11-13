@once
<style>
    .filecabinet-sidebar-sticky {
        position: sticky;
        top: 1rem;
        max-height: calc(100vh - 2rem);
        max-height: calc(100dvh - 2rem);
        overflow-y: auto;
        overscroll-behavior: contain;
    }
    .filecabinet-navigation-row {
        display: flex;
        align-items: center;
        gap: .5rem;
    }
    .filecabinet-navigation-row > a,
    .filecabinet-navigation-row > [uk-lightbox] {
        flex: 1;
        min-width: 0;
        padding: 5px 0;
        overflow-wrap: anywhere;
    }
    .filecabinet-menu-actions {
        display: inline-flex;
        align-items: center;
        gap: 2px;
    }
    .filecabinet-menu-control {
        flex: none;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 22px;
        height: 24px;
        padding: 2px;
        border: 0;
        background: transparent;
        color: inherit;
        font: inherit;
        font-size: .75rem;
        opacity: .5;
        cursor: pointer;
    }
    .filecabinet-menu-control:hover,
    .filecabinet-menu-control:focus-visible {
        opacity: 1;
    }
    .filecabinet-menu-control:focus-visible {
        outline: 1px dotted currentColor;
        outline-offset: 2px;
    }
    .filecabinet-menu-opener {
        font-size: 1rem;
    }
    .filecabinet-navigation [hidden] {
        display: none !important;
    }
</style>
<script data-filecabinet-component>
    (() => {
        const initialize = () => document.querySelectorAll('[data-filecabinet-navigation]').forEach((navigation) => {
            if (navigation.dataset.navigationBound) return;
            navigation.dataset.navigationBound = 'true';

            const branches = Array.from(navigation.querySelectorAll('[data-filecabinet-branch]')).map((element) => ({
                element,
                key: element.dataset.filecabinetBranch,
                list: element.querySelector(':scope > ul'),
                controls: Array.from(element.querySelectorAll(':scope > .filecabinet-navigation-row > .filecabinet-menu-actions > button')),
                children: [],
            }));
            const byElement = new Map(branches.map((branch) => [branch.element, branch]));
            branches.forEach((branch) => {
                const parent = byElement.get(branch.element.parentElement.closest('[data-filecabinet-branch]'));
                if (parent) parent.children.push(branch);
            });

            const setExpanded = (branch, expanded) => {
                branch.list.hidden = !expanded;
                branch.element.classList.toggle('uk-open', expanded);
            };
            const updateControls = () => {
                branches.slice().reverse().forEach((branch) => {
                    branch.allExpanded = !branch.list.hidden && branch.children.every((child) => child.allExpanded);
                    branch.controls.forEach((control) => {
                        const recursive = control.dataset.filecabinetToggle === 'branch';
                        const expanded = recursive ? branch.allExpanded : !branch.list.hidden;
                        control.setAttribute(recursive ? 'aria-pressed' : 'aria-expanded', String(expanded));
                        const message = (expanded ? 'collapse' : 'expand') + (recursive ? 'Branch' : 'Section');
                        const label = navigation.dataset[message].replace(':section', () => branch.element.dataset.section);
                        control.setAttribute('aria-label', label);
                        control.title = label;
                        control.querySelectorAll('[data-filecabinet-icon]').forEach((icon) => {
                            icon.hidden = (icon.dataset.filecabinetIcon === 'expanded') !== expanded;
                        });
                    });
                });
            };
            const save = () => {
                const state = Object.fromEntries(branches.map((branch) => [branch.key, !branch.list.hidden]));
                try { window.sessionStorage.setItem(navigation.dataset.stateKey, JSON.stringify(state)); } catch (_) {}
            };
            try {
                const state = JSON.parse(window.sessionStorage.getItem(navigation.dataset.stateKey));
                if (state && typeof state === 'object' && !Array.isArray(state)) {
                    branches.forEach((branch) => {
                        if (typeof state[branch.key] === 'boolean') setExpanded(branch, state[branch.key]);
                    });
                }
            } catch (_) {}
            updateControls();
            save();

            navigation.addEventListener('click', (event) => {
                const toggle = event.target.closest('[data-filecabinet-toggle]');
                if (!toggle || !navigation.contains(toggle)) return;
                event.preventDefault();

                const branch = byElement.get(toggle.closest('[data-filecabinet-branch]'));
                if (!branch) return;
                const recursive = toggle.dataset.filecabinetToggle === 'branch';
                const expanded = recursive ? !branch.allExpanded : branch.list.hidden;
                if (recursive) {
                    branches.forEach((descendant) => {
                        if (branch.element.contains(descendant.element)) setExpanded(descendant, expanded);
                    });
                } else {
                    setExpanded(branch, expanded);
                }
                updateControls();
                save();
            });
        });
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initialize, { once: true });
        } else {
            initialize();
        }
    })();
</script>
@endonce
