(function () {
    'use strict';

    let items = [];
    let deleteId = null;
    let users = [];
    let deleteUserId = null;
    let currentUserId = null;
    const selectedVocabularyIds = new Set();
    let vocabularyDataTable = null;

    const tableBody = document.querySelector('#vocabularyTable tbody');
    const searchInput = document.getElementById('vocabularySearch');
    const usersTableBody = document.querySelector('#usersTable tbody');
    const userSearchInput = document.getElementById('userSearch');
    const vocabularyTabButton = document.querySelector('[data-bs-target="#vocabularyTab"]');
    const usersTabButton = document.querySelector('[data-bs-target="#usersTab"]');
    const editModalEl = document.getElementById('editModal');
    const deleteModalEl = document.getElementById('deleteModal');
    const editUserModalEl = document.getElementById('editUserModal');
    const deleteUserModalEl = document.getElementById('deleteUserModal');
    const selectAllVocabulary = document.getElementById('selectAllVocabulary');
    const bulkDeactivateBtn = document.getElementById('bulkDeactivate');
    const bulkResetBtn = document.getElementById('bulkReset');
    const bulkDeleteBtn = document.getElementById('bulkDelete');
    const editModal = editModalEl ? new bootstrap.Modal(editModalEl) : null;
    const deleteModal = deleteModalEl ? new bootstrap.Modal(deleteModalEl) : null;
    const editUserModal = editUserModalEl ? new bootstrap.Modal(editUserModalEl) : null;
    const deleteUserModal = deleteUserModalEl ? new bootstrap.Modal(deleteUserModalEl) : null;
    let usersDataTable = null;

    function filteredItems() {
        const query = (searchInput?.value || '').toLowerCase();
        if (!query) return items;
        return items.filter((item) => `${item.english_text} ${item.french_text}`.toLowerCase().includes(query));
    }

    function badge(value, yesText, noText) {
        return value === '1' || value === 1
            ? `<span class="badge text-bg-success">${yesText}</span>`
            : `<span class="badge text-bg-secondary">${noText}</span>`;
    }

    function filteredUsers() {
        const query = (userSearchInput?.value || '').toLowerCase();
        if (!query) return users;
        return users.filter((user) => `${user.username} ${user.role}`.toLowerCase().includes(query));
    }

    function clearDataTableState(tableId) {
        try {
            Object.keys(localStorage).forEach((key) => {
                if (key.startsWith(`DataTables_${tableId}`)) localStorage.removeItem(key);
            });
        } catch (error) {
            // localStorage can be unavailable in some browser privacy modes.
        }
    }

    function destroyVocabularyDataTable() {
        if (!vocabularyDataTable) return;
        vocabularyDataTable.destroy();
        vocabularyDataTable = null;
    }

    function destroyUsersDataTable() {
        if (!usersDataTable) return;
        usersDataTable.destroy();
        usersDataTable = null;
    }

    function visibleVocabularyIds() {
        if (!vocabularyDataTable) return filteredItems().map((item) => String(item.id));
        return vocabularyDataTable.rows({ search: 'applied' }).nodes().toArray().map((row) => String(row.dataset.id));
    }

    function syncVisibleVocabularySelection() {
        document.querySelectorAll('#vocabularyTable .vocabulary-select').forEach((checkbox) => {
            checkbox.checked = selectedVocabularyIds.has(String(checkbox.value));
        });
        updateBulkControls();
    }

    function adjustVocabularyDataTable() {
        if (!vocabularyDataTable) return;
        vocabularyDataTable.columns.adjust().draw(false);
        syncVisibleVocabularySelection();
    }

    function showVocabularyTab() {
        if (!vocabularyTabButton || typeof bootstrap === 'undefined') return Promise.resolve();
        if (vocabularyTabButton.classList.contains('active')) return Promise.resolve();

        return new Promise((resolve) => {
            let settled = false;
            const finish = () => {
                if (settled) return;
                settled = true;
                vocabularyTabButton.removeEventListener('shown.bs.tab', finish);
                resolve();
            };

            vocabularyTabButton.addEventListener('shown.bs.tab', finish, { once: true });
            bootstrap.Tab.getOrCreateInstance(vocabularyTabButton).show();
            window.setTimeout(finish, 400);
        });
    }

    function clearVocabularySearch() {
        if (searchInput) searchInput.value = '';
        if (vocabularyDataTable) vocabularyDataTable.search('').draw();
    }

    function adjustUsersDataTable() {
        if (!usersDataTable) return;
        usersDataTable.columns.adjust().draw(false);
    }

    function initVocabularyDataTable() {
        if (!tableBody || items.length === 0 || typeof DataTable === 'undefined') return;
        clearDataTableState('vocabularyTable');
        vocabularyDataTable = new DataTable('#vocabularyTable', {
            columnDefs: [
                { targets: [0, 9], orderable: false, searchable: false },
                { targets: [5, 6], type: 'num' },
            ],
            order: [[7, 'desc']],
            pageLength: 25,
            scrollX: true,
            scrollY: '55vh',
            scrollCollapse: true,
            stateSave: false,
            layout: {
                topStart: 'pageLength',
                topEnd: null,
                bottomStart: 'info',
                bottomEnd: 'paging',
            },
        });
        vocabularyDataTable.search(searchInput?.value || '').draw();
        vocabularyDataTable.on('draw', syncVisibleVocabularySelection);
    }

    function initUsersDataTable() {
        if (!usersTableBody || users.length === 0 || typeof DataTable === 'undefined') return;
        clearDataTableState('usersTable');
        usersDataTable = new DataTable('#usersTable', {
            columnDefs: [
                { targets: [5], orderable: false, searchable: false },
            ],
            order: [[0, 'asc']],
            autoWidth: false,
            pageLength: 25,
            scrollX: true,
            scrollY: '55vh',
            scrollCollapse: true,
            stateSave: false,
            layout: {
                topStart: 'pageLength',
                topEnd: null,
                bottomStart: 'info',
                bottomEnd: 'paging',
            },
        });
        usersDataTable.search(userSearchInput?.value || '').draw();
    }

    function renderTable() {
        if (!tableBody) return;
        destroyVocabularyDataTable();
        const visibleItems = typeof DataTable === 'undefined' ? filteredItems() : items;
        const rows = visibleItems.map((item) => `
            <tr data-id="${item.id}">
                <td data-label="Select"><input class="form-check-input vocabulary-select" type="checkbox" value="${item.id}" aria-label="Select ${escapeHtml(item.english_text)}" ${selectedVocabularyIds.has(String(item.id)) ? 'checked' : ''}></td>
                <td data-label="English">${escapeHtml(item.english_text)}</td>
                <td data-label="French">${escapeHtml(item.french_text)}</td>
                <td data-label="Active">${badge(item.is_active, 'Active', 'Inactive')}</td>
                <td data-label="Completed">${badge(item.is_completed, 'Completed', 'Open')}</td>
                <td data-label="Times Shown">${Number(item.times_shown || 0)}</td>
                <td data-label="Times Pronounced">${Number(item.times_pronounced || 0)}</td>
                <td data-label="Date Added">${escapeHtml(item.created_at || '')}</td>
                <td data-label="Date Completed">${escapeHtml(item.completed_at || '')}</td>
                <td data-label="Actions" class="text-end action-buttons">
                    <div class="btn-group btn-group-sm" role="group">
                        <button class="btn btn-outline-primary" data-action="edit" type="button">Edit</button>
                        <button class="btn btn-outline-secondary" data-action="toggle" type="button">${Number(item.is_active) ? 'Deactivate' : 'Activate'}</button>
                        <button class="btn btn-outline-success" data-action="reset" type="button">Reset</button>
                        <button class="btn btn-outline-danger" data-action="delete" type="button">Delete</button>
                    </div>
                </td>
            </tr>`).join('');
        tableBody.innerHTML = rows || '<tr><td colspan="10" class="text-center text-secondary py-4">No vocabulary found.</td></tr>';
        initVocabularyDataTable();
        updateBulkControls();
    }

    function updateBulkControls() {
        const selectedCount = selectedVocabularyIds.size;
        [bulkDeactivateBtn, bulkResetBtn, bulkDeleteBtn].forEach((button) => {
            if (button) button.disabled = selectedCount === 0;
        });
        if (!selectAllVocabulary) return;
        const visibleIds = visibleVocabularyIds();
        const selectedVisibleCount = visibleIds.filter((id) => selectedVocabularyIds.has(id)).length;
        selectAllVocabulary.checked = visibleIds.length > 0 && selectedVisibleCount === visibleIds.length;
        selectAllVocabulary.indeterminate = selectedVisibleCount > 0 && selectedVisibleCount < visibleIds.length;
    }

    function renderUsersTable() {
        if (!usersTableBody) return;
        destroyUsersDataTable();
        const visibleUsers = typeof DataTable === 'undefined' ? filteredUsers() : users;
        const rows = visibleUsers.map((user) => {
            const isCurrentUser = Number(user.id) === Number(currentUserId);
            return `
            <tr data-id="${user.id}">
                <td data-label="Username">${escapeHtml(user.username)}${isCurrentUser ? ' <span class="badge text-bg-primary ms-1">You</span>' : ''}</td>
                <td data-label="Role">${user.role === 'admin' ? '<span class="badge text-bg-dark">Admin</span>' : '<span class="badge text-bg-secondary">User</span>'}</td>
                <td data-label="Password Change">${badge(user.force_password_change, 'Required', 'Current')}</td>
                <td data-label="Created">${escapeHtml(user.created_at || '')}</td>
                <td data-label="Updated">${escapeHtml(user.updated_at || '')}</td>
                <td data-label="Actions" class="text-end action-buttons">
                    <div class="btn-group btn-group-sm" role="group">
                        <button class="btn btn-outline-primary" data-user-action="edit" type="button">Edit</button>
                        <button class="btn btn-outline-danger" data-user-action="delete" type="button" ${isCurrentUser ? 'disabled' : ''}>Delete</button>
                    </div>
                </td>
            </tr>`;
        }).join('');
        usersTableBody.innerHTML = rows || '<tr><td colspan="6" class="text-center text-secondary py-4">No users found.</td></tr>';
        initUsersDataTable();
    }

    async function loadItems() {
        const result = await apiPost('api/vocabulary.php', { action: 'list' });
        if (result.success) {
            items = result.items || [];
            const currentIds = new Set(items.map((item) => String(item.id)));
            selectedVocabularyIds.forEach((id) => {
                if (!currentIds.has(id)) selectedVocabularyIds.delete(id);
            });
            renderTable();
        } else {
            showToast(result.message || 'Unable to load vocabulary.', 'error');
        }
    }

    async function loadUsers() {
        if (!usersTableBody) return;
        const result = await apiPost('api/users.php', { action: 'list' });
        if (result.success) {
            users = result.items || [];
            currentUserId = result.current_user_id;
            renderUsersTable();
        } else {
            showToast(result.message || 'Unable to load users.', 'error');
        }
    }

    async function runAction(action, id) {
        const result = await apiPost('api/vocabulary.php', { action, id });
        showToast(result.message || 'Done.', result.success ? 'success' : 'error');
        if (result.success) loadItems();
    }

    async function runBulkAction(action, message) {
        const ids = Array.from(selectedVocabularyIds);
        if (ids.length === 0) return;
        if (action === 'bulk_delete' && !confirm(`Delete ${ids.length} selected vocabulary entries?`)) return;
        const form = new FormData();
        form.append('action', action);
        ids.forEach((id) => form.append('ids[]', id));
        const result = await apiPost('api/vocabulary.php', form);
        showToast(result.message || message, result.success ? 'success' : 'error');
        if (result.success) {
            selectedVocabularyIds.clear();
            await loadItems();
        }
    }

    document.getElementById('addVocabularyForm')?.addEventListener('submit', async (event) => {
        event.preventDefault();
        const formElement = event.currentTarget;
        const submitButton = formElement.querySelector('button[type="submit"]');
        const originalText = submitButton?.textContent;
        const form = new FormData(formElement);
        form.append('action', 'create');
        if (submitButton) {
            submitButton.disabled = true;
            submitButton.textContent = 'Translating...';
        }
        const result = await apiPost('api/vocabulary.php', form);
        if (submitButton) {
            submitButton.disabled = false;
            submitButton.textContent = originalText;
        }
        showToast(result.message || 'Vocabulary saved.', result.success ? 'success' : 'error');
        if (result.success) {
            formElement.reset();
            await loadItems();
        }
    });

    tableBody?.addEventListener('click', (event) => {
        const button = event.target.closest('button[data-action]');
        if (!button) return;
        const id = Number(button.closest('tr').dataset.id);
        const item = items.find((entry) => Number(entry.id) === id);
        if (!item) return;
        const action = button.dataset.action;

        if (action === 'edit') {
            const form = document.getElementById('editVocabularyForm');
            form.elements.id.value = item.id;
            form.elements.english_text.value = item.english_text;
            form.elements.french_text.value = item.french_text;
            editModal.show();
        } else if (action === 'delete') {
            deleteId = id;
            deleteModal.show();
        } else if (action === 'toggle') {
            runAction('toggle_active', id);
        } else if (action === 'reset') {
            runAction('reset_one', id);
        }
    });

    tableBody?.addEventListener('change', (event) => {
        const checkbox = event.target.closest('.vocabulary-select');
        if (!checkbox) return;
        if (checkbox.checked) {
            selectedVocabularyIds.add(String(checkbox.value));
        } else {
            selectedVocabularyIds.delete(String(checkbox.value));
        }
        updateBulkControls();
    });

    selectAllVocabulary?.addEventListener('change', () => {
        visibleVocabularyIds().forEach((id) => {
            if (selectAllVocabulary.checked) {
                selectedVocabularyIds.add(id);
            } else {
                selectedVocabularyIds.delete(id);
            }
        });
        syncVisibleVocabularySelection();
    });

    bulkDeactivateBtn?.addEventListener('click', () => runBulkAction('bulk_deactivate', 'Selected cards deactivated.'));
    bulkResetBtn?.addEventListener('click', () => runBulkAction('bulk_reset', 'Selected cards reset.'));
    bulkDeleteBtn?.addEventListener('click', () => runBulkAction('bulk_delete', 'Selected cards deleted.'));

    document.getElementById('editVocabularyForm')?.addEventListener('submit', async (event) => {
        event.preventDefault();
        const formElement = event.currentTarget;
        const form = new FormData(formElement);
        form.append('action', 'update');
        const result = await apiPost('api/vocabulary.php', form);
        showToast(result.message || 'Vocabulary updated.', result.success ? 'success' : 'error');
        if (result.success) {
            editModal.hide();
            loadItems();
        }
    });

    document.getElementById('confirmDelete')?.addEventListener('click', async () => {
        if (!deleteId) return;
        const result = await apiPost('api/vocabulary.php', { action: 'delete', id: deleteId });
        showToast(result.message || 'Vocabulary deleted.', result.success ? 'success' : 'error');
        deleteModal.hide();
        deleteId = null;
        if (result.success) loadItems();
    });

    document.getElementById('bulkImportForm')?.addEventListener('submit', async (event) => {
        event.preventDefault();
        const formElement = event.currentTarget;
        const submitButton = formElement.querySelector('button[type="submit"]');
        const spinner = submitButton?.querySelector('.spinner-border');
        const label = submitButton?.querySelector('.bulk-import-label');
        const originalText = label?.textContent;
        const form = new FormData(formElement);
        form.append('action', 'bulk_import');
        if (submitButton) {
            submitButton.disabled = true;
            submitButton.setAttribute('aria-busy', 'true');
            spinner?.classList.remove('d-none');
            if (label) label.textContent = 'Importing...';
        }
        try {
            const result = await apiPost('api/vocabulary.php', form);
            showToast(result.message || 'Import finished.', result.success ? 'success' : 'error');
            if (result.success) {
                formElement.reset();
                clearVocabularySearch();
                await showVocabularyTab();
                await loadItems();
                window.requestAnimationFrame(adjustVocabularyDataTable);
            }
        } catch (error) {
            showToast('Import failed. Check your connection and try again.', 'error');
        } finally {
            if (submitButton) {
                submitButton.disabled = false;
                submitButton.removeAttribute('aria-busy');
                spinner?.classList.add('d-none');
                if (label && originalText) label.textContent = originalText;
            }
        }
    });

    document.getElementById('addUserForm')?.addEventListener('submit', async (event) => {
        event.preventDefault();
        const formElement = event.currentTarget;
        const form = new FormData(formElement);
        form.append('action', 'create');
        const result = await apiPost('api/users.php', form);
        showToast(result.message || 'User saved.', result.success ? 'success' : 'error');
        if (result.success) {
            formElement.reset();
            formElement.elements.force_password_change.checked = true;
            await loadUsers();
        }
    });

    usersTableBody?.addEventListener('click', (event) => {
        const button = event.target.closest('button[data-user-action]');
        if (!button) return;
        const id = Number(button.closest('tr').dataset.id);
        const user = users.find((entry) => Number(entry.id) === id);
        if (!user) return;
        const action = button.dataset.userAction;

        if (action === 'edit') {
            const form = document.getElementById('editUserForm');
            form.elements.id.value = user.id;
            form.elements.username.value = user.username;
            form.elements.role.value = user.role;
            form.elements.password.value = '';
            form.elements.force_password_change.checked = Number(user.force_password_change) === 1;
            editUserModal.show();
        } else if (action === 'delete') {
            if (Number(id) === Number(currentUserId)) {
                showToast('You cannot delete your own account.', 'warning');
                return;
            }
            deleteUserId = id;
            deleteUserModal.show();
        }
    });

    document.getElementById('editUserForm')?.addEventListener('submit', async (event) => {
        event.preventDefault();
        const formElement = event.currentTarget;
        const form = new FormData(formElement);
        form.append('action', 'update');
        const result = await apiPost('api/users.php', form);
        showToast(result.message || 'User updated.', result.success ? 'success' : 'error');
        if (result.success) {
            editUserModal.hide();
            loadUsers();
        }
    });

    document.getElementById('confirmUserDelete')?.addEventListener('click', async () => {
        if (!deleteUserId) return;
        if (Number(deleteUserId) === Number(currentUserId)) {
            showToast('You cannot delete your own account.', 'warning');
            deleteUserModal.hide();
            deleteUserId = null;
            return;
        }
        const result = await apiPost('api/users.php', { action: 'delete', id: deleteUserId });
        showToast(result.message || 'User deleted.', result.success ? 'success' : 'error');
        deleteUserModal.hide();
        deleteUserId = null;
        if (result.success) loadUsers();
    });

    document.getElementById('resetAllCompleted')?.addEventListener('click', async () => {
        const result = await apiPost('api/reset_completed.php');
        showToast(result.message || 'Completed cards reset.', result.success ? 'success' : 'error');
        if (result.success) loadItems();
    });

    searchInput?.addEventListener('input', () => {
        if (vocabularyDataTable) {
            vocabularyDataTable.search(searchInput.value).draw();
            updateBulkControls();
            return;
        }
        renderTable();
    });
    userSearchInput?.addEventListener('input', () => {
        if (usersDataTable) {
            usersDataTable.search(userSearchInput.value).draw();
            return;
        }
        renderUsersTable();
    });
    vocabularyTabButton?.addEventListener('shown.bs.tab', adjustVocabularyDataTable);
    usersTabButton?.addEventListener('shown.bs.tab', adjustUsersDataTable);
    document.addEventListener('DOMContentLoaded', () => {
        loadItems();
        loadUsers();
    });
}());
