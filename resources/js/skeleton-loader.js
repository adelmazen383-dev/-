/**
 * Global Skeleton Loading controller:
 * Displays a layout-matched shimmer skeleton overlay during same-origin
 * page navigations, pagination clicks, and filter form submissions
 * so users never experience blank white loading screens.
 */
function initThiqaSkeletonLoader() {
    const overlay = document.getElementById('thiqa-page-skeleton');
    const content = document.getElementById('thiqa-page-content');
    if (!overlay || !content) return;

    const showSkeleton = () => {
        content.classList.add('hidden');
        overlay.classList.remove('hidden');
    };

    const hideSkeleton = () => {
        overlay.classList.add('hidden');
        content.classList.remove('hidden');
    };

    // Always restore real content on bfcache navigation (Back/Forward button)
    window.addEventListener('pageshow', hideSkeleton);

    document.addEventListener('click', (e) => {
        if (e.defaultPrevented || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) {
            return;
        }
        const link = e.target.closest('a[href]');
        if (!link) return;

        const href = link.getAttribute('href') || '';
        if (
            href === '' ||
            href.startsWith('#') ||
            href.startsWith('javascript:') ||
            href.startsWith('mailto:') ||
            href.startsWith('tel:') ||
            link.hasAttribute('download') ||
            link.target === '_blank' ||
            href.includes('download=1') ||
            href.includes('/export/') ||
            href.includes('/print')
        ) {
            return;
        }

        try {
            const dest = new URL(link.href, window.location.origin);
            if (dest.origin === window.location.origin && dest.href !== window.location.href) {
                showSkeleton();
            }
        } catch (_) {}
    });

    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (e.defaultPrevented || !form || form.target === '_blank') return;
        const method = (form.getAttribute('method') || 'get').toLowerCase();
        if (method === 'get') {
            showSkeleton();
        }
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initThiqaSkeletonLoader);
} else {
    initThiqaSkeletonLoader();
}
