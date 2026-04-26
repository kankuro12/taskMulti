@extends('layouts.app')

@section('content')
    <div
        id="task-dashboard"
        data-bootstrap-url="{{ route('sync.bootstrap') }}"
        data-pull-url="{{ route('sync.pull') }}"
        data-push-url="{{ route('sync.push') }}"
        data-media-upload-template="{{ route('tasks.media.store', ['task' => '__TASK_UUID__']) }}"
    >
        <div class="row g-4 mb-4">
            <div class="col-lg-4">
                <div class="metric-card p-4 h-100">
                    <div class="small text-uppercase opacity-75">Visible tasks</div>
                    <div class="display-6 fw-semibold">{{ $taskCount }}</div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="shell-panel p-4 h-100">
                    <div class="small text-uppercase text-muted">Dynamic statuses</div>
                    <div class="display-6 fw-semibold">{{ $statusCount }}</div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="shell-panel p-4 h-100 offline-banner">
                    <div class="small text-uppercase text-muted">Sync state</div>
                    <div class="sync-indicator fw-semibold" id="syncState">Loading cache...</div>
                    <div class="small text-muted mt-2">The dashboard keeps working after the first online load.</div>
                </div>
            </div>
        </div>

        <div class="shell-panel p-3 p-lg-4 mb-4 dashboard-toolbar">
            <div class="row g-3 align-items-end">
                <div class="col-lg-3">
                    <label class="form-label" for="searchFilter">Search</label>
                    <input class="form-control" id="searchFilter" type="search" placeholder="Title or description">
                </div>
                <div class="col-lg-2">
                    <label class="form-label" for="statusFilter">Status</label>
                    <select class="form-select js-select2" id="statusFilter"></select>
                </div>
                <div class="col-lg-2">
                    <label class="form-label" for="organizationFilter">Organization</label>
                    <select class="form-select js-select2" id="organizationFilter"></select>
                </div>
                <div class="col-lg-2">
                    <label class="form-label" for="assigneeFilter">Assignee</label>
                    <select class="form-select js-select2" id="assigneeFilter"></select>
                </div>
                <div class="col-lg-1">
                    <div class="form-check mt-4">
                        <input class="form-check-input" id="mineFilter" type="checkbox">
                        <label class="form-check-label" for="mineFilter">Mine</label>
                    </div>
                </div>
                <div class="col-lg-2">
                    <div class="d-flex gap-2">
                        <button class="btn btn-outline-secondary flex-fill" id="refreshDashboard" type="button">Sync</button>
                        <button class="btn btn-primary flex-fill" id="openTaskModal" type="button">New Task</button>
                    </div>
                </div>
            </div>

            <div class="d-flex gap-2 mt-3">
                <button class="btn btn-sm btn-dark active" data-view-mode="table" type="button">Table</button>
                <button class="btn btn-sm btn-outline-dark" data-view-mode="board" type="button">Board</button>
            </div>
        </div>

        <div id="emptyState" class="empty-state d-none">No tasks match the current filter.</div>

        <div class="shell-panel table-shell" id="tableView">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Task</th>
                            <th>Organization</th>
                            <th>Status</th>
                            <th>Assignees</th>
                            <th>Deadline</th>
                            <th>Checklist</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="taskTableBody"></tbody>
                </table>
            </div>
        </div>

        <div class="task-board d-none" id="boardView">
            <div id="taskBoard" class="task-board w-100"></div>
        </div>
    </div>

    <div class="offcanvas offcanvas-end offcanvas-xl task-panel" tabindex="-1" id="taskPanel" aria-labelledby="taskPanelLabel">
        <div class="offcanvas-header border-bottom">
            <div>
                <div class="small text-uppercase text-muted">Task editor</div>
                <h2 class="h5 mb-0" id="taskPanelLabel">Task panel</h2>
            </div>
            <button class="btn-close" type="button" data-bs-dismiss="offcanvas"></button>
        </div>
        <div class="offcanvas-body">
            <form id="taskForm" >
                <input id="taskUuid" type="hidden">
                <div class="bg-white p-2">

                    <div class="row g-3" style="background:white;">
                        <div class="col-12">
                            <label class="form-label" for="taskTitle">Title</label>
                            <input class="form-control" id="taskTitle" type="text" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="taskDescription">Description</label>
                            <textarea class="form-control" id="taskDescription" rows="4"></textarea>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="taskDeadline">Deadline</label>
                            <input class="form-control" id="taskDeadline" type="datetime-local">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="taskOrganization">Organization</label>
                            <select class="form-select js-select2" id="taskOrganization"></select>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="taskOrganizationQuickAdd">Quick add organization</label>
                            <input class="form-control" id="taskOrganizationQuickAdd" type="text" placeholder="Create one while saving">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="taskStatus">Status</label>
                            <select class="form-select js-select2" id="taskStatus"></select>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="taskAssignees">Assignees</label>
                            <select class="form-select js-select2" id="taskAssignees" multiple></select>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="taskMediaUpload">Images / Video</label>
                            <input class="form-control" id="taskMediaUpload" type="file" accept="image/*,video/*" multiple>
                            <div class="form-text">Images are converted to WebP in browser when possible.</div>
                        </div>
                    </div>
    
                    <div class="mt-3 d-none" id="taskMediaListWrapper" style="background:white;">
                        <div class="small text-uppercase text-muted mb-2">Uploaded media</div>
                        <div class="task-media-list" id="taskMediaList"></div>
                    </div>
    
                    <div class="d-flex justify-content-between align-items-center mt-4 mb-3" style="background:white;">
                        <div>
                            <div class="small text-uppercase text-muted">Checklist</div>
                            <div class="fw-semibold">Smaller tasks with individual completion</div>
                        </div>
                        <div class="d-flex gap-2">
                            <button class="btn btn-outline-secondary btn-sm" id="addChecklistItem" type="button">Add item</button>
                            <button class="btn btn-outline-dark btn-sm" id="finishAllChecklist" type="button">Finish all</button>
                        </div>
                    </div>
    
                    <div id="checklistContainer" style="background:white;"></div>
    
                    <div class="d-flex justify-content-between mt-4 border-top pt-3" style="background:white;">
                        <button class="btn btn-outline-danger d-none" id="taskDeleteButton" type="button">Delete</button>
                        <button class="btn btn-primary" type="submit">Save task</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
@endsection
