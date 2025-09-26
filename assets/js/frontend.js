(function () {
    if (typeof window === 'undefined') {
        return;
    }

    const init = function () {
        if (window.__electionScraperVdaTooltipInitialized) {
            return;
        }

        window.__electionScraperVdaTooltipInitialized = true;

        const tooltipId = 'election-scraper-vda-chart-tooltip';
        let tooltip = document.getElementById(tooltipId);

        if (!tooltip) {
            tooltip = document.createElement('div');
            tooltip.id = tooltipId;
            tooltip.className = 'election-scraper-vda-chart__tooltip';
            tooltip.setAttribute('role', 'status');
            tooltip.setAttribute('aria-live', 'polite');
            document.body.appendChild(tooltip);
        }

        const hideTooltip = function () {
            if (!tooltip) {
                return;
            }

            tooltip.classList.remove('is-visible');
            tooltip.textContent = '';
        };

        const showTooltip = function (target, clientX, clientY) {
            if (!tooltip || !target) {
                return;
            }

            const content = target.getAttribute('data-tooltip');
            if (!content) {
                hideTooltip();
                return;
            }

            tooltip.textContent = content;
            const offset = 14;
            const x = Math.round(clientX + offset);
            const y = Math.round(clientY + offset);
            tooltip.style.left = x + 'px';
            tooltip.style.top = y + 'px';
            tooltip.classList.add('is-visible');
        };

        const showTooltipForElement = function (target) {
            const rect = target.getBoundingClientRect();
            const x = rect.left + rect.width / 2;
            const y = rect.top;
            showTooltip(target, x, y);
        };

        const findSegment = function (element) {
            if (!(element instanceof Element)) {
                return null;
            }

            return element.closest('.election-scraper-vda-chart__segment[data-tooltip]');
        };

        document.addEventListener('pointermove', function (event) {
            const target = findSegment(event.target);

            if (target) {
                showTooltip(target, event.clientX, event.clientY);
            } else {
                hideTooltip();
            }
        }, { passive: true });

        document.addEventListener('pointerdown', function (event) {
            const target = findSegment(event.target);

            if (target) {
                showTooltip(target, event.clientX, event.clientY);
            } else {
                hideTooltip();
            }
        });

        document.addEventListener('pointerleave', function (event) {
            const target = findSegment(event.target);
            if (target) {
                hideTooltip();
            }
        }, true);

        document.addEventListener('focusin', function (event) {
            const target = findSegment(event.target);
            if (target) {
                showTooltipForElement(target);
            }
        });

        document.addEventListener('focusout', function (event) {
            const target = findSegment(event.target);
            if (target) {
                hideTooltip();
            }
        });

        document.addEventListener('scroll', hideTooltip, true);
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
