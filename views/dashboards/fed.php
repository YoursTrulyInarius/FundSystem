<?php
require_once 'core/Database.php';
require_once 'views/reports/mar_helpers.php';

$database = new Database();
$db = $database->connect();
$projectStatusLabels = ['planned' => 'Plan', 'ongoing' => 'Ongoing', 'completed' => 'Complete'];
$transactionTypeLabels = ['project_details' => 'Project Details'];

// Fetch LYDO-reviewed reports (MARs) waiting for SK Federation approval
$mars_query = "SELECT r.*, u.barangay_name 
               FROM reports r 
               JOIN users u ON r.user_id = u.id 
               WHERE r.status = 'reviewed' 
               ORDER BY r.submitted_at ASC";
$mars_stmt = $db->query($mars_query);
$pending_mars = $mars_stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch LYDO-reviewed transactions waiting for SK Federation approval
$tx_query = "SELECT t.*, p.title as project_title, p.abyip_code AS project_reference_code,
                    p.budget AS project_budget, p.budget_category AS project_budget_category,
                    p.status AS project_status, p.start_date AS project_start_date,
                    p.finish_date AS project_finish_date, p.contractor AS project_contractor,
                    p.description AS project_description, u.barangay_name,
                    (SELECT c.review_status
                     FROM certifications c
                     WHERE c.transaction_id = t.id AND c.type = 'review'
                     ORDER BY c.id DESC
                     LIMIT 1) AS lydo_review_status
             FROM transactions t 
             JOIN projects p ON t.project_id = p.id 
             JOIN users u ON p.user_id = u.id 
             WHERE t.status = 'reviewed' 
             ORDER BY t.created_at ASC";
$tx_stmt = $db->query($tx_query);
$pending_txs = $tx_stmt->fetchAll(PDO::FETCH_ASSOC);

// Stats
$recorded_tx_count = $db->query("SELECT COUNT(*) FROM transactions WHERE status = 'recorded'")->fetchColumn();
$recorded_mars_count = $db->query("SELECT COUNT(*) FROM reports WHERE status = 'recorded'")->fetchColumn();
$total_pending = count($pending_mars) + count($pending_txs);

$page_title = 'SK Federation Dashboard';
ob_start();
?>

<div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8 relative z-10">
    <div class="card p-6 bg-white border border-slate-200 shadow-sm rounded-2xl">
        <h3 class="text-sm font-bold text-slate-500 mb-1 uppercase tracking-wider">Pending Approvals</h3>
        <p class="text-4xl font-black text-slate-900"><?= $total_pending ?></p>
    </div>
    <div class="card p-6 bg-white border border-slate-200 shadow-sm rounded-2xl">
        <h3 class="text-sm font-bold text-slate-500 mb-1 uppercase tracking-wider">Approved MARs</h3>
        <p class="text-4xl font-black text-slate-900"><?= $recorded_mars_count ?></p>
    </div>
    <div class="card p-6 bg-white border border-slate-200 shadow-sm rounded-2xl">
        <h3 class="text-sm font-bold text-slate-500 mb-1 uppercase tracking-wider">Approved Transactions</h3>
        <p class="text-4xl font-black text-slate-900"><?= $recorded_tx_count ?></p>
    </div>
</div>

<p class="mb-6 text-sm text-slate-600">Only transactions certified as complete by the LYDO appear here for SK Federation recording. The SK Federation can approve a MAR without remarks or reject it with a required reason; submitted details and documents cannot be edited here.</p>

<div class="grid grid-cols-1 gap-8">
    <!-- Pending Transactions Table -->
    <div class="card overflow-hidden bg-white rounded-2xl shadow-sm border border-slate-200">
        <div class="px-6 py-5 border-b border-slate-200 bg-slate-50/80 flex justify-between items-center">
            <h3 class="text-lg font-bold text-slate-900">Transactions Awaiting SK Federation Recording (<?= count($pending_txs) ?>)</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm text-slate-600">
                <thead class="bg-slate-50/50 border-b border-slate-200 text-slate-500 uppercase tracking-wider text-xs font-bold">
                    <tr>
                        <th class="px-6 py-4">Barangay / Project</th>
                        <th class="px-6 py-4">Transaction Details</th>
                        <th class="px-6 py-4 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if(count($pending_txs) > 0): ?>
                        <?php foreach($pending_txs as $tx): ?>
                            <tr class="hover:bg-blue-50/50 transition-colors">
                                <td class="px-6 py-4">
                                    <div class="font-bold text-slate-900"><?= htmlspecialchars($tx['barangay_name']) ?></div>
                                    <div class="text-xs text-slate-500 break-words max-w-[220px]"><?= htmlspecialchars($tx['project_title']) ?></div>
                                </td>
                                <td class="px-6 py-4">
                                    <div class="font-bold text-slate-800">₱<?= number_format($tx['amount'], 2) ?></div>
                                    <?php $transactionType = $transactionTypeLabels[$tx['type']] ?? ucfirst(str_replace('_', ' ', (string) $tx['type'])); ?>
                                    <div class="text-sm text-slate-500 whitespace-nowrap"><?= htmlspecialchars($transactionType) ?> (<?= htmlspecialchars($tx['reference_no'] ?? '') ?>)</div>
                                    <div class="mt-2 space-y-1 border-t border-slate-200 pt-2 text-xs text-slate-600">
                                        <div>Project Reference: <span class="font-mono font-semibold text-slate-800"><?= htmlspecialchars($tx['project_reference_code'] ?? 'N/A') ?></span></div>
                                        <div>Project Budget: <span class="font-semibold text-slate-800">₱<?= number_format((float) $tx['project_budget'], 2) ?></span></div>
                                        <div>Budget Category: <span class="font-semibold text-slate-800"><?= htmlspecialchars(!empty($tx['project_budget_category']) ? $tx['project_budget_category'] : 'Not specified') ?></span></div>
                                        <?php $projectStatus = $tx['project_status'] ?? ''; ?>
                                        <div>Project Status: <span class="font-semibold text-slate-800"><?= htmlspecialchars($projectStatusLabels[$projectStatus] ?? ($projectStatus !== '' ? $projectStatus : 'Not specified')) ?></span></div>
                                        <div>Dates: <span class="font-semibold text-slate-800"><?= !empty($tx['project_start_date']) ? date('M d, Y', strtotime($tx['project_start_date'])) : 'Not specified' ?> – <?= !empty($tx['project_finish_date']) ? date('M d, Y', strtotime($tx['project_finish_date'])) : 'Not specified' ?></span></div>
                                        <div>Contractor: <span class="font-semibold text-slate-800"><?= htmlspecialchars(!empty($tx['project_contractor']) ? $tx['project_contractor'] : 'Not specified') ?></span></div>
                                        <div class="whitespace-pre-line">Description: <?= htmlspecialchars(!empty($tx['project_description']) ? $tx['project_description'] : 'No description provided.') ?></div>
                                    </div>
                                    <?php 
                                        $documentPath = $tx['document_path'] ?? '';
                                        $paths = [];
                                        if (is_string($documentPath) && trim($documentPath) !== '') {
                                            $decodedPaths = json_decode($documentPath, true);
                                            if (json_last_error() === JSON_ERROR_NONE && is_array($decodedPaths)) {
                                                $paths = $decodedPaths;
                                            } else {
                                                $paths = [$documentPath];
                                            }
                                        }
                                        $paths = array_values(array_filter($paths, function ($path) {
                                            return is_string($path) && trim($path) !== '';
                                        }));
                                    ?>
                                    <div class="flex flex-col gap-2 mt-2">
                                        <?php if (count($paths) > 0): ?>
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
                                <td class="px-6 py-4 text-right whitespace-nowrap">
                                    <button
                                        onclick="approveItem('tx', <?= (int) $tx['id'] ?>, this.dataset)"
                                        data-barangay="<?= htmlspecialchars($tx['barangay_name'], ENT_QUOTES, 'UTF-8') ?>"
                                        data-reference-no="<?= htmlspecialchars($tx['reference_no'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                        data-project-activity="<?= htmlspecialchars($tx['project_title'], ENT_QUOTES, 'UTF-8') ?>"
                                        data-amount="<?= htmlspecialchars((string) $tx['amount'], ENT_QUOTES, 'UTF-8') ?>"
                                        data-registry-control-no="<?= htmlspecialchars(sprintf('REG-%s-%06d', date('Y'), (int) $tx['id']), ENT_QUOTES, 'UTF-8') ?>"
                                        data-entry-no="<?= htmlspecialchars(sprintf('ENT-%s-%06d', date('Y'), (int) $tx['id']), ENT_QUOTES, 'UTF-8') ?>"
                                        data-compliance-status="<?= htmlspecialchars([
                                            'complete' => 'Complete and in order',
                                            'minor_clarification' => 'Complete but subject to minor clarification'
                                        ][$tx['lydo_review_status'] ?? ''] ?? 'Unavailable - LYDO review required', ENT_QUOTES, 'UTF-8') ?>"
                                        data-today="<?= date('Y-m-d') ?>"
                                        class="inline-flex items-center gap-1.5 justify-center px-4 py-2 bg-indigo-500 text-white hover:bg-indigo-600 shadow-sm hover:shadow-md rounded-lg text-sm font-bold transition-all">
                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                                        Record &amp; Certify
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="3" class="px-6 py-12 text-center text-slate-500">
                                No LYDO-approved transactions are awaiting final approval.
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
            <h3 class="text-lg font-bold text-slate-900">MARs Awaiting Final Approval (<?= count($pending_mars) ?>)</h3>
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
                                <td class="px-6 py-4 text-right whitespace-nowrap">
                                    <button onclick="approveItem('mar', <?= $mar['id'] ?>)" class="inline-flex items-center gap-1.5 justify-center px-4 py-2 bg-indigo-500 text-white hover:bg-indigo-600 shadow-sm hover:shadow-md rounded-lg text-sm font-bold transition-all">
                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                                        Approve
                                    </button>
                                    <button onclick="rejectMarItem(<?= $mar['id'] ?>)" class="inline-flex items-center gap-1.5 justify-center px-4 py-2 bg-red-50 border border-red-200 text-red-700 hover:bg-red-100 shadow-sm rounded-lg text-sm font-bold transition-all">
                                        Reject
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="4" class="px-6 py-12 text-center text-slate-500">
                                No LYDO-approved MARs are awaiting final approval.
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
<script src="assets/js/fed.js?v=<?= filemtime(__DIR__ . '/../../assets/js/fed.js') ?>"></script>

<?php
$content = ob_get_clean();
require 'views/layout.php';
?>
