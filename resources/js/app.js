import $ from 'jquery';
import * as bootstrap from 'bootstrap';
import Sortable from 'sortablejs';
import 'bootstrap';

window.$ = window.jQuery = $;
window.bootstrap = bootstrap;

const dbName = 'task-dashboard-v1';
const metaStore = 'meta';
const taskStore = 'tasks';
const userStore = 'users';
const statusStore = 'statuses';
const orgStore = 'organizations';
const pendingStore = 'pending';

const uuid = () => {
    const bytes = new Uint8Array(16);
    (globalThis.crypto ?? globalThis.msCrypto ?? (typeof crypto !== 'undefined' ? crypto : null))?.getRandomValues?.(bytes);
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    return [...bytes].map((b) => b.toString(16).padStart(2, '0')).join('').replace(/(.{8})(.{4})(.{4})(.{4})(.{12})/, '$1-$2-$3-$4-$5');
};

class IndexedStore {
    constructor() {
        this.dbPromise = this.open();
    }

    open() {
        return new Promise((resolve, reject) => {
            const request = indexedDB.open(dbName, 1);

            request.onupgradeneeded = () => {
                const db = request.result;

                if (!db.objectStoreNames.contains(metaStore)) {
                    db.createObjectStore(metaStore, { keyPath: 'key' });
                }

                if (!db.objectStoreNames.contains(taskStore)) {
                    db.createObjectStore(taskStore, { keyPath: 'uuid' });
                }

                if (!db.objectStoreNames.contains(userStore)) {
                    db.createObjectStore(userStore, { keyPath: 'id' });
                }

                if (!db.objectStoreNames.contains(statusStore)) {
                    db.createObjectStore(statusStore, { keyPath: 'uuid' });
                }

                if (!db.objectStoreNames.contains(orgStore)) {
                    db.createObjectStore(orgStore, { keyPath: 'uuid' });
                }

                if (!db.objectStoreNames.contains(pendingStore)) {
                    db.createObjectStore(pendingStore, { keyPath: 'id', autoIncrement: true });
                }
            };

            request.onsuccess = () => resolve(request.result);
            request.onerror = () => reject(request.error);
        });
    }

    async transact(storeName, mode, callback) {
        const db = await this.dbPromise;

        return new Promise((resolve, reject) => {
            const transaction = db.transaction(storeName, mode);
            const store = transaction.objectStore(storeName);
            const result = callback(store);

            transaction.oncomplete = () => resolve(result);
            transaction.onerror = () => reject(transaction.error);
        });
    }

    async putMany(storeName, records) {
        if (!records.length) {
            return;
        }

        await this.transact(storeName, 'readwrite', (store) => {
            records.forEach((record) => store.put(record));
        });
    }

    async deleteMany(storeName, keys) {
        if (!keys.length) {
            return;
        }

        await this.transact(storeName, 'readwrite', (store) => {
            keys.forEach((key) => store.delete(key));
        });
    }

    async all(storeName) {
        const db = await this.dbPromise;

        return new Promise((resolve, reject) => {
            const transaction = db.transaction(storeName, 'readonly');
            const request = transaction.objectStore(storeName).getAll();
            request.onsuccess = () => resolve(request.result);
            request.onerror = () => reject(request.error);
        });
    }

    async getMeta(key) {
        const db = await this.dbPromise;

        return new Promise((resolve, reject) => {
            const transaction = db.transaction(metaStore, 'readonly');
            const request = transaction.objectStore(metaStore).get(key);
            request.onsuccess = () => resolve(request.result?.value ?? null);
            request.onerror = () => reject(request.error);
        });
    }

    async setMeta(key, value) {
        await this.transact(metaStore, 'readwrite', (store) => {
            store.put({ key, value });
        });
    }
}

class TaskDashboard {
    constructor(root) {
        this.root = root;
        this.store = new IndexedStore();
        this.state = {
            currentUser: null,
            tasks: [],
            users: [],
            statuses: [],
            organizations: [],
            filters: {
                search: '',
                status: '',
                organization: '',
                assignee: '',
                mine: false,
            },
            view: 'table',
            boardSortables: [],
        };
        this.panel = bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('taskPanel'));
        this.syncInFlight = false;
    }

    async init() {
        this.bindEvents();
        await this.hydrateFromCache();
        await this.trySync();
        this.registerServiceWorker();
        window.addEventListener('online', () => this.trySync());
        window.addEventListener('offline', () => this.setSyncState('Offline mode', 'warning'));
    }

    bindEvents() {
        $('#searchFilter').on('input', () => {
            this.state.filters.search = $('#searchFilter').val();
            this.render();
        });

        $('#statusFilter, #organizationFilter, #assigneeFilter').on('change', () => {
            this.state.filters.status = $('#statusFilter').val();
            this.state.filters.organization = $('#organizationFilter').val();
            this.state.filters.assignee = $('#assigneeFilter').val();
            this.render();
        });

        $('#mineFilter').on('change', () => {
            this.state.filters.mine = $('#mineFilter').is(':checked');
            this.render();
        });

        $('[data-view-mode]').on('click', (event) => {
            this.state.view = $(event.currentTarget).data('view-mode');
            $('[data-view-mode]').removeClass('active btn-dark').addClass('btn-outline-dark');
            $(event.currentTarget).removeClass('btn-outline-dark').addClass('active btn-dark');
            this.render();
        });

        $('#refreshDashboard').on('click', () => this.trySync(true));
        $('#openTaskModal').on('click', () => this.openTaskModal());
        $('#taskForm').on('submit', (event) => this.handleTaskSubmit(event));
        $('#finishAllChecklist').on('click', () => {
            $('#checklistContainer input[type="checkbox"]').prop('checked', true);
        });
        $('#addChecklistItem').on('click', () => this.addChecklistRow());
        $('#taskTableBody').on('click', '[data-edit-task]', (event) => this.openTaskModal($(event.currentTarget).data('edit-task')));
        $('#taskBoard').on('click', '[data-edit-task]', (event) => this.openTaskModal($(event.currentTarget).data('edit-task')));
        $('#taskTableBody, #taskBoard').on('click', '[data-delete-task]', (event) => this.deleteTask($(event.currentTarget).data('delete-task')));
    }

    async hydrateFromCache() {
        const [tasks, users, statuses, organizations, currentUser] = await Promise.all([
            this.store.all(taskStore),
            this.store.all(userStore),
            this.store.all(statusStore),
            this.store.all(orgStore),
            this.store.getMeta('current_user'),
        ]);

        this.state.tasks = tasks;
        this.state.users = users;
        this.state.statuses = statuses.sort((a, b) => a.sort_order - b.sort_order);
        this.state.organizations = organizations.sort((a, b) => a.name.localeCompare(b.name));
        this.state.currentUser = currentUser;
        this.render();
    }

    async trySync(forceBootstrap = false) {
        if (this.syncInFlight) {
            return;
        }

        this.syncInFlight = true;
        this.setSyncState('Syncing...', 'info');

        try {
            await this.flushPending();

            const cursor = forceBootstrap ? null : await this.store.getMeta('cursor');
            const endpoint = cursor ? `${this.root.dataset.pullUrl}?since=${encodeURIComponent(cursor)}` : this.root.dataset.bootstrapUrl;
            const response = await fetch(endpoint, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });

            if (!response.ok) {
                throw new Error('Sync failed');
            }

            const payload = await response.json();
            await this.applyPayload(payload);
            this.setSyncState(navigator.onLine ? 'All changes synced' : 'Offline mode', navigator.onLine ? 'success' : 'warning');
        } catch (error) {
            this.setSyncState('Using cached data', 'warning');
        } finally {
            this.syncInFlight = false;
        }
    }

    async flushPending() {
        const pending = await this.store.all(pendingStore);

        if (!pending.length || !navigator.onLine) {
            return;
        }

        const response = await fetch(this.root.dataset.pushUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
            },
            credentials: 'same-origin',
            body: JSON.stringify({
                operations: pending.map(({ operation }) => operation),
            }),
        });

        if (!response.ok) {
            throw new Error('Push failed');
        }

        const payload = await response.json();
        await this.applyPayload(payload);
        await this.store.deleteMany(pendingStore, pending.map((item) => item.id));
    }

    async applyPayload(payload) {
        if (payload.current_user) {
            this.state.currentUser = payload.current_user;
            await this.store.setMeta('current_user', payload.current_user);
        }

        if (payload.tasks) {
            this.state.tasks = this.upsertCollection(this.state.tasks, payload.tasks, 'uuid');
            await this.store.putMany(taskStore, payload.tasks);
        }

        if (payload.organizations) {
            this.state.organizations = this.upsertCollection(this.state.organizations, payload.organizations, 'uuid');
            await this.store.putMany(orgStore, payload.organizations);
        }

        if (payload.statuses) {
            this.state.statuses = this.upsertCollection(this.state.statuses, payload.statuses, 'uuid');
            await this.store.putMany(statusStore, payload.statuses);
        }

        if (payload.users) {
            this.state.users = this.upsertCollection(this.state.users, payload.users, 'id');
            await this.store.putMany(userStore, payload.users);
        }

        if (payload.tombstones?.length) {
            const taskDeletes = payload.tombstones.filter((item) => item.entity === 'Task').map((item) => item.uuid);
            this.state.tasks = this.state.tasks.filter((task) => !taskDeletes.includes(task.uuid));
            await this.store.deleteMany(taskStore, taskDeletes);
        }

        if (payload.cursor) {
            await this.store.setMeta('cursor', payload.cursor);
        }

        this.state.statuses = this.state.statuses.sort((a, b) => a.sort_order - b.sort_order);
        this.state.organizations = this.state.organizations.sort((a, b) => a.name.localeCompare(b.name));
        this.render();
    }

    upsertCollection(current, incoming, key) {
        const map = new Map(current.map((item) => [item[key], item]));
        incoming.forEach((item) => map.set(item[key], item));

        return Array.from(map.values());
    }

    getFilteredTasks() {
        return this.state.tasks.filter((task) => {
            const matchesSearch = !this.state.filters.search || `${task.title} ${task.description || ''}`.toLowerCase().includes(this.state.filters.search.toLowerCase());
            const matchesStatus = !this.state.filters.status || task.status_uuid === this.state.filters.status;
            const matchesOrganization = !this.state.filters.organization || task.organization_uuid === this.state.filters.organization;
            const matchesAssignee = !this.state.filters.assignee || task.assignee_ids.includes(Number(this.state.filters.assignee));
            const matchesMine = !this.state.filters.mine || task.assignee_ids.includes(this.state.currentUser?.id);

            return matchesSearch && matchesStatus && matchesOrganization && matchesAssignee && matchesMine;
        });
    }

    render() {
        this.renderFilters();
        this.renderTable();
        this.renderBoard();
        this.renderEmptyState();
    }

    renderFilters() {
        const statusOptions = ['<option value="">All statuses</option>'].concat(
            this.state.statuses.filter((status) => status.is_active).map((status) => `<option value="${status.uuid}">${status.name}</option>`)
        );
        const organizationOptions = ['<option value="">All organizations</option>'].concat(
            this.state.organizations.filter((organization) => organization.is_active).map((organization) => `<option value="${organization.uuid}">${organization.name}</option>`)
        );
        const assigneeOptions = ['<option value="">All assignees</option>'].concat(
            this.state.users.filter((user) => user.is_active).map((user) => `<option value="${user.id}">${user.name}</option>`)
        );

        $('#statusFilter').html(statusOptions.join('')).val(this.state.filters.status);
        $('#organizationFilter').html(organizationOptions.join('')).val(this.state.filters.organization);
        $('#assigneeFilter').html(assigneeOptions.join('')).val(this.state.filters.assignee);
        $('#openTaskModal').toggleClass('d-none', !this.state.currentUser?.can_manage_tasks);
        this.syncSelect2Filters();
    }

    renderTable() {
        const tasks = this.getFilteredTasks();
        const rows = tasks.map((task) => {
            const status = this.state.statuses.find((item) => item.uuid === task.status_uuid);
            const assignees = task.assignee_ids.map((id) => this.state.users.find((user) => user.id === id)?.name).filter(Boolean).join(', ');
            const checklistDone = (task.checklist || []).filter((item) => item.is_completed).length;
            const deadline = task.deadline_at ? this.formatDeadline(task.deadline_at) : '-';

            return `
                <tr>
                    <td>
                        <div class="fw-semibold">${task.title}</div>
                        <div class="small text-muted">${task.description || 'No description'}</div>
                    </td>
                    <td>${task.organization_name || '-'}</td>
                    <td>${this.statusBadge(status)}</td>
                    <td>${assignees || '-'}</td>
                    <td>${deadline}</td>
                    <td>${checklistDone}/${(task.checklist || []).length}</td>
                    <td class="text-end">
                        <button class="btn btn-sm btn-outline-secondary me-2" data-edit-task="${task.uuid}">Open</button>
                        ${this.state.currentUser?.can_manage_tasks ? `<button class="btn btn-sm btn-outline-danger" data-delete-task="${task.uuid}">Delete</button>` : ''}
                    </td>
                </tr>
            `;
        });

        $('#taskTableBody').html(rows.join(''));
        $('#tableView').toggleClass('d-none', this.state.view !== 'table');
    }

    renderBoard() {
        const tasks = this.getFilteredTasks();
        const columns = this.state.statuses.filter((status) => status.is_active).map((status) => {
            const items = tasks.filter((task) => task.status_uuid === status.uuid).map((task) => {
                const completed = (task.checklist || []).filter((item) => item.is_completed).length;
                const deadline = task.deadline_at ? `<div class="small text-muted mb-2">Due: ${this.formatDeadline(task.deadline_at)}</div>` : '';

                return `
                    <article class="task-card p-3 mb-3" data-task-uuid="${task.uuid}">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <div>
                                <div class="fw-semibold">${task.title}</div>
                                <div class="small text-muted">${task.organization_name || 'Unassigned organization'}</div>
                            </div>
                            <button class="btn btn-sm btn-outline-secondary" data-edit-task="${task.uuid}">Open</button>
                        </div>
                        ${deadline}
                        <p class="small mb-3">${task.description || 'No description'}</p>
                        <div class="small text-muted mb-2">${completed}/${(task.checklist || []).length} checklist items done</div>
                        <div>
                            ${(task.checklist || []).slice(0, 3).map((item) => `
                                <div class="checklist-item py-1 d-flex gap-2 align-items-center small">
                                    <input type="checkbox" ${item.is_completed ? 'checked' : ''} disabled>
                                    <span>${item.title}</span>
                                </div>
                            `).join('')}
                        </div>
                    </article>
                `;
            }).join('');

            return `
                <section class="task-column" data-status-uuid="${status.uuid}">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div class="fw-semibold">${status.name}</div>
                        <span class="badge text-bg-light">${tasks.filter((task) => task.status_uuid === status.uuid).length}</span>
                    </div>
                    <div class="task-column-body">${items || '<div class="small text-muted">No tasks</div>'}</div>
                </section>
            `;
        });

        $('#taskBoard').html(columns.join(''));
        $('#boardView').toggleClass('d-none', this.state.view !== 'board');
        this.initBoardSortable();
    }

    initBoardSortable() {
        const self = this;

        this.state.boardSortables?.forEach((s) => s.destroy());
        this.state.boardSortables = [];

        this.state.boardSortables = [...document.querySelectorAll('.task-column-body')].map((column) => {
            return new Sortable(column, {
                group: 'tasks',
                animation: 150,
                draggable: '.task-card',
                ghostClass: 'opacity-50',
                handle: '.task-card',
                onChange(evt) {
                    const taskUuid = evt.item.dataset.taskUuid;
                    const statusUuid = evt.to.closest('.task-column').dataset.statusUuid;

                    const task = self.state.tasks.find((t) => t.uuid === taskUuid);
                    if (!task || task.status_uuid === statusUuid) {
                        return;
                    }

                    task.status_uuid = statusUuid;
                    self.state.statuses.filter((s) => s.is_active).forEach((status, i) => {
                        const count = self.state.tasks.filter((t) => t.status_uuid === status.uuid).length;
                        const badge = document.querySelector(`.task-column[data-status-uuid="${status.uuid}"] .badge`);
                        if (badge) {
                            badge.textContent = count;
                        }
                    });

                    const operation = {
                        entity: 'task',
                        action: 'upsert',
                        payload: {
                            uuid: taskUuid,
                            status_uuid: statusUuid,
                        },
                        known_updated_at: task.updated_at || null,
                    };

                    self.queueOperation(operation);
                },
            });
        });
    }

    renderEmptyState() {
        $('#emptyState').toggleClass('d-none', this.getFilteredTasks().length > 0);
    }

    statusBadge(status) {
        if (!status) {
            return '<span class="badge text-bg-secondary">Unknown</span>';
        }

        return `
            <span class="status-pill bg-light text-dark">
                <span class="status-dot bg-${status.color}"></span>
                ${status.name}
            </span>
        `;
    }

    openTaskModal(uuid = null) {
        const task = this.state.tasks.find((item) => item.uuid === uuid);
        const canManage = this.state.currentUser?.can_manage_tasks;

        $('#taskUuid').val(task?.uuid || '');
        $('#taskTitle').val(task?.title || '').prop('disabled', !canManage && !!task);
        $('#taskDescription').val(task?.description || '').prop('disabled', !canManage && !!task);
        $('#taskDeadline').val(this.toDatetimeLocal(task?.deadline_at)).prop('disabled', !canManage && !!task);
        $('#taskOrganization').html(
            this.state.organizations.filter((organization) => organization.is_active).map((organization) => `<option value="${organization.uuid}">${organization.name}</option>`).join('')
        ).val(task?.organization_uuid || '');
        $('#taskOrganization').prop('disabled', !canManage && !!task);
        $('#taskOrganizationQuickAdd').val('').prop('disabled', !canManage && !!task);
        $('#taskStatus').html(
            this.state.statuses.filter((status) => status.is_active).map((status) => `<option value="${status.uuid}">${status.name}</option>`).join('')
        ).val(task?.status_uuid || this.state.statuses.find((status) => status.is_default)?.uuid || '');
        $('#taskStatus').prop('disabled', false);
        $('#taskAssignees').html(
            this.state.users.filter((user) => user.is_active).map((user) => `<option value="${user.id}">${user.name}</option>`).join('')
        ).val(task?.assignee_ids || []);
        $('#taskAssignees').prop('disabled', !canManage);
        $('#taskMediaUpload').val('').prop('disabled', !canManage);
        this.renderTaskMedia(task?.media || []);

        $('#checklistContainer').empty();
        (task?.checklist || []).forEach((item) => this.addChecklistRow(item, !canManage && !!task));
        if (!task?.checklist?.length) {
            this.addChecklistRow(null, !canManage && !!task);
        }

        $('#taskDeleteButton').toggleClass('d-none', !(canManage && task));
        $('#taskDeleteButton').off('click').on('click', () => this.deleteTask(task.uuid));

        // Initialize Select2 after panel is fully shown
        const panelEl = document.getElementById('taskPanel');
        const initSelect2Once = () => {
            this.syncSelect2Panel();
            panelEl.removeEventListener('shown.bs.offcanvas', initSelect2Once);
        };

        panelEl.addEventListener('shown.bs.offcanvas', initSelect2Once);
        this.panel.show();
    }

    renderTaskMedia(media) {
        if (!media.length) {
            $('#taskMediaListWrapper').addClass('d-none');
            $('#taskMediaList').empty();
            return;
        }

        const html = media.map((item) => {
            const preview = item.media_type === 'video'
                ? `<video src="${item.url}" muted playsinline controls></video>`
                : `<img src="${item.url}" alt="${item.original_name}">`;

            return `
                <div class="task-media-item">
                    ${preview}
                    <div class="task-media-caption" title="${item.original_name}">${item.original_name}</div>
                </div>
            `;
        });

        $('#taskMediaList').html(html.join(''));
        $('#taskMediaListWrapper').removeClass('d-none');
    }

    addChecklistRow(item = null, disableText = false) {
        const row = $(`
            <div class="row g-2 align-items-center mb-2 checklist-row">
                <input type="hidden" class="checklist-uuid" value="${item?.uuid || ''}">
                <div class="col-8">
                    <input type="text" class="form-control checklist-title" value="${item?.title || ''}" placeholder="Checklist item">
                </div>
                <div class="col-2">
                    <input type="checkbox" class="form-check-input checklist-done" ${item?.is_completed ? 'checked' : ''}>
                </div>
                <div class="col-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary w-100 checklist-remove">X</button>
                </div>
            </div>
        `);

        row.find('.checklist-title').prop('disabled', disableText);
        row.find('.checklist-remove').on('click', () => row.remove());
        $('#checklistContainer').append(row);
    }

    async handleTaskSubmit(event) {
        event.preventDefault();

        const payload = {
            uuid: $('#taskUuid').val() || uuid(),
            title: $('#taskTitle').val(),
            description: $('#taskDescription').val(),
            deadline_at: $('#taskDeadline').val() ? new Date($('#taskDeadline').val()).toISOString() : null,
            organization_uuid: $('#taskOrganization').val(),
            organization_name: $('#taskOrganizationQuickAdd').val(),
            status_uuid: $('#taskStatus').val(),
            assignee_ids: ($('#taskAssignees').val() || []).map((value) => Number(value)),
            checklist: $('.checklist-row').map((index, element) => ({
                uuid: $(element).find('.checklist-uuid').val() || uuid(),
                title: $(element).find('.checklist-title').val(),
                is_completed: $(element).find('.checklist-done').is(':checked'),
                sort_order: index,
            })).get().filter((item) => item.title),
        };

        const files = Array.from($('#taskMediaUpload')[0]?.files || []);
        const existingTask = this.state.tasks.find((task) => task.uuid === payload.uuid);
        const operation = {
            entity: 'task',
            action: 'upsert',
            payload,
            known_updated_at: existingTask?.updated_at || null,
        };

        if (files.length) {
            if (!navigator.onLine) {
                alert('Media upload needs internet. Task was saved locally and will sync when online, but media was skipped.');
                operation.known_updated_at = null;
            } else {
                const tempUuid = payload.uuid;
                const tempTaskOp = { ...operation };
                await this.queueOperation(tempTaskOp);
                this.panel.hide();
                await this.uploadTaskMedia(tempUuid, files);
                return;
            }
        }

        await this.queueOperation(operation);
        this.panel.hide();
    }

    async uploadTaskMedia(taskUuid, files) {
        const endpoint = this.root.dataset.mediaUploadTemplate.replace('__TASK_UUID__', taskUuid);
        const normalizedFiles = await this.prepareFiles(files);
        const formData = new FormData();
        normalizedFiles.forEach((file) => {
            formData.append('media[]', file);
        });

        const response = await fetch(endpoint, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
            },
            credentials: 'same-origin',
            body: formData,
        });

        if (!response.ok) {
            throw new Error('Media upload failed');
        }

        await this.trySync(true);
    }

    async prepareFiles(files) {
        const converted = [];

        for (const file of files) {
            if (!file.type.startsWith('image/')) {
                converted.push(file);
                continue;
            }

            converted.push(await this.convertImageToWebp(file));
        }

        return converted;
    }

    async convertImageToWebp(file) {
        if (!window.createImageBitmap) {
            return file;
        }

        try {
            const bitmap = await createImageBitmap(file);
            const canvas = document.createElement('canvas');
            canvas.width = bitmap.width;
            canvas.height = bitmap.height;
            const context = canvas.getContext('2d');

            if (!context) {
                bitmap.close();
                return file;
            }

            context.drawImage(bitmap, 0, 0);
            bitmap.close();

            const blob = await new Promise((resolve) => {
                canvas.toBlob(resolve, 'image/webp', 0.82);
            });

            if (!blob) {
                return file;
            }

            const webpName = file.name.replace(/\.[^/.]+$/, '') + '.webp';

            return new File([blob], webpName, { type: 'image/webp', lastModified: Date.now() });
        } catch {
            return file;
        }
    }

    async deleteTask(uuid) {
        if (!confirm('Delete this task?')) {
            return;
        }

        await this.queueOperation({
            entity: 'task',
            action: 'delete',
            uuid,
            known_updated_at: this.state.tasks.find((task) => task.uuid === uuid)?.updated_at || null,
        });

        this.panel.hide();
    }

    async queueOperation(operation) {
        const record = {
            operation: JSON.parse(JSON.stringify(operation)),
            created_at: new Date().toISOString(),
        };
        await this.store.transact(pendingStore, 'readwrite', (store) => {
            store.add(record);
        });

        if (operation.action === 'delete') {
            this.state.tasks = this.state.tasks.filter((task) => task.uuid !== operation.uuid);
            await this.store.deleteMany(taskStore, [operation.uuid]);
        } else {
            const current = this.state.tasks.find((task) => task.uuid === operation.payload.uuid);
            const draft = {
                ...current,
                ...operation.payload,
                organization_name: this.state.organizations.find((item) => item.uuid === operation.payload.organization_uuid)?.name || operation.payload.organization_name,
                status_name: this.state.statuses.find((item) => item.uuid === operation.payload.status_uuid)?.name,
                media: current?.media || [],
                updated_at: new Date().toISOString(),
            };
            this.state.tasks = this.upsertCollection(this.state.tasks, [draft], 'uuid');
            await this.store.putMany(taskStore, [draft]);
        }

        this.render();
        await this.trySync();
    }

    syncSelect2Filters() {
        this.syncSelect2('#statusFilter');
        this.syncSelect2('#organizationFilter');
        this.syncSelect2('#assigneeFilter');
    }

    syncSelect2Panel() {
        this.syncSelect2('#taskOrganization', '#taskPanel');
        this.syncSelect2('#taskStatus', '#taskPanel');
        this.syncSelect2('#taskAssignees', '#taskPanel');
    }

    initSelect2(selector, dropdownParent = null) {
        const element = $(selector);

        if (!element.length) {
            return;
        }

        if (element.hasClass('select2-hidden-accessible')) {
            return;
        }

        const options = {
            width: '100%',
            placeholder: element.attr('multiple') ? 'Select options' : 'Select one',
            allowClear: !element.attr('multiple'),
        };

        if (dropdownParent) {
            const parent = $(dropdownParent);
            if (parent.length) {
                options.dropdownParent = parent;
            }
        }

        try {
            element.select2(options);
        } catch (e) {
            console.error('Failed to initialize select2 on', selector, e);
        }
    }

    syncSelect2(selector, dropdownParent = null) {
        const element = $(selector);

        if (!element.length) {
            return;
        }

        if (element.hasClass('select2-hidden-accessible')) {
            element.trigger('change.select2');
            return;
        }

        this.initSelect2(selector, dropdownParent);
    }

    toDatetimeLocal(value) {
        if (!value) {
            return '';
        }

        const date = new Date(value);

        if (Number.isNaN(date.getTime())) {
            return '';
        }

        const pad = (number) => String(number).padStart(2, '0');

        return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
    }

    formatDeadline(value) {
        const date = new Date(value);

        if (Number.isNaN(date.getTime())) {
            return '-';
        }

        return date.toLocaleString([], { dateStyle: 'medium', timeStyle: 'short' });
    }

    setSyncState(text, level) {
        $('#syncState').removeClass('text-success text-warning text-info').addClass(`text-${level}`).text(text);
    }

    registerServiceWorker() {
        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.register('/service-worker.js').catch(() => {});
        }
    }
}

document.addEventListener('DOMContentLoaded', () => {
    const root = document.getElementById('task-dashboard');

    if (root) {
        new TaskDashboard(root).init();
    }
});
