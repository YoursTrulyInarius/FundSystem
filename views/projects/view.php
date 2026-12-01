<?php
require_once 'core/Database.php';
require_once 'models/Project.php';
require_once 'models/Transaction.php';

if (!isset($_GET['id'])) {
    header('Location: projects');
    exit;
}

$project_id = $_GET['id'];
$database = new Database();
$db = $database->connect();

// Fetch Project details
$query = "SELECT * FROM projects WHERE id = :id AND user_id = :user_id";
$stmt = $db->prepare($query);
$stmt->bindParam(':id', $project_id);
$stmt->bindParam(':user_id', $_SESSION['user_id']);
$stmt->execute();
$project = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$project) {
    echo "Project not found or access denied.";
    exit;
}
$projectImageStmt = $db->prepare('SELECT id, image_path FROM project_images WHERE project_id = :project_id ORDER BY id');
$projectImageStmt->execute([':project_id' => $project_id]);
$projectImages = $projectImageStmt->fetchAll(PDO::FETCH_ASSOC);
if (empty($_SESSION['project_csrf_token'])) {
    $_SESSION['project_csrf_token'] = bin2hex(random_bytes(32));
}
$projectCsrfToken = $_SESSION['project_csrf_token'];
$budgetCategories = [
    'Equitable Access to Education',
    'Environmental Protection',
    'Climate Change Adaptation',
    'Youth Employment & Livelihood',
    'Health & Anti-Drug Abuse',
    'Sports Development',
    'Capability Building'
];
$projectCategoryIsCustom = !empty($project['budget_category']) &&
    !in_array($project['budget_category'], $budgetCategories, true);
$projectStatusLabels = ['planned' => 'Plan', 'ongoing' => 'Ongoing', 'completed' => 'Complete'];

// Fetch Transactions
$txModel = new Transaction($db);
$transactions = $txModel->readByProject($project_id)->fetchAll(PDO::FETCH_ASSOC);
$hasProjectDetailsTransaction = false;
foreach ($transactions as $transaction) {
    if ($transaction['type'] === 'project_details') {
        $hasProjectDetailsTransaction = true;
        break;
    }
}

// Fetch Milestones
$stages = ['planning', 'lydo_approved', 'sk_fed_approved', 'final'];
$milestone_query = $db->prepare("SELECT * FROM project_milestones WHERE project_id = :pid");
$milestone_query->execute([':pid' => $project_id]);
$milestones_raw = $milestone_query->fetchAll(PDO::FETCH_ASSOC);

// Index by stage for easy lookup
$milestones = [];
foreach ($milestones_raw as $m) {
    $milestones[$m['stage']] = $m;
}

$page_title = 'Project Details: ' . htmlspecialchars($project['title']);
ob_start();
?>

<!-- Header -->
<div class="flex justify-between items-center mb-6">
    <div>
        <a href="projects" class="sans text-sm text-blue-600 hover:text-blue-800 mb-2 inline-flex items-center gap-1 font-medium">
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
            Back to Projects
        </a>
        <h2 class="text-2xl font-bold text-slate-900"><?= htmlspecialchars($project['title']) ?></h2>
    </div>
    <button type="button" id="openProjectDetailsButton" onclick="document.body.appendChild(document.getElementById('projectDetailsModal')); document.getElementById('projectDetailsModal').classList.remove('hidden'); document.getElementById('projectDetailsModal').style.display='block'" class="inline-flex items-center gap-1.5 justify-center px-4 py-2.5 bg-slate-900 text-white hover:bg-slate-700 shadow-sm rounded-lg text-sm font-bold transition-all">
        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
        Project Details
    </button>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Main Content: Transactions -->
    <div class="lg:col-span-2 space-y-6">
        <div class="card overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-200">
                <h3 class="text-lg font-semibold text-slate-800">Financial Transactions</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm text-slate-600">
                <caption class="sr-only">Project details and financial transactions</caption>
                <thead class="bg-slate-50 border-b border-slate-200 text-slate-500 uppercase tracking-wider text-xs font-bold">
                    <tr>
                        <th class="px-6 py-4">Type</th>
                        <th class="px-6 py-4">Ref No.</th>
                        <th class="px-6 py-4">Amount</th>
                        <th class="px-6 py-4">Status</th>
                        <th class="px-6 py-4">Document</th>
                        <th class="px-6 py-4">Certificate</th>
                        <th class="px-6 py-4">Start Date</th>
                        <th class="px-6 py-4">Finish Date</th>
                        <th class="px-6 py-4">Contractor</th>
                    </tr>
                </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php if (!$hasProjectDetailsTransaction): ?>
                                <tr class="hover:bg-slate-50 transition-colors">
                                    <td class="px-6 py-4 font-semibold text-slate-900">
                                        <?= htmlspecialchars(!empty($project['budget_category']) ? $project['budget_category'] : 'Not specified') ?>
                                        <span class="mt-1 block text-xs font-medium text-slate-600"><?= htmlspecialchars($project['title']) ?></span>
                                        <?php if (!empty($project['description'])): ?>
                                            <span class="mt-1 block whitespace-pre-line text-xs font-normal text-slate-500"><?= htmlspecialchars($project['description']) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-6 py-4 font-mono text-slate-700"><?= htmlspecialchars($project['abyip_code'] ?? 'N/A') ?></td>
                                    <td class="px-6 py-4 font-bold text-slate-800">₱<?= number_format($project['budget'], 2) ?></td>
                                    <td class="px-6 py-4">
                                        <span class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-bold
                                            <?= $project['status'] === 'completed' ? 'bg-emerald-100 text-emerald-800 border-emerald-200' :
                                               ($project['status'] === 'ongoing' ? 'bg-blue-100 text-blue-800 border-blue-200' :
                                               'bg-slate-100 text-slate-700 border-slate-200') ?>">
                                            <?= htmlspecialchars($projectStatusLabels[$project['status']] ?? $project['status']) ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-slate-400">—</td>
                                    <td class="px-6 py-4 text-slate-400">—</td>
                                    <td class="px-6 py-4 text-slate-700"><?= !empty($project['start_date']) ? date('M d, Y', strtotime($project['start_date'])) : '—' ?></td>
                                    <td class="px-6 py-4 text-slate-700"><?= !empty($project['finish_date']) ? date('M d, Y', strtotime($project['finish_date'])) : '—' ?></td>
                                    <td class="px-6 py-4 text-slate-700"><?= htmlspecialchars(!empty($project['contractor']) ? $project['contractor'] : '—') ?></td>
                                </tr>
                            <?php endif; ?>
                            <?php if (!empty($transactions)): ?>
                                <?php foreach ($transactions as $row): ?>
                                    <?php
                                        // Fetch certificate for this transaction if it exists
                                        $cert_query = $db->prepare("SELECT id, type FROM certifications WHERE transaction_id = :tx_id ORDER BY created_at DESC");
                                        $cert_query->execute([':tx_id' => $row['id']]);
                                        $certificates = [];
                                        while ($certificate = $cert_query->fetch(PDO::FETCH_ASSOC)) {
                                            if (!isset($certificates[$certificate['type']])) {
                                                $certificates[$certificate['type']] = $certificate;
                                            }
                                        }
                                    ?>
                                    <tr class="hover:bg-slate-50 transition-colors">
                                        <td class="px-6 py-4 text-slate-900 font-semibold">
                                            <?php if ($row['type'] === 'project_details'): ?>
                                                <div>Project Details</div>
                                                <div class="mt-1 text-xs font-medium text-slate-600"><?= htmlspecialchars($project['title']) ?></div>
                                                <div class="mt-1 text-xs font-normal text-slate-600"><?= htmlspecialchars(!empty($project['budget_category']) ? $project['budget_category'] : 'Category not specified') ?></div>
                                                <?php if (!empty($project['description'])): ?>
                                                    <div class="mt-1 whitespace-pre-line text-xs font-normal text-slate-500"><?= htmlspecialchars($project['description']) ?></div>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="capitalize"><?= htmlspecialchars($row['type']) ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-6 py-4 text-slate-600"><?= htmlspecialchars($row['reference_no']) ?></td>
                                        <td class="px-6 py-4 font-bold text-slate-800">₱<?= number_format($row['amount'], 2) ?></td>
                                        <td class="px-6 py-4">
                                            <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold capitalize shadow-sm
                                                <?= $row['status'] == 'recorded' ? 'bg-emerald-100 text-emerald-800 border border-emerald-200' : ($row['status'] == 'reviewed' ? 'bg-blue-100 text-blue-800 border border-blue-200' : ($row['status'] == 'returned' ? 'bg-red-100 text-red-800 border border-red-200' : 'bg-amber-100 text-amber-800 border border-amber-200')) ?>">
                                                <span class="w-1.5 h-1.5 rounded-full mr-1.5 <?= $row['status'] == 'recorded' ? 'bg-emerald-500' : ($row['status'] == 'reviewed' ? 'bg-blue-500' : ($row['status'] == 'returned' ? 'bg-red-500' : 'bg-amber-500')) ?>"></span>
                                                <?= htmlspecialchars($row['status']) ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4">
                                            <?php if($row['document_path']): ?>
                                                <?php 
                                                    $paths = json_decode($row['document_path'], true);
                                                    if (json_last_error() !== JSON_ERROR_NONE || !is_array($paths)) {
                                                        $paths = [$row['document_path']]; // Fallback for old single paths
                                                    }
                                                ?>
                                                <div class="flex flex-col gap-2">
                                                    <?php foreach ($paths as $idx => $path): ?>
                                                        <a href="<?= htmlspecialchars($path) ?>" target="_blank" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-50 text-blue-700 hover:bg-blue-600 hover:text-white rounded-md text-xs font-bold transition-all border border-blue-100 w-max" title="<?= htmlspecialchars(basename($path)) ?>">
                                                            <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                                            <span class="max-w-[150px] truncate"><?= htmlspecialchars(basename($path)) ?></span>
                                                        </a>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php else: ?>
                                                <span class="text-slate-400 text-sm">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-6 py-4">
                                            <?php if($certificates): ?>
                                                <div class="flex flex-col items-start gap-2">
                                                    <?php foreach (['review' => 'LYDO Completeness Review', 'recording' => 'Official Recording', 'skcc' => 'Certification'] as $certificateType => $certificateLabel): ?>
                                                        <?php if (isset($certificates[$certificateType])): ?>
                                                            <a href="certification?id=<?= (int)$certificates[$certificateType]['id'] ?>" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-emerald-50 text-emerald-700 hover:bg-emerald-600 hover:text-white rounded-md text-xs font-bold transition-all border border-emerald-200">
                                                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z"/></svg>
                                                                <?= htmlspecialchars($certificateLabel) ?>
                                                            </a>
                                                        <?php endif; ?>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php else: ?>
                                                <span class="text-slate-400 text-sm">Pending</span>
                                            <?php endif; ?>
                                            <?php if ($row['status'] === 'returned'): ?>
                                                <p class="text-xs text-red-700 mt-2">Returned reason: <?= htmlspecialchars($row['remarks'] ?: 'No reason provided.') ?></p>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-6 py-4 text-slate-700"><?= !empty($project['start_date']) ? date('M d, Y', strtotime($project['start_date'])) : '—' ?></td>
                                        <td class="px-6 py-4 text-slate-700"><?= !empty($project['finish_date']) ? date('M d, Y', strtotime($project['finish_date'])) : '—' ?></td>
                                        <td class="px-6 py-4 text-slate-700"><?= htmlspecialchars(!empty($project['contractor']) ? $project['contractor'] : '—') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Sidebar: Milestones -->
    <div class="space-y-6">
        <div class="card bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
            <div class="px-6 py-5 border-b border-slate-200 bg-slate-50/80">
                <h3 class="text-lg font-bold text-slate-900">Project Milestones</h3>
                <p class="text-xs text-slate-500 mt-0.5">Track the 4-stage SK project workflow</p>
            </div>
            <div class="p-6">
                <div class="relative">
                    <!-- Vertical line -->
                    <div class="absolute left-4 top-4 bottom-4 w-0.5 bg-slate-200 z-0"></div>

                    <div class="space-y-6 relative z-10">
                        <?php
                        $stage_labels = [
                            'planning'       => ['label' => 'Planning',        'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2'],
                            'lydo_approved'  => ['label' => 'Approved by LYDO', 'icon' => 'M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z'],
                            'sk_fed_approved' => ['label' => 'Approved by SK Federation', 'icon' => 'M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z'],
                            'final'          => ['label' => 'Final Approval', 'icon' => 'M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 00-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z'],
                        ];
                        foreach ($stages as $stage):
                            $achieved = isset($milestones[$stage]);
                            $info = $stage_labels[$stage];
                        ?>
                        <div class="flex gap-4">
                            <!-- Circle indicator -->
                            <div class="flex-shrink-0 w-8 h-8 rounded-full flex items-center justify-center z-10 shadow-sm
                                <?= $achieved ? 'bg-emerald-500 border-2 border-emerald-500' : 'bg-white border-2 border-slate-300' ?>">
                                <?php if ($achieved): ?>
                                    <svg class="w-4 h-4 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>
                                <?php else: ?>
                                    <svg class="w-4 h-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="<?= $info['icon'] ?>"/></svg>
                                <?php endif; ?>
                            </div>
                            <!-- Content -->
                            <div class="flex-1 pb-2">
                                <div class="flex items-center justify-between">
                                    <p class="text-sm font-bold <?= $achieved ? 'text-emerald-700' : 'text-slate-500' ?>"><?= $info['label'] ?></p>
                                </div>
                                <?php if ($achieved): ?>
                                    <p class="text-xs text-slate-500 mt-0.5"><?= date('M d, Y', strtotime($milestones[$stage]['date_achieved'] ?: $milestones[$stage]['created_at'])) ?></p>
                                    <?php if (!empty($milestones[$stage]['description'])): ?>
                                        <p class="text-xs text-slate-600 mt-1 italic">"<?= htmlspecialchars($milestones[$stage]['description']) ?>"</p>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <p class="text-xs text-slate-400 mt-0.5">Not yet completed</p>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Project Details Modal -->
<div id="projectDetailsModal" class="hidden fixed inset-0 z-50 overflow-y-auto" aria-labelledby="project-details-title" role="dialog" aria-modal="true">
    <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
        <div data-close-project-details class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm" aria-hidden="true" onclick="document.getElementById('projectDetailsModal').classList.add('hidden'); document.getElementById('projectDetailsModal').style.display='none'"></div>
        <div class="relative z-10 inline-block align-bottom bg-white rounded-2xl text-left shadow-2xl sm:my-8 sm:align-middle sm:max-w-2xl sm:w-full max-h-[calc(100vh-3rem)] overflow-y-auto border border-slate-100">
            <div class="flex items-start justify-between gap-4 px-6 py-5 border-b border-slate-100">
                <div>
                    <h3 class="text-xl font-bold text-slate-800" id="project-details-title">Project Details</h3>
                    <p class="text-sm text-slate-500 mt-1">Saving submits the project details and budget to LYDO for review. The reference code is generated and cannot be changed.</p>
                </div>
                <button type="button" data-close-project-details aria-label="Close Project Details" class="inline-flex h-9 w-9 flex-shrink-0 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-800 focus:outline-none focus:ring-2 focus:ring-blue-500" onclick="document.getElementById('projectDetailsModal').classList.add('hidden'); document.getElementById('projectDetailsModal').style.display='none'">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <form id="projectDetailsForm" class="px-6 py-5 space-y-5" enctype="multipart/form-data">
                <input type="hidden" name="project_id" value="<?= (int) $project['id'] ?>">
                <input type="hidden" name="project_csrf_token" value="<?= htmlspecialchars($projectCsrfToken, ENT_QUOTES, 'UTF-8') ?>">
                <div>
                    <label for="projectTitle" class="block text-sm font-semibold text-slate-700 mb-1.5">Project Title</label>
                    <input id="projectTitle" name="title" type="text" maxlength="255" required value="<?= htmlspecialchars($project['title'], ENT_QUOTES, 'UTF-8') ?>" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-blue-600 outline-none">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="projectReferenceCode" class="block text-sm font-semibold text-slate-700 mb-1.5">Reference Code</label>
                        <input id="projectReferenceCode" type="text" readonly value="<?= htmlspecialchars($project['abyip_code'] ?? '', ENT_QUOTES, 'UTF-8') ?>" class="w-full px-4 py-3 bg-slate-100 border border-slate-200 rounded-xl text-slate-500">
                    </div>
                    <div>
                        <label for="projectBudget" class="block text-sm font-semibold text-slate-700 mb-1.5">Approved Budget (₱)</label>
                        <input id="projectBudget" name="budget" type="number" min="0.01" step="0.01" required value="<?= htmlspecialchars(number_format((float) $project['budget'], 2, '.', ''), ENT_QUOTES, 'UTF-8') ?>" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-blue-600 outline-none">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="projectStartDate" class="block text-sm font-semibold text-slate-700 mb-1.5">Start Date</label>
                        <input id="projectStartDate" name="start_date" type="date" value="<?= htmlspecialchars($project['start_date'] ?? '', ENT_QUOTES, 'UTF-8') ?>" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-blue-600 outline-none">
                    </div>
                    <div>
                        <label for="projectFinishDate" class="block text-sm font-semibold text-slate-700 mb-1.5">Finish Date</label>
                        <input id="projectFinishDate" name="finish_date" type="date" value="<?= htmlspecialchars($project['finish_date'] ?? '', ENT_QUOTES, 'UTF-8') ?>" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-blue-600 outline-none">
                    </div>
                </div>
                <div>
                    <label for="projectContractor" class="block text-sm font-semibold text-slate-700 mb-1.5">Contractor</label>
                    <input id="projectContractor" name="contractor" type="text" maxlength="255" value="<?= htmlspecialchars($project['contractor'] ?? '', ENT_QUOTES, 'UTF-8') ?>" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-blue-600 outline-none">
                </div>
                <div>
                    <label for="projectBudgetCategory" class="block text-sm font-semibold text-slate-700 mb-1.5">Budget Category</label>
                    <select id="projectBudgetCategory" name="budget_category" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-blue-600 outline-none">
                        <?php foreach ($budgetCategories as $category): ?>
                            <option value="<?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?>" <?= $project['budget_category'] === $category ? 'selected' : '' ?>><?= htmlspecialchars($category === 'Climate Change Adaptation' ? 'Climate Change Adaptation & Disaster Risk' : $category, ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                        <option value="Other" <?= $projectCategoryIsCustom || $project['budget_category'] === 'Other' ? 'selected' : '' ?>>Other</option>
                    </select>
                    <input id="customProjectBudgetCategory" name="custom_budget_category" type="text" maxlength="100" value="<?= $projectCategoryIsCustom ? htmlspecialchars($project['budget_category'], ENT_QUOTES, 'UTF-8') : '' ?>" class="<?= $projectCategoryIsCustom || $project['budget_category'] === 'Other' ? 'mt-3 w-full' : 'hidden mt-3 w-full' ?> px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-blue-600 outline-none" placeholder="Enter a budget category">
                </div>
                <div>
                    <label for="projectDescription" class="block text-sm font-semibold text-slate-700 mb-1.5">Description / Alignment with ABYIP</label>
                    <textarea id="projectDescription" name="description" rows="3" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-blue-600 outline-none resize-y"><?= htmlspecialchars($project['description'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                </div>
                <div>
                    <label for="projectImagesInput" class="block text-sm font-semibold text-slate-700 mb-1.5">Project Photos</label>
                    <p class="mb-3 text-xs leading-relaxed text-slate-500">Optional: add up to 5 JPEG, PNG, or WebP images. Photos appear in the public project details carousel and rotate every 3 seconds. Each image must be 5 MB or smaller.</p>
                    <?php if (!empty($projectImages)): ?>
                        <div class="mb-3 grid grid-cols-2 gap-3 sm:grid-cols-3">
                            <?php foreach ($projectImages as $imageIndex => $image): ?>
                                <?php if (preg_match('~^uploads/project-images/[a-f0-9]{32}\.(?:jpe?g|png|webp)$~i', $image['image_path'])): ?>
                                    <figure class="overflow-hidden rounded-lg border border-slate-200 bg-slate-50">
                                        <img src="/FundSystem/<?= htmlspecialchars($image['image_path'], ENT_QUOTES, 'UTF-8') ?>" alt="Current project photo <?= (int) $imageIndex + 1 ?>" class="h-28 w-full object-cover">
                                        <figcaption class="flex items-center justify-between gap-2 px-2 py-1 text-xs text-slate-500">
                                            <span>Photo <?= (int) $imageIndex + 1 ?></span>
                                            <label class="inline-flex items-center gap-1">
                                                <input type="checkbox" name="remove_project_image_ids[]" value="<?= (int) $image['id'] ?>" data-remove-project-image class="rounded border-slate-300 text-red-600">
                                                Remove
                                            </label>
                                        </figcaption>
                                    </figure>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="mb-3 text-xs text-slate-500">No project photos uploaded yet.</p>
                    <?php endif; ?>
                    <input id="projectImagesInput" name="project_images[]" type="file" accept="image/jpeg,image/png,image/webp" multiple data-existing-count="<?= count($projectImages) ?>" class="block w-full text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-slate-100 file:px-4 file:py-2 file:font-semibold hover:file:bg-slate-200">
                    <p id="projectImagesStatus" class="mt-2 text-xs text-slate-500" aria-live="polite"></p>
                    <div id="projectImagesPreview" class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3" aria-label="Selected project photos"></div>
                </div>
            </form>
            <div class="bg-slate-50 px-6 py-4 border-t border-slate-100 flex justify-end gap-3">
                <button type="button" data-close-project-details onclick="document.getElementById('projectDetailsModal').classList.add('hidden'); document.getElementById('projectDetailsModal').style.display='none'" class="px-5 py-2.5 rounded-xl border border-slate-200 bg-white text-sm font-semibold text-slate-700 hover:bg-slate-50">Cancel</button>
                <button type="submit" form="projectDetailsForm" id="saveProjectDetailsBtn" class="px-6 py-2.5 rounded-xl bg-slate-900 text-sm font-semibold text-white hover:bg-slate-800">Save &amp; Submit for Review</button>
            </div>
        </div>
    </div>
</div>

<script src="/FundSystem/assets/js/project-details.js?v=project-review-1"></script>

<script>
function updateProjectStatus(projectId, newStatus) {
    const formData = new FormData();
    formData.append('project_id', projectId);
    formData.append('status', newStatus);

    fetch('api/project/update_status', {
        method: 'POST',
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: 'success',
                title: 'Project status updated to ' + newStatus,
                showConfirmButton: false,
                timer: 2000
            }).then(() => window.location.reload());
        } else {
            Swal.fire('Error', data.message, 'error');
        }
    });
}
</script>

<?php
$content = ob_get_clean();
require 'views/layout.php';
?>
