(function () {
    'use strict';

    const modal = document.getElementById('annualImageModal');
    if (!modal) return;

    const image = document.getElementById('annualImageModalImage');
    const title = document.getElementById('annualImageModalTitle');
    let imageLinkToRestore = null;

    function closeModal() {
        modal.classList.add('hidden');
        modal.setAttribute('aria-hidden', 'true');
        image.src = '';
        document.body.classList.remove('overflow-hidden');
    }

    document.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) return;
        const imageLink = event.target.closest('a[data-annual-image]');
        if (imageLink) {
            event.preventDefault();
            imageLinkToRestore = imageLink;
            const imageTitle = imageLink.textContent.trim();
            title.textContent = imageTitle;
            image.alt = imageTitle;
            image.src = imageLink.href;
            modal.classList.remove('hidden');
            modal.setAttribute('aria-hidden', 'false');
            document.body.classList.add('overflow-hidden');
            modal.querySelector('button[data-close-annual-image-modal]').focus();
            return;
        }

        if (event.target.closest('[data-close-annual-image-modal]')) {
            closeModal();
            if (imageLinkToRestore && imageLinkToRestore.isConnected) imageLinkToRestore.focus();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !modal.classList.contains('hidden')) {
            closeModal();
            if (imageLinkToRestore && imageLinkToRestore.isConnected) imageLinkToRestore.focus();
        }
    });
})();
