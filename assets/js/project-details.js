document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('projectDetailsForm');
    const saveButton = document.getElementById('saveProjectDetailsBtn');
    const modal = document.getElementById('projectDetailsModal');
    const openButton = document.getElementById('openProjectDetailsButton');
    const budgetCategory = document.getElementById('projectBudgetCategory');
    const customBudgetCategory = document.getElementById('customProjectBudgetCategory');
    const startDate = document.getElementById('projectStartDate');
    const finishDate = document.getElementById('projectFinishDate');

    if (!form) {
        return;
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
