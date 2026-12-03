<?php
$documentHeadings = [
    'resolution_abyip' => 'SK RESOLUTION<br>APPROVING THE<br>ABYIP ' . (int) $year,
    'resolution_cbydp' => 'SK RESOLUTION<br>APPROVING THE<br>CBYDP ' . (int) $year . '–' . (int) $year + 2,
    'cbydp' => 'CBYDP<br>' . (int) $year . '–' . (int) $year + 2,
    'abyip' => 'ABYIP<br>' . (int) $year,
    'annual_budget' => 'SK ANNUAL<br>BUDGET ' . (int) $year,
    'annex_b' => 'ANNEX B<br>FROM BARANGAY',
    'transmittal' => 'TRANSMITTAL<br>TO LYDO',
    'annex_e' => 'ANNEX E<br>SK HONORARIUM'
];
$uploadedCount = count(array_filter($folderAttachments));
$totalDocuments = count($annualDocuments);
$complianceStatus = $uploadedCount === $totalDocuments
    ? 'Fully Complied'
    : 'In Progress';
$complianceStatusClass = $complianceStatus === 'Fully Complied'
    ? 'border-emerald-200 bg-emerald-50 text-emerald-800'
    : 'border-amber-200 bg-amber-50 text-amber-900';
$reviewStatusPresentation = static function($status, $available) {
    if (!$available) {
        return ['label' => 'Unavailable', 'class' => 'border-amber-200 bg-amber-50 text-amber-800'];
    }
    if ($status === 'Complete') {
        return ['label' => 'Complied', 'class' => 'border-amber-300 bg-amber-100 text-amber-900'];
    }
    if (in_array($status, ['With Correction', 'Lacking'], true)) {
        return ['label' => $status, 'class' => 'border-rose-200 bg-rose-50 text-rose-800'];
    }
    return ['label' => 'Not set', 'class' => 'border-slate-200 bg-slate-100 text-slate-600'];
};
?>

<section class="space-y-5">
    <div class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white p-5 shadow-sm md:flex-row md:items-end md:justify-between">
        <div>
            <p class="text-xs font-bold uppercase tracking-[0.16em] text-slate-500">SK Council uploads</p>
            <h1 class="mt-1 text-xl font-bold text-slate-900"><?= (int) $year ?> SK Plan and Budget Attachments</h1>
            <p class="mt-1 text-sm text-slate-600">Upload the annual documents and photos requested by LYDO.</p>
        </div>
        <div class="flex flex-wrap items-end gap-3">
            <form method="get" action="<?= htmlspecialchars(($GLOBALS['base_path'] ?? '/') . 'annual-uploads', ENT_QUOTES, 'UTF-8') ?>">
                <label for="annualUploadYear" class="mb-1 block text-xs font-semibold uppercase tracking-wide text-slate-600">Record year</label>
                <select id="annualUploadYear" name="year" onchange="this.form.submit()" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-800 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                    <?php foreach ($yearOptions as $optionYear): ?>
                        <option value="<?= (int) $optionYear ?>" <?= (int) $optionYear === (int) $year ? 'selected' : '' ?>><?= (int) $optionYear ?></option>
                    <?php endforeach; ?>
                </select>
            </form>
            <?php if (count($folders) > 1): ?>
                <form method="get" action="<?= htmlspecialchars(($GLOBALS['base_path'] ?? '/') . 'annual-uploads', ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="year" value="<?= (int) $year ?>">
                    <label for="annualUploadFolder" class="mb-1 block text-xs font-semibold uppercase tracking-wide text-slate-600">Annual folder</label>
                    <select id="annualUploadFolder" name="folder" onchange="this.form.submit()" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-800 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                        <?php foreach ($folders as $folder): ?>
                            <option value="<?= htmlspecialchars($folder, ENT_QUOTES, 'UTF-8') ?>" <?= $folder === $selectedFolder ? 'selected' : '' ?>>
                                <?= htmlspecialchars($folder, ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>
            <?php elseif ($selectedFolder !== ''): ?>
                <div>
                    <span class="mb-1 block text-xs font-semibold uppercase tracking-wide text-slate-600">Annual folder</span>
                    <span class="inline-flex rounded-lg border border-slate-300 bg-slate-50 px-3 py-2 text-sm font-semibold text-slate-800">
                        <?= htmlspecialchars($selectedFolder, ENT_QUOTES, 'UTF-8') ?>
                    </span>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($selectedFolder === ''): ?>
        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-4 text-sm text-amber-900" role="status">
            <p class="font-semibold">No annual folder found for <?= (int) $year ?>.</p>
            <p class="mt-1">Create or rename a folder to include <?= (int) $year ?>, then return here to upload its documents.</p>
            <a href="<?= htmlspecialchars(($GLOBALS['base_path'] ?? '/') . 'annual', ENT_QUOTES, 'UTF-8') ?>" class="mt-3 inline-flex rounded-lg bg-amber-400 px-3 py-2 text-sm font-semibold text-slate-900 hover:bg-amber-300">
                Open Annual Documents
            </a>
        </div>
    <?php else: ?>
        <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="overflow-auto">
                <table class="w-full min-w-[1712px] border-collapse text-left text-xs text-slate-700">
                    <thead class="sticky top-0 z-20 bg-slate-100 text-[11px] font-bold uppercase tracking-wide text-slate-700">
                        <tr>
                            <?php foreach ($documentHeadings as $documentKey => $heading): ?>
                                <th class="w-40 border border-slate-300 px-2 py-3 text-center leading-5"><?= $heading ?></th>
                            <?php endforeach; ?>
                            <th class="w-72 border border-slate-300 px-3 py-3">LYDO Remarks</th>
                            <th class="w-36 border border-slate-300 px-3 py-3 text-center">Overall status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr class="align-top hover:bg-slate-50/70">
                            <?php foreach ($annualDocuments as $documentKey => $document): ?>
                                <?php
                                    $hasAttachment = !empty($folderAttachments[$documentKey]);
                                    $reviewStatus = $reviewStatusPresentation(
                                        $lydoAnnualRecord[$document['statusField']] ?? '',
                                        $reviewDataAvailable
                                    );
                                    $accept = $document['kind'] === 'photo'
                                        ? 'image/jpeg,image/png,image/webp'
                                        : '.pdf,.doc,.docx,.xls,.xlsx';
                                ?>
                                <td class="border border-slate-200 p-2 align-top">
                                    <div class="mb-2 text-center">
                                        <span data-lydo-review-status class="inline-flex rounded-full border px-2 py-1 text-[9px] font-bold <?= $reviewStatus['class'] ?>">
                                            LYDO: <?= htmlspecialchars($reviewStatus['label'], ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    </div>
                                    <div data-attachment-links class="<?= $hasAttachment ? '' : 'hidden' ?>" <?= $hasAttachment ? '' : 'hidden' ?>>
                                        <?php foreach ($folderAttachments[$documentKey] ?? [] as $attachmentIndex => $attachmentPath): ?>
                                            <?php
                                                $attachmentUrl = ($GLOBALS['base_path'] ?? '/') . 'api/annual/attachment?owner_id=' .
                                                    (int) $_SESSION['user_id'] . '&folder=' . rawurlencode($selectedFolder) .
                                                    '&document=' . rawurlencode($documentKey) . '&file=' .
                                                    rawurlencode(basename($attachmentPath));
                                            ?>
                                            <a
                                                class="mb-2 block text-center text-[10px] font-semibold text-blue-700 hover:text-blue-900"
                                                data-attachment-link
                                                <?= $document['kind'] === 'photo' ? 'data-annual-image' : 'target="_blank" rel="noopener"' ?>
                                                href="<?= htmlspecialchars($attachmentUrl, ENT_QUOTES, 'UTF-8') ?>"
                                            >View uploaded <?= $document['kind'] === 'photo' ? 'photo ' . ((int) $attachmentIndex + 1) : 'file' ?></a>
                                        <?php endforeach; ?>
                                    </div>
                                    <form class="annual-attachment-form space-y-2" enctype="multipart/form-data">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['annual_csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="folder" value="<?= htmlspecialchars($selectedFolder, ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="document" value="<?= htmlspecialchars($documentKey, ENT_QUOTES, 'UTF-8') ?>">
                                        <label class="sr-only" for="annualAttachment-<?= htmlspecialchars($documentKey, ENT_QUOTES, 'UTF-8') ?>">
                                            Upload <?= htmlspecialchars($document['title'], ENT_QUOTES, 'UTF-8') ?>
                                        </label>
                                        <input
                                            id="annualAttachment-<?= htmlspecialchars($documentKey, ENT_QUOTES, 'UTF-8') ?>"
                                            type="file"
                                            name="<?= $document['kind'] === 'photo' ? 'attachment[]' : 'attachment' ?>"
                                            accept="<?= $accept ?>"
                                            <?= $document['kind'] === 'photo' ? 'multiple data-max-files="' . (int) $document['maxFiles'] . '"' : '' ?>
                                            required
                                            class="block w-full text-[10px] text-slate-600 file:mr-1 file:rounded-md file:border-0 file:bg-slate-100 file:px-1.5 file:py-1 file:text-[10px] file:font-semibold file:text-slate-700 hover:file:bg-slate-200"
                                        >
                                        <button type="submit" class="w-full rounded-md bg-amber-400 px-2 py-1.5 text-[10px] font-semibold text-slate-900 hover:bg-amber-300">
                                            Upload <?= $document['kind'] === 'photo' ? 'Photo' : 'File' ?>
                                        </button>
                                        <p class="min-h-4 text-center text-[9px] text-slate-500" data-upload-status aria-live="polite">
                                            <?= $hasAttachment ? 'Uploaded · select new files to replace' : ($document['kind'] === 'photo' ? 'Up to 5 photos · 7 MB each' : 'PDF, Word, Excel · 20 MB max') ?>
                                        </p>
                                    </form>
                                </td>
                            <?php endforeach; ?>
                            <td class="border border-slate-200 p-2 align-top">
                                <?php if ($remarksLoadError !== ''): ?>
                                    <p class="rounded-md border border-rose-200 bg-rose-50 px-2 py-2 text-xs text-rose-800" role="status">
                                        <?= htmlspecialchars($remarksLoadError, ENT_QUOTES, 'UTF-8') ?>
                                    </p>
                                <?php elseif (trim($remarks) !== ''): ?>
                                    <p class="min-h-20 whitespace-pre-wrap break-words rounded-md border border-slate-200 bg-slate-50 px-2 py-2 text-xs text-slate-700">
                                        <?= htmlspecialchars($remarks, ENT_QUOTES, 'UTF-8') ?>
                                    </p>
                                <?php endif; ?>
                            </td>
                            <td class="border border-slate-200 p-3 text-center align-middle">
                                <span data-compliance-status class="inline-flex rounded-md border px-2 py-1 text-[10px] font-bold <?= $complianceStatusClass ?>">
                                    <?= htmlspecialchars($complianceStatus, ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</section>

<div id="annualImageModal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="annualImageModalTitle">
    <div class="absolute inset-0 bg-slate-950/80" data-close-annual-image-modal></div>
    <div class="relative z-10 flex max-h-[95vh] w-full max-w-6xl flex-col rounded-xl bg-slate-900 p-3 shadow-2xl">
        <div class="mb-2 flex items-center justify-between gap-3">
            <h2 id="annualImageModalTitle" class="truncate text-sm font-semibold text-white">Uploaded photo</h2>
            <button type="button" data-close-annual-image-modal aria-label="Close image preview" class="inline-flex h-9 w-9 flex-shrink-0 items-center justify-center rounded-lg text-white hover:bg-white/15 focus:outline-none focus:ring-2 focus:ring-white">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <img id="annualImageModalImage" src="" alt="" class="mx-auto max-h-[calc(95vh-4rem)] max-w-full rounded object-contain">
    </div>
</div>

<script>
window.annualWorkspaceConfig = <?= json_encode($uploadConfig, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
</script>
<script src="assets/js/annual-image-preview.js?v=annual-image-preview-1" defer></script>
<script src="assets/js/annual-editor.js?v=annual-image-modal-2" defer></script>
