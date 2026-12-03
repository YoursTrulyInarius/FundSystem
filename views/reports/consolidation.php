<?php
require_once 'core/Database.php';
require_once 'views/reports/mar_helpers.php';
require_once 'controllers/PublicController.php';

$database = new Database();
$db = $database->connect();
$canReviewMars = ($_SESSION['role'] ?? '') === 'lydo';
$canApproveMars = ($_SESSION['role'] ?? '') === 'sk_fed';

$selected_year = isset($_GET['year']) ? intval($_GET['year']) : date('Y');
$selected_year = $selected_year > 2000 ? $selected_year : date('Y');
$csvCell = static function($value) {
    $value = (string) $value;
    return preg_match('/^[\s]*[=+\-@]/', $value) ? "'" . $value : $value;
};

if (isset($_GET['export']) && $_GET['export'] === 'barangay-summary') {
    if (!$canReviewMars) {
        http_response_code(403);
        exit('Only LYDO can export the barangay MAR summary.');
    }

    $barangayMonths = [];
    foreach (PublicController::getBarangayNames($db) as $barangayName) {
        $barangayMonths[$barangayName] = [];
    }
    $monthlyReportQuery = $db->prepare(
        "SELECT TRIM(REPLACE(u.barangay_name, 'Barangay ', '')) AS barangay_name, r.month
         FROM reports r
         JOIN users u ON r.user_id = u.id
         WHERE r.year = :year AND u.role = 'sk_admin'
         ORDER BY barangay_name, r.month"
    );
    $monthlyReportQuery->execute([':year' => $selected_year]);
    foreach ($monthlyReportQuery->fetchAll(PDO::FETCH_ASSOC) as $monthlyReport) {
        $barangayName = trim((string) $monthlyReport['barangay_name']);
        if ($barangayName === '' || (int) $monthlyReport['month'] < 1 || (int) $monthlyReport['month'] > 12) {
            continue;
        }
        if (!isset($barangayMonths[$barangayName])) {
            $barangayMonths[$barangayName] = [];
        }
        $barangayMonths[$barangayName][(int) $monthlyReport['month']] = true;
    }

    uksort($barangayMonths, 'strnatcasecmp');
    $completeBarangayCount = 0;
    foreach ($barangayMonths as $submittedMonths) {
        if (count($submittedMonths) === 12) {
            $completeBarangayCount++;
        }
    }
    $incompleteBarangayCount = count($barangayMonths) - $completeBarangayCount;
    $filename = sprintf('mar_barangay_summary_%d.csv', $selected_year);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('X-Content-Type-Options: nosniff');
    $output = fopen('php://output', 'w');
    if ($output === false) {
        throw new RuntimeException('Unable to create the MAR summary export.');
    }
    fwrite($output, "\xEF\xBB\xBF");
    fputcsv($output, ['MAR Barangay Submission Summary', $selected_year]);
    fputcsv($output, ['Complete means all 12 monthly MARs were submitted for the selected reporting year.']);
    fputcsv($output, ['Complete barangays', $completeBarangayCount]);
    fputcsv($output, ['Incomplete barangays', $incompleteBarangayCount]);
    fputcsv($output, []);
    fputcsv($output, [
        'Summary',
        'Barangay',
        'Months Submitted',
        'Submitted Months',
        'Missing Months',
        'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun',
        'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'
    ]);

    foreach ([true, false] as $isComplete) {
        foreach ($barangayMonths as $barangayName => $submittedMonths) {
            if ((count($submittedMonths) === 12) !== $isComplete) {
                continue;
            }
            $submittedMonthNames = [];
            $missingMonthNames = [];
            $monthCells = [];
            for ($month = 1; $month <= 12; $month++) {
                $hasSubmission = isset($submittedMonths[$month]);
                $monthCells[] = $hasSubmission ? 'Submitted' : 'Missing';
                if ($hasSubmission) {
                    $submittedMonthNames[] = date('F', mktime(0, 0, 0, $month, 1));
                } else {
                    $missingMonthNames[] = date('F', mktime(0, 0, 0, $month, 1));
                }
            }
            fputcsv($output, array_map($csvCell, array_merge([
                $isComplete ? 'Complete' : 'Incomplete',
                $barangayName,
                count($submittedMonths) . ' of 12',
                implode(', ', $submittedMonthNames),
                implode(', ', $missingMonthNames)
            ], $monthCells)));
        }
    }
    fclose($output);
    exit;
}

$reportQuery = "SELECT r.*, u.barangay_name, u.full_name as submitter 
    FROM reports r 
    JOIN users u ON r.user_id = u.id 
    WHERE r.year = :year
    ORDER BY r.submitted_at DESC";
$stmt = $db->prepare($reportQuery);
$stmt->execute([':year' => $selected_year]);
$reports = $stmt->fetchAll(PDO::FETCH_ASSOC);

$summaryQuery = "SELECT 
    COUNT(*) AS total_submissions,
    SUM(CASE WHEN r.status = 'reviewed' THEN 1 ELSE 0 END) AS reviewed_count,
    SUM(CASE WHEN r.status = 'returned' THEN 1 ELSE 0 END) AS returned_count,
    SUM(CASE WHEN r.status = 'pending' THEN 1 ELSE 0 END) AS pending_count,
    COUNT(DISTINCT TRIM(REPLACE(u.barangay_name, 'Barangay ', ''))) AS barangay_count
    FROM reports r 
    JOIN users u ON r.user_id = u.id 
    WHERE r.year = :year";
$summaryStmt = $db->prepare($summaryQuery);
$summaryStmt->execute([':year' => $selected_year]);
$summary = $summaryStmt->fetch(PDO::FETCH_ASSOC);

$selected_period_label = (string)$selected_year;

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $filename = sprintf('mar_consolidation_%d.csv', $selected_year);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $output = fopen('php://output', 'w');
    if ($output === false) {
        throw new RuntimeException('Unable to create the MAR export.');
    }
    fwrite($output, "\xEF\xBB\xBF");
    fputcsv($output, array_map($csvCell, ['Barangay', 'Submitter', 'Reporting Period', 'Status', 'Remarks', 'Submitted At (PHT)']));
    foreach ($reports as $report) {
        fputcsv($output, array_map($csvCell, [
            $report['barangay_name'] ?? '',
            $report['submitter'] ?? '',
            date('F', mktime(0, 0, 0, $report['month'], 10)) . ' ' . $report['year'],
            $report['status'],
            $report['remarks'] ?? '',
            date('Y-m-d H:i:s', strtotime($report['submitted_at'])) . ' PHT'
        ]));
    }
    fclose($output);
    exit;
}

$page_title = 'MAR Consolidation & Compliance Monitoring';
ob_start();
?>

<!-- Header -->
<div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 mb-6">
    <div>
        <h2 class="text-2xl font-extrabold text-slate-900">MAR Consolidation & Compliance Monitoring</h2>
        <p class="text-sm text-slate-500">
            <?php if ($canReviewMars): ?>
                Add optional remarks to pending MAR rows. Approve the MAR, or reject it with a required reason.
            <?php elseif ($canApproveMars): ?>
                Approve or reject MARs that have passed LYDO review. Rejections require a reason.
            <?php else: ?>
                Track compliance and consolidate Monthly Accomplishment Reports across constituent barangays.
            <?php endif; ?>
        </p>
    </div>
    <div class="flex flex-wrap gap-3 items-center">
        <label for="mar-filter-year" class="text-sm text-slate-500">Year</label>
        <form action="" method="get" class="flex flex-wrap gap-2 items-center">
            <select id="mar-filter-year" name="year" class="px-3 py-2 border border-slate-200 rounded-xl bg-white text-sm text-slate-700 focus:outline-none focus:border-blue-500">
                <?php for ($year = date('Y'); $year >= date('Y') - 3; $year--): ?>
                    <option value="<?= $year ?>" <?= $selected_year === $year ? 'selected' : '' ?>><?= $year ?></option>
                <?php endfor; ?>
            </select>
            <button type="submit" class="btn-primary text-sm">Filter</button>
        </form>
        <a href="?year=<?= $selected_year ?>&export=csv" class="inline-flex items-center gap-2 px-3 py-2 rounded-xl bg-slate-900 text-white text-sm font-semibold hover:bg-slate-800 transition">
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a2 2 0 002 2h12a2 2 0 002-2v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
            Export CSV
        </a>
        <?php if ($canReviewMars): ?>
            <a href="?year=<?= $selected_year ?>&amp;export=barangay-summary" class="inline-flex items-center gap-2 px-3 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700 transition">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16M8 6v12m8-12v12"/></svg>
                Export Barangay Summary
            </a>
        <?php endif; ?>
    </div>
</div>

<div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 mb-6">
    <div class="card p-5 border border-slate-200 rounded-2xl bg-slate-50">
        <p class="text-xs uppercase tracking-[0.3em] text-slate-500 mb-2">Selected Period</p>
        <p class="text-lg font-bold text-slate-900"><?= htmlspecialchars($selected_period_label) ?></p>
    </div>
    <div class="card p-5 border border-slate-200 rounded-2xl bg-white">
        <p class="text-xs uppercase tracking-[0.3em] text-slate-500 mb-2">Total Submissions</p>
        <p class="text-3xl font-black text-slate-900"><?= number_format($summary['total_submissions'] ?: 0) ?></p>
    </div>
    <div class="card p-5 border border-slate-200 rounded-2xl bg-white">
        <p class="text-xs uppercase tracking-[0.3em] text-slate-500 mb-2">Reviewed</p>
        <p class="text-3xl font-black text-emerald-700"><?= number_format($summary['reviewed_count'] ?: 0) ?></p>
    </div>
    <div class="card p-5 border border-slate-200 rounded-2xl bg-white">
        <p class="text-xs uppercase tracking-[0.3em] text-slate-500 mb-2">Returned</p>
        <p class="text-3xl font-black text-red-700"><?= number_format($summary['returned_count'] ?: 0) ?></p>
    </div>
    <div class="card p-5 border border-slate-200 rounded-2xl bg-white">
        <p class="text-xs uppercase tracking-[0.3em] text-slate-500 mb-2">Barangays Covered</p>
        <p class="text-3xl font-black text-slate-900"><?= number_format($summary['barangay_count'] ?: 0) ?></p>
    </div>
</div>

<!-- Compliance Overview Table -->
<div class="card overflow-hidden bg-white rounded-2xl shadow-sm border border-slate-200">
    <div class="px-6 py-5 border-b border-slate-200 bg-slate-50/80 flex justify-between items-center">
        <h3 class="text-base font-bold text-slate-900">Barangay MAR Submissions Dataset</h3>
        <span class="text-xs text-slate-500 font-medium"><?= count($reports) ?> Total Submissions</span>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-left text-sm text-slate-600 border-collapse">
            <thead class="bg-slate-50/50 text-slate-500 text-xs uppercase font-bold tracking-wider border-b border-slate-200">
                <tr>
                    <th class="px-6 py-4">Barangay</th>
                    <th class="px-6 py-4">Submitted By</th>
                    <th class="px-6 py-4">Reporting Period</th>
                    <th class="px-6 py-4">Status</th>
                    <th class="px-6 py-4">Remarks</th>
                    <th class="px-6 py-4">Submitted Date</th>
                    <th class="px-6 py-4 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php if (!empty($reports)): ?>
                    <?php foreach ($reports as $report): ?>
                        <?php
                        $detailsPayload = mar_details_payload($report);
                        $detailsPayload['can_edit_remarks'] = $canReviewMars && $report['status'] === 'pending';
                        $formData = mar_form_data($report);
                        ?>
                        <tr class="hover:bg-blue-50/50 transition-colors">
                            <td class="px-6 py-4 font-bold text-slate-900"><?= htmlspecialchars($report['barangay_name'] ?? 'N/A') ?></td>
                            <td class="px-6 py-4 text-slate-700"><?= htmlspecialchars($report['submitter']) ?></td>
                            <td class="px-6 py-4 font-medium text-slate-900">
                                <?= date("F", mktime(0, 0, 0, $report['month'], 10)) ?> <?= htmlspecialchars($report['year']) ?>
                            </td>
                            <td class="px-6 py-4">
                                <?php if ($report['status'] === 'reviewed'): ?>
                                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">LYDO Approved — Awaiting SK Federation</span>
                                <?php elseif ($report['status'] === 'returned'): ?>
                                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold bg-red-100 text-red-800 border border-red-200">Returned for Correction</span>
                                <?php elseif ($report['status'] === 'recorded'): ?>
                                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold bg-blue-100 text-blue-800 border border-blue-200">Approved by SK Federation</span>
                                <?php elseif ($report['status'] === 'pending'): ?>
                                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold bg-amber-100 text-amber-800 border border-amber-200">Pending Review</span>
                                <?php else: ?>
                                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold bg-slate-100 text-slate-700 border border-slate-200">Status unavailable</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-6 py-4 text-slate-600 max-w-xs">
                                <?= $report['status'] === 'returned' ? htmlspecialchars($report['remarks'] ?: 'No rejection reason provided.') : '—' ?>
                            </td>
                            <td class="px-6 py-4 text-xs text-slate-400 font-medium"><?= date('M d, Y h:i A', strtotime($report['submitted_at'])) ?> PHT</td>
                            <td class="px-6 py-4 text-right">
                                <button type="button" data-mar-details="<?= htmlspecialchars(json_encode($detailsPayload), ENT_QUOTES, 'UTF-8') ?>"
                                    class="inline-flex items-center justify-center px-3 py-1.5 bg-indigo-50 text-indigo-700 hover:bg-indigo-100 rounded-lg text-xs font-bold transition-all">
                                    View Form
                                </button>
                                <button type="button" data-view-files data-report-id="<?= (int)$report['id'] ?>" data-can-manage="false"
                                    data-files="<?= htmlspecialchars(json_encode([
                                        'session_minutes' => $report['session_minutes_path'] ?? null,
                                        'attendance_records' => $report['attendance_records_path'] ?? null,
                                        'post_activity_reports' => $report['post_activity_reports_path'] ?? null,
                                        'financial_reports' => $report['financial_reports_path'] ?? null,
                                        'other_images' => $formData['other_images'],
                                        'attachment_labels' => mar_attachment_labels($report),
                                        'lydo_remarks' => $detailsPayload['lydo_remarks']
                                    ]), ENT_QUOTES, 'UTF-8') ?>"
                                    class="inline-flex items-center justify-center px-3 py-1.5 bg-slate-100 text-slate-700 hover:bg-slate-900 hover:text-white rounded-lg text-xs font-bold transition-all">
                                    View Documents
                                </button>
                                <?php if ($canReviewMars && $report['status'] === 'pending'): ?>
                                    <button type="button" onclick="reviewItem('mar', <?= (int)$report['id'] ?>, 'approve')" class="ml-1 inline-flex items-center justify-center px-3 py-1.5 bg-emerald-500 text-white hover:bg-emerald-600 rounded-lg text-xs font-bold transition-all">
                                        Approve
                                    </button>
                                    <button type="button" onclick="reviewItem('mar', <?= (int)$report['id'] ?>, 'return')" class="ml-1 inline-flex items-center justify-center px-3 py-1.5 bg-red-50 border border-red-200 text-red-700 hover:bg-red-100 rounded-lg text-xs font-bold transition-all">
                                        Reject
                                    </button>
                                <?php endif; ?>
                                <?php if ($canApproveMars && $report['status'] === 'reviewed'): ?>
                                    <button type="button" onclick="approveItem('mar', <?= (int)$report['id'] ?>)" class="ml-1 inline-flex items-center justify-center px-3 py-1.5 bg-indigo-500 text-white hover:bg-indigo-600 rounded-lg text-xs font-bold transition-all">
                                        Final Approve
                                    </button>
                                    <button type="button" onclick="rejectMarItem(<?= (int)$report['id'] ?>)" class="ml-1 inline-flex items-center justify-center px-3 py-1.5 bg-red-50 border border-red-200 text-red-700 hover:bg-red-100 rounded-lg text-xs font-bold transition-all">
                                        Reject
                                    </button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="7" class="px-6 py-12 text-center text-slate-400">No barangay MAR submissions found.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- View Files Modal -->
<div id="viewFilesModal" class="hidden fixed inset-0 z-50 overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
    <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
        <div class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm transition-opacity" aria-hidden="true" onclick="document.getElementById('viewFilesModal').classList.add('hidden')"></div>
        <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>
        <div class="inline-block align-bottom bg-white rounded-2xl text-left overflow-hidden shadow-2xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full border border-slate-100">
            <div class="bg-white px-6 pt-6 pb-6">
                <h3 class="text-xl font-bold text-slate-900 tracking-tight mb-4">Submitted MAR Documents</h3>
                <div class="space-y-3">
                    <div class="flex justify-between items-center p-3 border border-slate-100 rounded-xl bg-slate-50">
                        <div class="min-w-0">
                            <span data-document-label="session_minutes" class="text-sm font-semibold text-slate-700">1. SK Minutes with Attendance and photo documentation</span>
                            <p data-document-remark="session_minutes" class="hidden mt-1 whitespace-pre-wrap break-words text-xs text-amber-800"></p>
                        </div>
                        <a id="link_session_minutes" href="#" class="inline-flex items-center rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-indigo-700 hover:bg-indigo-100">View Document</a>
                    </div>
                    <div class="flex justify-between items-center p-3 border border-slate-100 rounded-xl bg-slate-50">
                        <div class="min-w-0">
                            <span data-document-label="attendance_records" class="text-sm font-semibold text-slate-700">2. SK Resolutions</span>
                            <p data-document-remark="attendance_records" class="hidden mt-1 whitespace-pre-wrap break-words text-xs text-amber-800"></p>
                        </div>
                        <a id="link_attendance_records" href="#" class="inline-flex items-center rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-indigo-700 hover:bg-indigo-100">View Document</a>
                    </div>
                    <div class="flex justify-between items-center p-3 border border-slate-100 rounded-xl bg-slate-50">
                        <div class="min-w-0">
                            <span data-document-label="post_activity_reports" class="text-sm font-semibold text-slate-700">3. Post Activity Report with Pictures</span>
                            <p data-document-remark="post_activity_reports" class="hidden mt-1 whitespace-pre-wrap break-words text-xs text-amber-800"></p>
                        </div>
                        <a id="link_post_activity" href="#" class="inline-flex items-center rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-indigo-700 hover:bg-indigo-100">View Document</a>
                    </div>
                    <div class="flex justify-between items-center p-3 border border-slate-100 rounded-xl bg-slate-50">
                        <div class="min-w-0">
                            <span data-document-label="financial_reports" class="text-sm font-semibold text-slate-700">4. Copy of Monthly Utilization Report (with DV)</span>
                            <p data-document-remark="financial_reports" class="hidden mt-1 whitespace-pre-wrap break-words text-xs text-amber-800"></p>
                        </div>
                        <a id="link_financial_reports" href="#" class="inline-flex items-center rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-indigo-700 hover:bg-indigo-100">View Document</a>
                    </div>
                    <div id="otherImageDocuments" class="hidden"></div>
                </div>
            </div>
            <div class="bg-slate-50 px-6 py-4 flex flex-row-reverse border-t border-slate-100">
                <button type="button" onclick="document.getElementById('viewFilesModal').classList.add('hidden')" class="px-5 py-2.5 bg-slate-900 text-white rounded-xl text-xs font-bold hover:bg-slate-800 transition">
                    Close
                </button>
            </div>
        </div>
    </div>
</div>

<?php require 'views/reports/document_preview_modal.php'; ?>
<?php require 'views/reports/mar_details_modal.php'; ?>

<script src="assets/js/document-preview.js"></script>
<script src="assets/js/mar-details.js"></script>
<script src="assets/js/reports.js"></script>
<?php if ($canReviewMars): ?>
<script src="assets/js/lydo.js"></script>
<?php endif; ?>
<?php if ($canApproveMars): ?>
<script src="assets/js/fed.js"></script>
<?php endif; ?>

<?php
$content = ob_get_clean();
require 'views/layout.php';
?>
