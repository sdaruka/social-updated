import Cropper from 'cropperjs';

let cropper = null;
let currentMediaId = null;

window.openImageEditor = function (mediaId, imageUrl) {
    currentMediaId = mediaId;
    const image = document.getElementById('editorImage');

    // Destroy old cropper if exists
    if (cropper) {
        cropper.destroy();
        cropper = null;
    }

    image.src = imageUrl;

    const modalElement = document.getElementById('imageEditorModal');
    const modal = new bootstrap.Modal(modalElement);
    modal.show();

    // Wait for modal fully visible
    modalElement.addEventListener('shown.bs.modal', function () {
        const initCropper = () => {
            if (cropper) return;



            // Ensure image is visible and has dimensions
            if (image.naturalWidth === 0) {
                console.warn('Image has no natural dimensions yet. Retrying...');
                setTimeout(initCropper, 100);
                return;
            }

            try {
                cropper = new Cropper(image, {
                    aspectRatio: NaN,
                    viewMode: 1, // 1: restrict crop box to canvas
                    dragMode: 'move',
                    autoCropArea: 0.8,
                    restore: false,
                    guides: true,
                    center: true,
                    highlight: false,
                    cropBoxMovable: true,
                    cropBoxResizable: true,
                    toggleDragModeOnDblclick: false,
                    minContainerWidth: 500,
                    minContainerHeight: 500,
                });


            } catch (e) {
                console.error('Error initializing Cropper:', e);
            }
        };

        if (image.complete && image.naturalWidth > 0) {
            initCropper();
        } else {
            image.onload = initCropper;
        }
    }, { once: true });
};

// Attach event listener when DOM is ready
document.addEventListener('DOMContentLoaded', function () {
    const saveBtn = document.getElementById('saveEditedImageBtn');
    if (saveBtn) {
        saveBtn.addEventListener('click', saveEditedImage);

    }
    // No error log needed if button is missing, as it's only on the media page
});

function saveEditedImage() {

    if (!cropper || !currentMediaId) {
        console.error('Cropper or Media ID missing');
        return;
    }

    // Debug check
    if (typeof cropper.getCroppedCanvas !== 'function') {
        console.error('CRITICAL: getCroppedCanvas is missing from cropper instance', cropper);


        window.showToast('Editor error: Cropper not initialized. Please close and try again.', 'error');
        return;
    }

    const canvas = cropper.getCroppedCanvas();
    if (!canvas) {
        console.error('Could not get cropped canvas');
        return;
    }

    canvas.toBlob((blob) => {
        const formData = new FormData();
        formData.append('image', blob);

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
        if (!csrfToken) {
            console.error('CSRF token not found');
            window.showToast('Security token missing. Please refresh the page.', 'error');
            return;
        }

        const btn = document.getElementById('saveEditedImageBtn');
        const originalText = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving...';

        fetch(`/media/${currentMediaId}/update-image`, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': csrfToken
            },
            body: formData
        })
            .then(response => {
                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }
                return response.json();
            })
            .then(data => {
                if (data.success) {

                    const modal = bootstrap.Modal.getInstance(document.getElementById('imageEditorModal'));
                    modal.hide();

                    // Refresh just this media item to show updated thumbnail
                    fetch(`/media/${currentMediaId}/row?t=${Date.now()}`)
                        .then(res => res.text())
                        .then(html => {
                            const mediaCard = document.querySelector(`[data-media-id="${currentMediaId}"]`);
                            if (mediaCard) {
                                // Create temp div to parse HTML
                                const temp = document.createElement('div');
                                temp.innerHTML = html;
                                const newCard = temp.firstElementChild;

                                // Replace old card with new one
                                mediaCard.parentNode.replaceChild(newCard, mediaCard);
                            } else {
                                // Fallback to full reload if card not found
                                window.location.reload();
                            }
                        })
                        .catch(() => window.location.reload());
                } else {
                    console.error('Server reported failure:', data);
                    window.showToast('Failed to save image: ' + (data.message || 'Unknown error'), 'error');
                    btn.disabled = false;
                    btn.innerHTML = originalText;
                }
            })
            .catch(error => {
                console.error('Error saving image:', error);
                window.showToast('An error occurred while saving.', 'error');
                btn.disabled = false;
                btn.innerHTML = originalText;
            });
    }, 'image/jpeg', 0.9);
};
