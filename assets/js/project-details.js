document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('projectDetailsForm');
    const saveButton = document.getElementById('saveProjectDetailsBtn');
    const modal = document.getElementById('projectDetailsModal');
    const openButton = document.getElementById('openProjectDetailsButton');
    const budgetCategory = document.getElementById('projectBudgetCategory');
    const customBudgetCategory = document.getElementById('customProjectBudgetCategory');
    const startDate = document.getElementById('projectStartDate');
    const finishDate = document.getElementById('projectFinishDate');
    const projectImagesInput = document.getElementById('projectImagesInput');
    const projectImagesStatus = document.getElementById('projectImagesStatus');
    const projectImagesPreview = document.getElementById('projectImagesPreview');

    if (!form) {
        return;
    }

    const removeProjectImageInputs = Array.from(form.querySelectorAll('[data-remove-project-image]'));
    let previewUrls = [];
    const updateProjectImagePreview = () => {
        previewUrls.forEach((url) => URL.revokeObjectURL(url));
        previewUrls = [];
        projectImagesPreview.replaceChildren();

        const selectedImages = Array.from(projectImagesInput.files);
        const existingCount = Number(projectImagesInput.dataset.existingCount || 0);
        const removedCount = removeProjectImageInputs.filter((input) => input.checked).length;
        const remainingCount = existingCount - removedCount;
        const invalidType = selectedImages.some((file) => !['image/jpeg', 'image/png', 'image/webp'].includes(file.type));
        const oversizedImage = selectedImages.some((file) => file.size > 5 * 1024 * 1024);
        const tooManyImages = remainingCount + selectedImages.length > 5;

        projectImagesInput.setCustomValidity(
            tooManyImages
                ? 'A project can have a maximum of 5 photos, including photos already saved.'
                : invalidType
                    ? 'Choose JPEG, PNG, or WebP project photos.'
                    : oversizedImage
                        ? 'Each project photo must be 5 MB or smaller.'
                        : ''
        );

        if (tooManyImages || invalidType || oversizedImage) {
            projectImagesStatus.textContent = projectImagesInput.validationMessage;
            projectImagesStatus.className = 'mt-2 text-xs text-red-600';
            return;
        }

        const totalCount = remainingCount + selectedImages.length;
        projectImagesStatus.textContent = selectedImages.length || removedCount
            ? totalCount + ' of 5 project photos will remain after saving.'
            : remainingCount + ' of 5 project photos saved. You can add ' + (5 - remainingCount) + ' more.';
        projectImagesStatus.className = 'mt-2 text-xs text-slate-500';

        selectedImages.forEach((file) => {
            const url = URL.createObjectURL(file);
            previewUrls.push(url);
            const figure = document.createElement('figure');
            figure.className = 'overflow-hidden rounded-lg border border-slate-200 bg-slate-50';
            const image = document.createElement('img');
            image.src = url;
            image.alt = 'Selected project photo preview';
            image.className = 'h-28 w-full object-cover';
            const caption = document.createElement('figcaption');
            caption.className = 'truncate px-2 py-1 text-xs text-slate-500';
            caption.textContent = file.name;
            figure.append(image, caption);
            projectImagesPreview.appendChild(figure);
        });
    };

    if (projectImagesInput && projectImagesStatus && projectImagesPreview) {
        projectImagesInput.addEventListener('change', updateProjectImagePreview);
        removeProjectImageInputs.forEach((input) => input.addEventListener('change', updateProjectImagePreview));
        updateProjectImagePreview();
    }

    document.body.appendChild(modal);
    if (openButton) {
        openButton.addEventListener('click', () => {
            modal.classList.remove('hidden');
            modal.style.display = 'block';
        });
    }

    modal.querySelectorAll('[data-close-project-details]').forEach((button) => {
        button.addEventListener('click', () => {
            modal.classList.add('hidden');
            modal.style.display = '';
        });
    });

    const updateCustomCategory = () => {
        const isOther = budgetCategory.value === 'Other';
        customBudgetCategory.classList.toggle('hidden', !isOther);
        customBudgetCategory.required = isOther;
        if (!isOther) {
            customBudgetCategory.value = '';
        }
    };

    const validateDates = () => {
        const invalidRange = startDate.value !== '' && finishDate.value !== '' && finishDate.value < startDate.value;
        finishDate.setCustomValidity(invalidRange ? 'Finish date cannot be before start date.' : '');
        return !invalidRange;
    };

    budgetCategory.addEventListener('change', updateCustomCategory);
    startDate.addEventListener('input', validateDates);
    finishDate.addEventListener('input', validateDates);

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (projectImagesInput && !projectImagesInput.checkValidity()) {
            projectImagesInput.reportValidity();
            return;
        }
        if (!validateDates()) {
            finishDate.reportValidity();
            return;
        }

        saveButton.disabled = true;
        saveButton.textContent = 'Saving...';
        try {
            const response = await fetch('api/projects/submit_details', {
                method: 'POST',
                body: new FormData(form)
            });
            const data = await response.json();
            if (!response.ok || !data.success) {
                throw new Error(data.message || 'Failed to update project details.');
            }

            await Swal.fire({
                title: 'Saved',
                text: data.message,
                icon: 'success',
                confirmButtonColor: '#0f172a'
            });
            window.location.reload();
        } catch (error) {
            await Swal.fire({
                title: 'Unable to save project details',
                text: error.message || 'An error occurred. Please try again.',
                icon: 'error',
                confirmButtonColor: '#0f172a'
            });
        } finally {
            saveButton.disabled = false;
            saveButton.textContent = 'Save & Submit for Review';
        }
    });

    updateCustomCategory();
    validateDates();
});
