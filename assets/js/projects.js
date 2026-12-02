document.addEventListener('DOMContentLoaded', () => {
    const projectForm = document.getElementById('projectForm');
    const submitProjectBtn = document.getElementById('submitProjectBtn');
    const projectModal = document.getElementById('projectModal');
    const projectTitle = projectForm && projectForm.elements.namedItem('title');
    const projectId = projectForm && projectForm.elements.namedItem('project_id');
    const projectReferenceCode = document.getElementById('projectReferenceCode');
    const budgetCategory = projectForm && projectForm.elements.namedItem('budget_category');
    const customBudgetCategory = document.getElementById('customBudgetCategory');
    const projectStartDate = projectForm && projectForm.elements.namedItem('start_date');
    const projectFinishDate = projectForm && projectForm.elements.namedItem('finish_date');

    const updateCustomBudgetCategory = () => {
        if (!budgetCategory || !customBudgetCategory) {
            return;
        }
        const isOther = budgetCategory.value === 'Other';
        customBudgetCategory.classList.toggle('hidden', !isOther);
        customBudgetCategory.required = isOther;
        if (!isOther) {
            customBudgetCategory.value = '';
        }
    };

    if (budgetCategory && customBudgetCategory) {
        budgetCategory.addEventListener('change', updateCustomBudgetCategory);
        updateCustomBudgetCategory();
    }

    const validateProjectDates = () => {
        const invalidRange = projectStartDate.value !== '' && projectFinishDate.value !== '' &&
            projectFinishDate.value < projectStartDate.value;
        projectFinishDate.setCustomValidity(invalidRange ? 'Finish date cannot be before start date.' : '');
        return !invalidRange;
    };

    if (projectStartDate && projectFinishDate) {
        projectStartDate.addEventListener('input', validateProjectDates);
        projectFinishDate.addEventListener('input', validateProjectDates);
    }

    const resetProjectForm = () => {
        projectForm.reset();
        projectId.value = '';
        projectReferenceCode.value = '';
        projectReferenceCode.placeholder = 'Generated automatically when saved';
        document.getElementById('modal-title').textContent = 'Register New Project';
        submitProjectBtn.textContent = 'Save Project';
        updateCustomBudgetCategory();
    };

    const registerProjectButton = document.getElementById('registerProjectButton');
    if (registerProjectButton) {
        registerProjectButton.addEventListener('click', () => {
            resetProjectForm();
            projectModal.classList.remove('hidden');
        });
    }

    document.querySelectorAll('[data-action="edit-project"]').forEach((button) => {
        button.addEventListener('click', () => {
            const project = JSON.parse(button.dataset.project);
            resetProjectForm();
            projectId.value = project.id;
            projectTitle.value = project.title;
            projectForm.elements.namedItem('budget').value = project.budget;
            projectForm.elements.namedItem('description').value = project.description;
            projectStartDate.value = project.start_date || '';
            projectFinishDate.value = project.finish_date || '';
            projectForm.elements.namedItem('contractor').value = project.contractor || '';
            projectReferenceCode.value = project.reference_code;

            const categoryOption = Array.from(budgetCategory.options).find((option) => option.value === project.budget_category);
            if (categoryOption && project.budget_category !== 'Other') {
                budgetCategory.value = project.budget_category;
                customBudgetCategory.value = '';
            } else {
                budgetCategory.value = 'Other';
                customBudgetCategory.value = project.budget_category;
            }
            updateCustomBudgetCategory();

            document.getElementById('modal-title').textContent = 'Edit Project';
            submitProjectBtn.textContent = 'Save Changes';
            projectModal.classList.remove('hidden');
        });
    });

    document.querySelectorAll('[data-action="delete-project"]').forEach((button) => {
        button.addEventListener('click', async () => {
            const confirmation = await Swal.fire({
                title: 'Delete this project?',
                text: 'This will also permanently delete its transactions, milestones, and feedback.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Delete Project',
                confirmButtonColor: '#dc2626',
                cancelButtonColor: '#64748b'
            });
            if (!confirmation.isConfirmed) {
                return;
            }

            button.disabled = true;
            const formData = new FormData();
            formData.append('project_id', button.dataset.projectId);
            formData.append('project_csrf_token', projectForm.elements.namedItem('project_csrf_token').value);
            try {
                const response = await fetch('api/projects/delete', { method: 'POST', body: formData });
                const data = await response.json();
                if (!response.ok || !data.success) {
                    throw new Error(data.message || 'Failed to delete project.');
                }
                await Swal.fire({ title: 'Deleted', text: data.message, icon: 'success', confirmButtonColor: '#0f172a' });
                window.location.reload();
            } catch (error) {
                Swal.fire({
                    title: 'Unable to delete project',
                    text: error.message || 'An error occurred. Please try again.',
                    icon: 'error',
                    confirmButtonColor: '#0f172a'
                });
            } finally {
                button.disabled = false;
            }
        });
    });

    if (projectForm) {
        projectForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (!validateProjectDates()) {
                projectFinishDate.reportValidity();
                return;
            }

            const formData = new FormData(projectForm);
            const isEditing = projectId.value !== '';
            const endpoint = isEditing ? 'api/projects/update' : 'api/projects/create';
            submitProjectBtn.textContent = 'Saving...';
            submitProjectBtn.disabled = true;

            try {
                const response = await fetch(endpoint, {
                    method: 'POST',
                    body: formData
                });
                const data = await response.json();

                if (!response.ok || !data.success) {
                    throw new Error(data.message || (isEditing ? 'Failed to update project.' : 'Failed to register project.'));
                }

                await Swal.fire({
                    title: 'Success!',
                    text: data.message,
                    icon: 'success',
                    confirmButtonText: 'Okay',
                    confirmButtonColor: '#0f172a'
                });
                window.location.reload();
            } catch (error) {
                Swal.fire({
                    title: 'Something went wrong',
                    text: error.message || 'An error occurred. Please try again later.',
                    icon: 'error',
                    confirmButtonColor: '#0f172a'
                });
            } finally {
                submitProjectBtn.disabled = false;
                submitProjectBtn.textContent = isEditing ? 'Save Changes' : 'Save Project';
            }
        });
    }
});
