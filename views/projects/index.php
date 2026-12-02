<?php
require_once 'core/Database.php';
require_once 'models/Project.php';

$database = new Database();
$db = $database->connect();
$projectModel = new Project($db);
$canManageProjects = ($_SESSION['role'] ?? '') === 'sk_admin';
$projectCsrfToken = '';
if ($canManageProjects) {
    if (empty($_SESSION['project_csrf_token'])) {
        $_SESSION['project_csrf_token'] = bin2hex(random_bytes(32));
    }
    $projectCsrfToken = $_SESSION['project_csrf_token'];
}
$project_status_options = [
    'planned' => 'Plan',
    'ongoing' => 'Ongoing',
    'completed' => 'Complete'
];

if ($canManageProjects) {
    $stmt = $projectModel->read($_SESSION['user_id']);
} else {
    require_once 'controllers/PublicController.php';
    $barangays = PublicController::getBarangayNames($db);
    $selected_barangay = isset($_GET['barangay']) && is_string($_GET['barangay']) ? trim($_GET['barangay']) : '';
    if ($selected_barangay !== '' && !in_array($selected_barangay, $barangays, true)) {
        $selected_barangay = '';
    }
    $selected_project_status = isset($_GET['status']) && is_string($_GET['status']) ? trim($_GET['status']) : '';
    if (!array_key_exists($selected_project_status, $project_status_options)) {
        $selected_project_status = '';
    }
    $stmt = $projectModel->readWithFilters(
        $selected_barangay !== '' ? $selected_barangay : null,
        $selected_project_status !== '' ? $selected_project_status : null
    );
}

$page_title = 'Project Registry';
ob_start();
?>

<!-- Header Actions -->
<div class="flex justify-between items-end mb-8 relative z-10">
    <div>
        <h2 class="text-3xl font-extrabold text-slate-900 tracking-tight">Project Registry</h2>
        <p class="text-slate-500 mt-2 font-medium"><?= $canManageProjects ? 'Manage and profile your SK-funded projects and activities.' : 'Review SK-funded projects and activities across all barangays.' ?></p>
    </div>
    <?php if ($canManageProjects): ?>
    <button
        type="button" id="registerProjectButton"
        class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2.5 rounded-xl text-sm font-bold shadow-sm transition-all flex items-center gap-2">
        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
        </svg>
        Register Project
    </button>
    <?php endif; ?>
</div>

<?php if (!$canManageProjects): ?>
<form method="get" action="projects" class="mb-6 flex flex-wrap items-end gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm relative z-10">
    <div>
        <label for="projectBarangayFilter" class="mb-1 block text-xs font-bold uppercase tracking-wide text-slate-500">Barangay</label>
        <select id="projectBarangayFilter" name="barangay" onchange="this.form.submit()" class="min-w-56 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700">
            <option value="">All Barangays</option>
            <?php foreach ($barangays as $barangay): ?>
                <option value="<?= htmlspecialchars($barangay) ?>" <?= $selected_barangay === $barangay ? 'selected' : '' ?>>
                    Barangay <?= htmlspecialchars($barangay) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label for="projectStatusFilter" class="mb-1 block text-xs font-bold uppercase tracking-wide text-slate-500">Project Status</label>
        <select id="projectStatusFilter" name="status" onchange="this.form.submit()" class="min-w-48 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700">
            <option value="">All project statuses</option>
            <?php foreach ($project_status_options as $value => $label): ?>
                <option value="<?= htmlspecialchars($value) ?>" <?= $selected_project_status === $value ? 'selected' : '' ?>>
                    <?= htmlspecialchars($label) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <p class="text-sm text-slate-500">Project status tracks progress; it is not an approval decision.</p>
</form>
<?php endif; ?>

<!-- Projects Table -->
<div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden relative z-10">
    <div class="overflow-x-auto">
        <table class="w-full text-left text-sm text-slate-600">
            <thead
                class="bg-slate-50/80 border-b border-slate-200 text-slate-700 uppercase tracking-wider text-xs font-bold">
                <tr>
                    <th class="px-6 py-5">Project Title</th>
                    <th class="px-6 py-5">Reference Code</th>
                    <th class="px-6 py-5">Budget</th>
                    <th class="px-6 py-5">Start Date</th>
                    <th class="px-6 py-5">Finish Date</th>
                    <th class="px-6 py-5">Contractor</th>
                    <th class="px-6 py-5">Status</th>
                    <th class="px-6 py-5">Registered Date</th>
                    <?php if ($canManageProjects): ?>
                        <th class="px-6 py-5 text-right">Actions</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php if ($stmt->rowCount() > 0): ?>
                    <?php while ($row = $stmt->fetch(PDO::FETCH_ASSOC)): ?>
                        <tr class="hover:bg-blue-50/50 transition-colors group">
                            <td class="px-6 py-5">
                                <div class="font-bold text-slate-900 group-hover:text-blue-700 transition-colors">
                                    <?= htmlspecialchars($row['title']) ?></div>
                                <div class="text-xs text-slate-500 mt-0.5">
                                    Category: <?= htmlspecialchars(!empty($row['budget_category']) ? $row['budget_category'] : 'Not specified') ?>
                                </div>
                                <div class="text-xs text-slate-400 mt-0.5 truncate max-w-xs">
                                    <?= htmlspecialchars($row['description'] ?? 'No description') ?></div>
                            </td>
                            <td class="px-6 py-5 font-mono text-xs text-slate-600">
                                <?= htmlspecialchars($row['abyip_code'] ?? 'N/A') ?>
                            </td>
                            <td class="px-6 py-5 font-medium text-slate-700">₱<?= number_format($row['budget'], 2) ?></td>
                            <td class="px-6 py-5 text-slate-500"><?= !empty($row['start_date']) ? date('M d, Y', strtotime($row['start_date'])) : '—' ?></td>
                            <td class="px-6 py-5 text-slate-500"><?= !empty($row['finish_date']) ? date('M d, Y', strtotime($row['finish_date'])) : '—' ?></td>
                            <td class="px-6 py-5 text-slate-500"><?= htmlspecialchars(!empty($row['contractor']) ? $row['contractor'] : '—') ?></td>
                            <td class="px-6 py-5">
                                <span
                                    class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold tracking-wide capitalize shadow-sm
                                    <?= $row['status'] == 'completed' ? 'bg-emerald-100 text-emerald-800 border border-emerald-200' : ($row['status'] == 'ongoing' ? 'bg-amber-100 text-amber-800 border border-amber-200' : 'bg-blue-100 text-blue-800 border border-blue-200') ?>">
                                    <span
                                        class="w-1.5 h-1.5 rounded-full mr-1.5 <?= $row['status'] == 'completed' ? 'bg-emerald-500' : ($row['status'] == 'ongoing' ? 'bg-amber-500' : 'bg-blue-500') ?>"></span>
                                    <?= htmlspecialchars($project_status_options[$row['status']] ?? $row['status']) ?>
                                </span>
                            </td>
                            <td class="px-6 py-5 text-slate-500 font-medium">
                                <?= date('M d, Y', strtotime($row['created_at'])) ?></td>
                            <?php if ($canManageProjects): ?>
                                <td class="px-6 py-5 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1 rounded-xl border border-slate-200 bg-white p-1 shadow-sm">
                                    <a href="project-view?id=<?= (int) $row['id'] ?>"
                                        title="Manage project"
                                        class="inline-flex items-center gap-1.5 rounded-lg bg-slate-900 px-3 py-2 text-xs font-semibold text-white transition-colors hover:bg-slate-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-slate-500">
                                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 10.5 12 3l9 7.5M5 9v11h14V9M9 20v-6h6v6" />
                                        </svg>
                                        Manage
                                    </a>
                                    <button type="button" data-action="edit-project"
                                        data-project="<?= htmlspecialchars(json_encode([
                                            'id' => (int) $row['id'],
                                            'title' => $row['title'],
                                            'description' => $row['description'] ?? '',
                                            'budget' => $row['budget'],
                                            'budget_category' => $row['budget_category'] ?? '',
                                            'start_date' => $row['start_date'] ?? '',
                                            'finish_date' => $row['finish_date'] ?? '',
                                            'contractor' => $row['contractor'] ?? '',
                                            'reference_code' => $row['abyip_code'] ?? ''
                                        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8') ?>"
                                        title="Edit project"
                                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 transition-colors hover:border-blue-200 hover:bg-blue-50 hover:text-blue-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500">
                                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="m16 4 4 4M4 20l4-.8L19 8a2.1 2.1 0 0 0-3-3L5 16l-1 4Z" />
                                        </svg>
                                        Edit
                                    </button>
                                    <button type="button" data-action="delete-project" data-project-id="<?= (int) $row['id'] ?>"
                                        title="Delete project"
                                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-red-600 transition-colors hover:border-red-200 hover:bg-red-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-500">
                                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M10 11v6m4-6v6M6 7l1 14h10l1-14M9 7V4h6v3" />
                                        </svg>
                                        Delete
                                    </button>
                                    </div>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="<?= $canManageProjects ? 9 : 8 ?>" class="px-6 py-16 text-center">
                            <div
                                class="inline-flex items-center justify-center w-16 h-16 rounded-full bg-slate-100 text-slate-400 mb-4">
                                <svg class="w-8 h-8" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                                        d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                                </svg>
                            </div>
                            <h3 class="text-sm font-bold text-slate-900">No Projects Found</h3>
                            <p class="text-sm text-slate-500 mt-1 max-w-sm mx-auto"><?= $canManageProjects ? 'Get started by registering your first SK project or activity from your approved ABYIP.' : 'No SK-funded projects have been registered yet.' ?></p>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($canManageProjects): ?>
<!-- Modal -->
<div id="projectModal" class="hidden fixed inset-0 z-50 overflow-y-auto" aria-labelledby="modal-title" role="dialog"
    aria-modal="true">
    <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">

        <div class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm transition-opacity" aria-hidden="true"
            onclick="document.getElementById('projectModal').classList.add('hidden')"></div>

        <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>

        <!-- Modal panel -->
        <div
            class="inline-block align-bottom bg-white rounded-2xl text-left overflow-hidden shadow-2xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full border border-slate-100">
            <div class="bg-white px-6 pt-6 pb-6">
                <div class="flex items-center justify-between mb-6">
                    <h3 class="text-xl font-bold text-slate-900 tracking-tight" id="modal-title">Register New Project
                    </h3>
                    <button type="button" class="text-slate-400 hover:text-slate-600 transition"
                        onclick="document.getElementById('projectModal').classList.add('hidden')">
                        <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <form id="projectForm" class="space-y-5">
                    <input type="hidden" name="project_id" value="">
                    <input type="hidden" name="project_csrf_token" value="<?= htmlspecialchars($projectCsrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <div>
                        <label class="block text-sm font-bold text-slate-700 mb-1.5">Project Title</label>
                        <input type="text" name="title"
                            class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-blue-600 focus:border-blue-600 outline-none transition"
                            required placeholder="e.g. Inter-Barangay Basketball League">
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-bold text-slate-700 mb-1.5">Reference Code</label>
                            <input id="projectReferenceCode" type="text" readonly
                                class="w-full px-4 py-3 bg-slate-100 border border-slate-200 rounded-xl text-slate-500 outline-none"
                                placeholder="Generated automatically when saved">
                        </div>
                        <div>
                            <label class="block text-sm font-bold text-slate-700 mb-1.5">Approved Budget (₱)</label>
                            <input type="number" step="0.01" name="budget"
                                class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-blue-600 focus:border-blue-600 outline-none transition"
                                required placeholder="0.00">
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="projectStartDate" class="block text-sm font-bold text-slate-700 mb-1.5">Start Date</label>
                            <input id="projectStartDate" type="date" name="start_date"
                                class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-blue-600 focus:border-blue-600 outline-none transition">
                        </div>
                        <div>
                            <label for="projectFinishDate" class="block text-sm font-bold text-slate-700 mb-1.5">Finish Date</label>
                            <input id="projectFinishDate" type="date" name="finish_date"
                                class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-blue-600 focus:border-blue-600 outline-none transition">
                        </div>
                    </div>
                    <div>
                        <label for="projectContractor" class="block text-sm font-bold text-slate-700 mb-1.5">Contractor</label>
                        <input id="projectContractor" type="text" name="contractor" maxlength="255"
                            class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-blue-600 focus:border-blue-600 outline-none transition"
                            placeholder="Optional">
                    </div>
                    <div>
                        <label class="block text-sm font-bold text-slate-700 mb-1.5">Budget Category</label>
                        <select name="budget_category"
                            class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-blue-600 focus:border-blue-600 outline-none transition">
                            <option value="Equitable Access to Education">Equitable Access to Education</option>
                            <option value="Environmental Protection">Environmental Protection</option>
                            <option value="Climate Change Adaptation">Climate Change Adaptation & Disaster Risk</option>
                            <option value="Youth Employment & Livelihood">Youth Employment & Livelihood</option>
                            <option value="Health & Anti-Drug Abuse">Health & Anti-Drug Abuse</option>
                            <option value="Sports Development">Sports Development</option>
                            <option value="Capability Building">Capability Building</option>
                            <option value="Other">Other</option>
                        </select>
                        <input type="text" name="custom_budget_category" id="customBudgetCategory"
                            class="hidden mt-3 w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-blue-600 focus:border-blue-600 outline-none transition"
                            maxlength="100" placeholder="Enter a budget category">
                    </div>
                    <div>
                        <label class="block text-sm font-bold text-slate-700 mb-1.5">DESCRIPTION</label>
                        <textarea name="description" rows="3"
                            class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-blue-600 focus:border-blue-600 outline-none transition resize-none"
                            placeholder="Briefly describe the project..."></textarea>
                    </div>
                </form>
            </div>
            <div class="bg-slate-50 px-6 py-4 flex flex-row-reverse gap-3 border-t border-slate-100">
                <button type="submit" form="projectForm" id="submitProjectBtn"
                    class="flex-1 sm:flex-none inline-flex justify-center rounded-xl border border-transparent shadow-sm px-6 py-2.5 bg-black text-sm font-bold text-white hover:bg-zinc-800 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-black transition-all">
                    Save Project
                </button>
                <button type="button" onclick="document.getElementById('projectModal').classList.add('hidden')"
                    class="flex-1 sm:flex-none inline-flex justify-center rounded-xl border border-slate-200 shadow-sm px-6 py-2.5 bg-white text-sm font-bold text-slate-700 hover:bg-slate-100 hover:text-slate-900 focus:outline-none transition-all">
                    Cancel
                </button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<script src="assets/js/projects.js?v=project-schedule-1"></script>

<?php
$content = ob_get_clean();
require 'views/layout.php';
?>