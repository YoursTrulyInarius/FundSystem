<?php
require_once 'controllers/PublicController.php';
require_once 'core/Database.php';
require_once 'views/reports/mar_helpers.php';

$database = new Database();
$db = $database->connect();
$projectStatusLabels = ['planned' => 'Plan', 'ongoing' => 'Ongoing', 'completed' => 'Complete'];

$barangays = PublicController::getBarangayNames($db);
$selected_barangay = isset($_GET['barangay']) && is_string($_GET['barangay']) ? trim($_GET['barangay']) : '';
if ($selected_barangay !== '' && !in_array($selected_barangay, $barangays, true)) {
    $selected_barangay = '';
}
$barangay_filter = $selected_barangay !== '' ? " AND TRIM(REPLACE(u.barangay_name, 'Barangay ', '')) = :barangay" : '';
$filter_params = $selected_barangay !== '' ? [':barangay' => $selected_barangay] : [];

// Fetch Pending Reports (MARs) with Barangay Names
$mars_query = "SELECT r.*, u.barangay_name 
               FROM reports r 
               JOIN users u ON r.user_id = u.id 
               WHERE r.status = 'pending'{$barangay_filter}
               ORDER BY r.submitted_at ASC";
$mars_stmt = $db->prepare($mars_query);
$mars_stmt->execute($filter_params);
$pending_mars = $mars_stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch Pending Transactions with Barangay Names & Project Titles
$tx_query = "SELECT t.*, p.title as project_title, p.abyip_code AS project_reference_code,
                    p.budget AS project_budget, p.budget_category AS project_budget_category,
                    p.status AS project_status, p.start_date AS project_start_date,
                    p.finish_date AS project_finish_date, p.contractor AS project_contractor,
                    p.description AS project_description, u.barangay_name
             FROM transactions t 
             JOIN projects p ON t.project_id = p.id 
             JOIN users u ON p.user_id = u.id 
             WHERE t.status = 'pending'{$barangay_filter}
             ORDER BY t.created_at ASC";
$tx_stmt = $db->prepare($tx_query);
$tx_stmt->execute($filter_params);
$pending_txs = $tx_stmt->fetchAll(PDO::FETCH_ASSOC);

// Stats
$reviewed_tx_query = "SELECT COUNT(*) FROM transactions t JOIN projects p ON t.project_id = p.id JOIN users u ON p.user_id = u.id WHERE t.status != 'pending'{$barangay_filter}";
$reviewed_tx_stmt = $db->prepare($reviewed_tx_query);
$reviewed_tx_stmt->execute($filter_params);
$reviewed_tx_count = $reviewed_tx_stmt->fetchColumn();

$reviewed_mars_query = "SELECT COUNT(*) FROM reports r JOIN users u ON r.user_id = u.id WHERE r.status != 'pending'{$barangay_filter}";
$reviewed_mars_stmt = $db->prepare($reviewed_mars_query);
$reviewed_mars_stmt->execute($filter_params);
$reviewed_mars_count = $reviewed_mars_stmt->fetchColumn();
$total_pending = count($pending_mars) + count($pending_txs);

$page_title = 'LYDO Dashboard';
ob_start();
?>

<div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8 relative z-10">
    <form method="get" action="dashboard" class="md:col-span-3 flex flex-wrap items-end gap-3">
        <div>
            <label for="barangayFilter" class="mb-1 block text-sm font-semibold text-slate-700">Filter by barangay</label>
            <select id="barangayFilter" name="barangay" onchange="this.form.submit()"
                class="min-w-56 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                <option value="">All Barangays</option>
                <?php foreach ($barangays as $barangay): ?>
                    <option value="<?= htmlspecialchars($barangay) ?>" <?= $selected_barangay === $barangay ? 'selected' : '' ?>>
                        Barangay <?= htmlspecialchars($barangay) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
    </form>
    <div class="card p-6 bg-white border border-slate-200 shadow-sm rounded-2xl">
        <h3 class="text-sm font-bold text-slate-500 mb-1 uppercase tracking-wider">Pending Reviews</h3>
        <p class="text-4xl font-black text-slate-900"><?= $total_pending ?></p>
    </div>
    <div class="card p-6 bg-white border border-slate-200 shadow-sm rounded-2xl">
        <h3 class="text-sm font-bold text-slate-500 mb-1 uppercase tracking-wider">Reviewed MARs</h3>
        <p class="text-4xl font-black text-slate-900"><?= $reviewed_mars_count ?></p>
    </div>
    <div class="card p-6 bg-white border border-slate-200 shadow-sm rounded-2xl">
        <h3 class="text-sm font-bold text-slate-500 mb-1 uppercase tracking-wider">Reviewed Transactions</h3>
        <p class="text-4xl font-black text-slate-900"><?= $reviewed_tx_count ?></p>
    </div>
</div>

<div class="grid grid-cols-1 gap-8">
    <!-- Pending Transactions Table -->
    <div class="card overflow-hidden bg-white rounded-2xl shadow-sm border border-slate-200">
        <div class="px-6 py-5 border-b border-slate-200 bg-slate-50/80 flex justify-between items-center">
            <h3 class="text-lg font-bold text-slate-900">Pending Transactions (<?= count($pending_txs) ?>)</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm text-slate-600">
                <thead class="bg-slate-50/50 border-b border-slate-200 text-slate-500 uppercase tracking-wider text-xs font-bold">
                    <tr>
                        <th class="px-6 py-4">Barangay / Project</th>
                        <th class="px-6 py-4">Transaction Details</th>
                        <th class="px-6 py-4">Deadline Tracker</th>
                        <th class="px-6 py-4 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if(count($pending_txs) > 0): ?>
                        <?php foreach($pending_txs as $tx): ?>
                            <?php 
                                // Calculate Deadline (3 working days - for simplicity, 3 days)
                                $created_at = new DateTime($tx['created_at']);
                                $now = new DateTime();
                                $interval = $now->diff($created_at);
                                $days_elapsed = $interval->days;
                                $is_overdue = $days_elapsed >= 3;
                            ?>
                            <tr class="hover:bg-blue-50/50 transition-colors">
                                <td class="px-6 py-4">
                                    <div class="font-bold text-slate-900"><?= htmlspecialchars($tx['barangay_name']) ?></div>
                                    <div class="text-xs text-slate-500 truncate max-w-[150px]"><?= htmlspecialchars($tx['project_title']) ?></div>
                                </td>
                                <td class="px-6 py-4">
                                    <div class="font-bold text-slate-800">₱<?= number_format($tx['amount'], 2) ?></div>
                                    <div class="text-sm text-slate-500 whitespace-nowrap"><?= htmlspecialchars($tx['type'] === 'project_details' ? 'Project Details' : ucwords(str_replace('_', ' ', $tx['type']))) ?> (<?= htmlspecialchars($tx['reference_no']) ?>)</div>
                                    <div class="mt-2 space-y-1 border-t border-slate-200 pt-2 text-xs text-slate-600">
                                        <div>Project Reference: <span class="font-mono font-semibold text-slate-800"><?= htmlspecialchars($tx['project_reference_code'] ?? 'N/A') ?></span></div>
                                        <div>Project Budget: <span class="font-semibold text-slate-800">₱<?= number_format((float) $tx['project_budget'], 2) ?></span></div>
                                        <div>Budget Category: <span class="font-semibold text-slate-800"><?= htmlspecialchars(!empty($tx['project_budget_category']) ? $tx['project_budget_category'] : 'Not specified') ?></span></div>
                                        <div>Project Status: <span class="font-semibold text-slate-800"><?= htmlspecialchars($projectStatusLabels[$tx['project_status']] ?? $tx['project_status']) ?></span></div>
                                        <div>Dates: <span class="font-semibold text-slate-800"><?= !empty($tx['project_start_date']) ? date('M d, Y', strtotime($tx['project_start_date'])) : 'Not specified' ?> – <?= !empty($tx['project_finish_date']) ? date('M d, Y', strtotime($tx['project_finish_date'])) : 'Not specified' ?></span></div>
                                        <div>Contractor: <span class="font-semibold text-slate-800"><?= htmlspecialchars(!empty($tx['project_contractor']) ? $tx['project_contractor'] : 'Not specified') ?></span></div>
                                        <div class="whitespace-pre-line">Description: <?= htmlspecialchars(!empty($tx['project_description']) ? $tx['project_description'] : 'No description provided.') ?></div>
                                    </div>
                                    <?php 
                                        $documentPath = $tx['document_path'] ?? null;
                                        $paths = $documentPath !== null && $documentPath !== '' ? json_decode($documentPath, true) : [];
                                        if ($documentPath !== null && $documentPath !== '' && (json_last_error() !== JSON_ERROR_NONE || !is_array($paths))) {
                                            $paths = [$documentPath];
                                        }
                                    ?>
                                    <div class="flex flex-col gap-2 mt-2">
                                        <?php if (!empty($paths)): ?>
                                            <?php foreach ($paths as $path): ?>
                                                <button type="button" data-preview-file="<?= htmlspecialchars($path, ENT_QUOTES, 'UTF-8') ?>" data-preview-title="<?= htmlspecialchars(basename($path), ENT_QUOTES, 'UTF-8') ?>" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-50 text-blue-700 hover:bg-blue-600 hover:text-white rounded-md text-xs font-bold transition-all border border-blue-100 hover:border-blue-600 w-max text-left" title="<?= htmlspecialchars(basename($path)) ?>">
                                                    <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" /></svg>
                                                    <span class="max-w-[150px] truncate"><?= htmlspecialchars(basename($path)) ?></span>
                                                </button>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <span class="text-xs text-slate-400">No attachment</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="px-6 py-4">
                                    <?php if($is_overdue): ?>
                                        <span class="inline-flex items-center px-2 py-1 rounded-md text-xs font-bold bg-red-100 text-red-700 border border-red-200">
                                            OVERDUE (<?= $days_elapsed ?> days)
                                        </span>
                                    <?php else: ?>
                                        <span class="inline-flex items-center px-2 py-1 rounded-md text-xs font-bold bg-amber-100 text-amber-700 border border-amber-200">
                                            <?= 3 - $days_elapsed ?> Days Left
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-6 py-4 text-right space-x-2 whitespace-nowrap">
                                    <button
                                        onclick="reviewItem('tx', <?= (int) $tx['id'] ?>, 'approve', this.dataset)"
                                        data-barangay="<?= htmlspecialchars($tx['barangay_name'], ENT_QUOTES, 'UTF-8') ?>"
                                        data-reference-no="<?= htmlspecialchars($tx['reference_no'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                        data-project-activity="<?= htmlspecialchars($tx['project_title'], ENT_QUOTES, 'UTF-8') ?>"
                                        data-amount="<?= htmlspecialchars((string) $tx['amount'], ENT_QUOTES, 'UTF-8') ?>"
                                        data-today="<?= date('Y-m-d') ?>"
                                        class="inline-flex items-center gap-1.5 justify-center px-4 py-2 bg-emerald-500 text-white hover:bg-emerald-600 shadow-sm hover:shadow-md rounded-lg text-sm font-bold transition-all">
                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" /></svg>
                                        Review &amp; Certify
                                    </button>
                                    <button onclick="reviewItem('tx', <?= $tx['id'] ?>, 'return')" class="inline-flex items-center gap-1.5 justify-center px-4 py-2 bg-white border border-slate-300 text-slate-700 hover:bg-slate-50 hover:text-slate-900 shadow-sm rounded-lg text-sm font-bold transition-all">
                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6" /></svg>
                                        Return
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="4" class="px-6 py-12 text-center text-slate-500">
                                No pending transactions for review.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Pending MARs Table -->
    <div class="card overflow-hidden bg-white rounded-2xl shadow-sm border border-slate-200">
        <div class="px-6 py-5 border-b border-slate-200 bg-slate-50/80 flex justify-between items-center">
            <div>
                <h3 class="text-lg font-bold text-slate-900">Pending MARs (<?= count($pending_mars) ?>)</h3>
                <p class="mt-1 text-sm text-slate-500">Add optional remarks to report rows. Approve the MAR, or reject it with a required reason.</p>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm text-slate-600">
                <thead class="bg-slate-50/50 border-b border-slate-200 text-slate-500 uppercase tracking-wider text-xs font-bold">
                    <tr>
                        <th class="px-6 py-4">Barangay</th>
                        <th class="px-6 py-4">Coverage Period</th>
                        <th class="px-6 py-4">Attachments</th>
                        <th class="px-6 py-4 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if(count($pending_mars) > 0): ?>
                        <?php foreach($pending_mars as $mar): ?>
                            <?php
                            $detailsPayload = mar_details_payload($mar);
                            $detailsPayload['can_edit_remarks'] = true;
                            $attachmentLabels = mar_attachment_labels($mar);
                            ?>
                            <tr class="hover:bg-blue-50/50 transition-colors">
                                <td class="px-6 py-4 font-bold text-slate-900"><?= htmlspecialchars($mar['barangay_name']) ?></td>
                                <td class="px-6 py-4 font-medium"><?= date("F Y", mktime(0, 0, 0, $mar['month'], 1, $mar['year'])) ?></td>
                                <td class="px-6 py-4 text-sm space-y-2 whitespace-nowrap">
                                    <button type="button" data-mar-details="<?= htmlspecialchars(json_encode($detailsPayload), ENT_QUOTES, 'UTF-8') ?>" class="mb-1 flex items-center gap-2 font-semibold text-indigo-700 hover:text-indigo-900">View MAR Form</button>
                                    <button type="button" data-preview-file="<?= htmlspecialchars($mar['session_minutes_path'], ENT_QUOTES, 'UTF-8') ?>" data-preview-title="<?= htmlspecialchars($attachmentLabels['session_minutes'], ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-2 text-blue-600 hover:text-blue-800 transition-colors whitespace-nowrap text-left">
                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
                                        <?= htmlspecialchars($attachmentLabels['session_minutes']) ?>
                                    </button>
                                    <button type="button" data-preview-file="<?= htmlspecialchars($mar['attendance_records_path'], ENT_QUOTES, 'UTF-8') ?>" data-preview-title="<?= htmlspecialchars($attachmentLabels['attendance_records'], ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-2 text-blue-600 hover:text-blue-800 transition-colors whitespace-nowrap text-left">
                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" /></svg>
                                        <?= htmlspecialchars($attachmentLabels['attendance_records']) ?>
                                    </button>
                                    <button type="button" data-preview-file="<?= htmlspecialchars($mar['post_activity_reports_path'], ENT_QUOTES, 'UTF-8') ?>" data-preview-title="<?= htmlspecialchars($attachmentLabels['post_activity_reports'], ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-2 text-blue-600 hover:text-blue-800 transition-colors whitespace-nowrap text-left">
                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" /></svg>
                                        <?= htmlspecialchars($attachmentLabels['post_activity_reports']) ?>
                                    </button>
                                    <button type="button" data-preview-file="<?= htmlspecialchars($mar['financial_reports_path'], ENT_QUOTES, 'UTF-8') ?>" data-preview-title="<?= htmlspecialchars($attachmentLabels['financial_reports'], ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-2 text-blue-600 hover:text-blue-800 transition-colors whitespace-nowrap text-left">
                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                                        <?= htmlspecialchars($attachmentLabels['financial_reports']) ?>
                                    </button>
                                </td>
                                <td class="px-6 py-4 text-right space-x-2 whitespace-nowrap">
                                    <button onclick="reviewItem('mar', <?= $mar['id'] ?>, 'approve')" class="inline-flex items-center gap-1.5 justify-center px-4 py-2 bg-emerald-500 text-white hover:bg-emerald-600 shadow-sm hover:shadow-md rounded-lg text-sm font-bold transition-all">
                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" /></svg>
                                        Approve
                                    </button>
                                    <button onclick="reviewItem('mar', <?= $mar['id'] ?>, 'reject')" class="inline-flex items-center gap-1.5 justify-center px-4 py-2 bg-red-50 border border-red-200 text-red-700 hover:bg-red-100 shadow-sm rounded-lg text-sm font-bold transition-all">
                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6" /></svg>
                                        Reject
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="4" class="px-6 py-12 text-center text-slate-500">
                                No pending Monthly Accomplishment Reports.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require 'views/reports/document_preview_modal.php'; ?>
<?php require 'views/reports/mar_details_modal.php'; ?>

<script src="assets/js/document-preview.js"></script>
<script src="assets/js/mar-details.js"></script>
<script src="assets/js/lydo.js?v=annex2-a4-v6"></script>

<?php
$content = ob_get_clean();
require 'views/layout.php';
?>
