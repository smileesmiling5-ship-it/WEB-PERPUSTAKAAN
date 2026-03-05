/**
 * Smooth Page Transitions — Instant Navigation
 * No delay on click. Navigate immediately.
 * Smoothness comes from fade-in on the NEW page only.
 */
(function () {
    'use strict';

    // Thin teal progress bar at very top
    const loader = document.createElement('div');
    loader.id = 'page-loader';
    document.body.appendChild(loader);

    function startLoader() {
        loader.style.cssText = 'width:0%;opacity:1;transition:none;';
        requestAnimationFrame(() => {
            loader.style.cssText = 'width:80%;opacity:1;transition:width 0.6s ease;';
        });
    }

    function finishLoader() {
        loader.style.width = '100%';
        loader.style.transition = 'width 0.1s ease';
        setTimeout(() => { loader.style.opacity = '0'; }, 150);
    }

    // Intercept link clicks — NO delay, navigate immediately
    document.addEventListener('click', function (e) {
        const link = e.target.closest('a[href]');
        if (!link) return;
        const href = link.getAttribute('href');
        if (
            !href ||
            href.startsWith('#') ||
            href.startsWith('mailto:') ||
            href.startsWith('javascript:') ||
            link.target === '_blank' ||
            (href.startsWith('http') && !href.includes(location.hostname))
        ) return;

        e.preventDefault();
        startLoader();
        // Navigate instantly — no setTimeout
        window.location.href = href;
    });

    // Form submits
    document.addEventListener('submit', function (e) {
        if (e.target.dataset.noTransition) return;
        startLoader();
    });

    window.addEventListener('load', finishLoader);
    if (document.readyState === 'complete') finishLoader();
})();
