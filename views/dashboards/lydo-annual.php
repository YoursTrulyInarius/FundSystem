<?php
$statusFields = [
    'resolution_abyip_status' => 'SK Resolution<br>Approving the<br>ABYIP ' . $year,
    'resolution_cbydp_status' => 'SK Resolution<br>Approving the<br>CBYDP ' . $year . '–' . ($year + 2),
    'cbydp_status' => 'CBYDP<br>' . $year . '–' . ($year + 2),
    'abyip_status' => 'ABYIP<br>' . $year,
    'annual_budget_status' => 'SK Annual Budget<br>' . $year,
    'annex_b_status' => 'Annex B<br>From Barangay',
    'transmittal_status' => 'Transmittal<br>to LYDO',
    'annex_e_status' => 'Annex E<br>SK Honorarium'
];
$statusClass = static function($status) {
    if ($status === 'Complete') {
        return 'border-amber-300 bg-amber-100 text-amber-900';
    }
    if ($status === 'With Correction' || $status === 'Lacking') {
        return 'border-rose-300 bg-rose-100 text-rose-800';
    }
    return 'border-slate-300 bg-slate-100 text-slate-600';
};
?>

<section class="<?= $isReadOnly ? '' : 'space-y-5' ?>">
    <?php if (!$isReadOnly): ?>
    <div class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white p-5 shadow-sm md:flex-row md:items-end md:justify-between">
        <div>
            <p class="text-xs font-bold uppercase tracking-[0.16em] text-slate-500">LYDO records</p>
            <h1 class="mt-1 text-xl font-bold text-slate-900"><?= (int) $year ?> SK Plan and Budget Attachments</h1>
            <p class="mt-1 text-sm text-slate-600">Track each barangay’s annual submissions. Changes save automatically.</p>
        </div>
        <div class="flex flex-wrap items-end gap-3">
            <form method="get" action="<?= htmlspecialchars(($GLOBALS['base_path'] ?? '/') . 'lydo-annual', ENT_QUOTES, 'UTF-8') ?>">
                <label for="trackerYear" class="mb-1 block text-xs font-semibold uppercase tracking-wide text-slate-600">Record year</label>
                <select id="trackerYear" name="year" onchange="this.form.submit()" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-800 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
                    <?php foreach ($yearOptions as $optionYear): ?>
                        <option value="<?= (int) $optionYear ?>" <?= (int) $optionYear === (int) $year ? 'selected' : '' ?>><?= (int) $optionYear ?></option>
                    <?php endforeach; ?>
                </select>
            </form>
            <div>
                <label for="barangaySearch" class="mb-1 block text-xs font-semibold uppercase tracking-wide text-slate-600">Find barangay</label>
                <input id="barangaySearch" type="search" placeholder="Search..." class="w-44 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($loadError !== ''): ?>
        <div role="alert" class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800"><?= htmlspecialchars($loadError, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <?php if (!$isReadOnly): ?>
    <div class="flex flex-wrap items-center gap-x-5 gap-y-2 text-xs font-medium text-slate-600">
        <span class="font-semibold text-slate-700">Status key:</span>
        <span class="rounded-md border border-amber-300 bg-amber-100 px-2 py-1 text-amber-900">Complied</span>
        <span class="rounded-md border border-rose-300 bg-rose-100 px-2 py-1 text-rose-800">With Correction / Lacking</span>
        <span class="rounded-md border border-slate-300 bg-slate-100 px-2 py-1 text-slate-600">Not set</span>
        <span id="trackerSaveSummary" class="ml-auto text-slate-500" aria-live="polite"><?= count($barangays) ?> <?= count($barangays) === 1 ? 'barangay' : 'barangays' ?></span>
    </div>
    <?php endif; ?>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-auto">
            <table id="lydoAnnualTable" class="w-full <?= $isReadOnly ? 'min-w-[980px] table-fixed' : 'min-w-[1450px]' ?> border-collapse text-left text-xs text-slate-700" data-year="<?= (int) $year ?>" data-read-only="<?= $isReadOnly ? 'true' : 'false' ?>" data-save-url="<?= $isReadOnly ? '' : htmlspecialchars($saveUrl, ENT_QUOTES, 'UTF-8') ?>" data-csrf="<?= $isReadOnly ? '' : htmlspecialchars($_SESSION['lydo_annual_csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                <thead class="sticky top-0 z-20 <?= $isReadOnly ? 'bg-blue-100' : 'bg-slate-100' ?> text-[11px] font-bold uppercase tracking-wide text-slate-700">
                    <?php if ($isReadOnly): ?>
                        <tr>
                            <th colspan="<?= count($statusFields) + 3 ?>" class="border border-slate-300 bg-blue-100 px-3 py-1 text-center text-[10px] font-bold tracking-wide text-slate-900">
                                <?= (int) $year ?> SK PLAN AND BUDGET ATTACHMENTS
                            </th>
                        </tr>
                    <?php endif; ?>
                    <tr>
                        <th class="sticky left-0 z-30 <?= $isReadOnly ? 'w-28 border border-slate-300 bg-blue-100 px-2 py-2' : 'w-48 border border-slate-300 bg-slate-100 px-3 py-3' ?>">Barangay</th>
                        <?php foreach ($statusFields as $field => $label): ?>
                            <th class="<?= $isReadOnly ? 'w-[86px] border border-slate-300 px-1 py-2 leading-4' : 'w-36 border border-slate-300 px-2 py-3 leading-5' ?> text-center"><?= $label ?></th>
                        <?php endforeach; ?>
                        <th class="<?= $isReadOnly ? 'w-28 border border-slate-300 px-2 py-2' : 'w-64 border border-slate-300 px-3 py-3' ?>">Remarks</th>
                        <th class="<?= $isReadOnly ? 'w-20 border border-slate-300 px-2 py-2' : 'w-36 border border-slate-300 px-2 py-3' ?> text-center"><?= $isReadOnly ? 'Status' : 'Overall Status' ?></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    <?php if (count($barangays) === 0): ?>
                        <tr><td colspan="<?= count($statusFields) + 3 ?>" class="px-4 py-12 text-center text-sm text-slate-500">No barangays were found. Add SK Council accounts or barangay profiles first.</td></tr>
                    <?php else: ?>
                        <?php foreach ($barangays as $barangay): ?>
                            <?php
                            $row = $records[$barangay] ?? [];
                            $rowStatus = static function($field) use ($row) {
                                return is_string($row[$field] ?? null) ? $row[$field] : '';
                            };
                            ?>
                            <tr class="lydo-annual-row hover:bg-slate-50/70" data-barangay="<?= htmlspecialchars($barangay, ENT_QUOTES, 'UTF-8') ?>">
                                <th scope="row" class="sticky left-0 z-10 border border-slate-200 bg-white <?= $isReadOnly ? 'px-2 py-1 text-[10px]' : 'px-3 py-3 text-sm' ?> font-semibold text-slate-800">
                                    <?php if ($isReadOnly): ?>
                                        <?= htmlspecialchars($barangay, ENT_QUOTES, 'UTF-8') ?>
                                    <?php else: ?>
                                        <span class="block">Barangay</span>
                                        <span class="block"><?= htmlspecialchars($barangay, ENT_QUOTES, 'UTF-8') ?></span>
                                    <?php endif; ?>
                                </th>
                                <?php foreach ($statusFields as $field => $label): ?>
                                    <td class="border border-slate-200 <?= $isReadOnly ? 'p-1' : 'p-2' ?> align-middle">
                                        <?php
                                            $attachmentKey = null;
                                            foreach ($annualDocuments as $documentKey => $document) {
                                                if ($document['statusField'] === $field) {
                                                    $attachmentKey = $documentKey;
                                                    break;
                                                }
                                            }
                                            $attachments = $attachmentKey !== null
                                                ? ($annualAttachments[$barangay][$attachmentKey] ?? [])
                                                : [];
                                        ?>
                                        <select data-record-field="<?= htmlspecialchars($field, ENT_QUOTES, 'UTF-8') ?>" aria-label="<?= htmlspecialchars(trim(strip_tags(str_replace('<br>', ' ', $label))), ENT_QUOTES, 'UTF-8') ?> status for <?= htmlspecialchars($barangay, ENT_QUOTES, 'UTF-8') ?>" class="lydo-annual-status w-full <?= $isReadOnly ? 'rounded-md border px-1 py-0 text-[9px] cursor-default' : 'cursor-pointer rounded-md border px-2 py-2 text-xs' ?> text-center font-semibold focus:outline-none focus:ring-2 focus:ring-blue-300 <?= $statusClass($rowStatus($field)) ?>" <?= $trackerAvailable && !$isReadOnly ? '' : 'disabled' ?>>
                                            <option value="" <?= $rowStatus($field) === '' ? 'selected' : '' ?>><?= $isReadOnly ? '' : 'Not set' ?></option>
                                            <option value="Complete" <?= $rowStatus($field) === 'Complete' ? 'selected' : '' ?>>Complied</option>
                                            <option value="With Correction" <?= $rowStatus($field) === 'With Correction' ? 'selected' : '' ?>>With Correction</option>
                                            <option value="Lacking" <?= $rowStatus($field) === 'Lacking' ? 'selected' : '' ?>>Lacking</option>
                                        </select>
                                        <?php $attachmentCount = count($attachments); ?>
                                        <span class="mx-auto mt-1 inline-flex rounded px-1.5 py-0.5 text-[9px] font-semibold <?= $attachmentCount > 0 ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' ?>">
                                            <?= $attachmentCount > 0 ? 'Uploaded' : 'Not uploaded' ?>
                                        </span>
                                        <?php foreach ($attachments as $attachmentIndex => $attachment): ?>
                                            <a
                                                class="mt-1 block text-center text-[9px] font-semibold text-blue-700 hover:text-blue-900"
                                                href="<?= htmlspecialchars(($GLOBALS['base_path'] ?? '/') . 'api/annual/attachment?owner_id=' . (int) $attachment['ownerId'] . '&folder=' . rawurlencode($attachment['folder']) . '&document=' . rawurlencode($attachmentKey) . '&file=' . rawurlencode($attachment['file']), ENT_QUOTES, 'UTF-8') ?>"
                                                <?php if ($annualDocuments[$attachmentKey]['kind'] === 'photo'): ?>
                                                    data-annual-image
                                                    aria-haspopup="dialog"
                                                <?php else: ?>
                                                    target="_blank"
                                                    rel="noopener"
                                                <?php endif; ?>
                                            >View <?= $annualDocuments[$attachmentKey]['kind'] === 'photo' ? 'photo' : 'file' ?><?= $attachmentCount > 1 ? ' ' . ((int) $attachmentIndex + 1) : '' ?></a>
                                            <?php if ($attachmentCount > 1): ?>
                                                <span class="block text-center text-[8px] leading-3 text-slate-500"><?= htmlspecialchars($attachment['folder'], ENT_QUOTES, 'UTF-8') ?></span>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </td>
                                <?php endforeach; ?>
                                <td class="border border-slate-200 <?= $isReadOnly ? 'p-1' : 'p-2' ?> align-middle">
                                    <?php if ($isReadOnly): ?>
                                        <div class="whitespace-pre-wrap break-words text-[9px] leading-3 text-slate-700"><?= htmlspecialchars(is_string($row['remarks'] ?? null) ? $row['remarks'] : '', ENT_QUOTES, 'UTF-8') ?></div>
                                    <?php else: ?>
                                        <textarea data-record-field="remarks" rows="2" maxlength="2000" aria-label="Remarks for <?= htmlspecialchars($barangay, ENT_QUOTES, 'UTF-8') ?>" placeholder="Add a note..." class="lydo-annual-remarks w-full resize-y rounded-md border border-slate-300 bg-white px-2 py-2 text-xs text-slate-700 placeholder:text-slate-400 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200" <?= $trackerAvailable ? '' : 'disabled' ?>><?= htmlspecialchars(is_string($row['remarks'] ?? null) ? $row['remarks'] : '', ENT_QUOTES, 'UTF-8') ?></textarea>
                                    <?php endif; ?>
                                </td>
                                <td class="border border-slate-200 p-2 align-middle">
                                    <select data-record-field="overall_status" aria-label="Overall status for <?= htmlspecialchars($barangay, ENT_QUOTES, 'UTF-8') ?>" class="lydo-annual-status w-full <?= $isReadOnly ? 'rounded-md border px-1 py-0 text-[9px] cursor-default' : 'cursor-pointer rounded-md border px-2 py-2 text-xs' ?> text-center font-semibold focus:outline-none focus:ring-2 focus:ring-blue-300 <?= $statusClass($rowStatus('overall_status')) ?>" <?= $trackerAvailable && !$isReadOnly ? '' : 'disabled' ?>>
                                        <option value="" <?= $rowStatus('overall_status') === '' ? 'selected' : '' ?>><?= $isReadOnly ? '' : 'Not set' ?></option>
                                        <option value="Complete" <?= $rowStatus('overall_status') === 'Complete' ? 'selected' : '' ?>>Complied</option>
                                        <option value="With Correction" <?= $rowStatus('overall_status') === 'With Correction' ? 'selected' : '' ?>>With Correction</option>
                                        <option value="Lacking" <?= $rowStatus('overall_status') === 'Lacking' ? 'selected' : '' ?>>Lacking</option>
                                    </select>
                                    <?php if (!$isReadOnly): ?>
                                        <span data-save-indicator class="mt-1 block min-h-4 text-center text-[10px] text-slate-500" aria-live="polite"></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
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
<script src="assets/js/annual-image-preview.js?v=annual-image-preview-1" defer></script>

<script>
(() => {
    const table = document.getElementById('lydoAnnualTable');
    if (!table || table.dataset.readOnly === 'true') return;

    const allowedStatusClasses = {
        '': 'border-slate-300 bg-slate-100 text-slate-600',
        'Complete': 'border-amber-300 bg-amber-100 text-amber-900',
        'With Correction': 'border-rose-300 bg-rose-100 text-rose-800',
        'Lacking': 'border-rose-300 bg-rose-100 text-rose-800'
    };
    const pendingSaves = new WeakMap();
    const search = document.getElementById('barangaySearch');

    function updateStatusStyle(select) {
        select.classList.remove(
            'border-slate-300', 'bg-slate-100', 'text-slate-600',
            'border-amber-300', 'bg-amber-100', 'text-amber-900',
            'border-rose-300', 'bg-rose-100', 'text-rose-800'
        );
        select.classList.add(...allowedStatusClasses[select.value].split(' '));
    }

    function saveRow(row) {
        const indicator = row.querySelector('[data-save-indicator]');
        const previous = pendingSaves.get(row);
        if (previous) {
            clearTimeout(previous);
        }
        indicator.textContent = 'Saving...';
        const timer = setTimeout(async () => {
            const record = {};
            row.querySelectorAll('[data-record-field]').forEach((input) => {
                record[input.dataset.recordField] = input.value;
            });
            try {
                const response = await fetch(table.dataset.saveUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-LYDO-Annual-CSRF': table.dataset.csrf
                    },
                    body: JSON.stringify({
                        year: Number(table.dataset.year),
                        barangay: row.dataset.barangay,
                        record
                    })
                });
                const result = await response.json();
                if (!response.ok || !result.success) {
                    throw new Error(result.message || 'Unable to save this record.');
                }
                indicator.textContent = 'Saved';
                indicator.classList.remove('text-rose-700');
                indicator.classList.add('text-emerald-700');
            } catch (error) {
                indicator.textContent = error.message || 'Save failed. Try again.';
                indicator.classList.remove('text-emerald-700');
                indicator.classList.add('text-rose-700');
            }
        }, 250);
        pendingSaves.set(row, timer);
    }

    table.querySelectorAll('.lydo-annual-status').forEach((select) => {
        select.addEventListener('change', () => {
            updateStatusStyle(select);
            saveRow(select.closest('.lydo-annual-row'));
        });
    });

    table.querySelectorAll('.lydo-annual-remarks').forEach((textarea) => {
        textarea.addEventListener('input', () => saveRow(textarea.closest('.lydo-annual-row')));
    });

    if (search) {
        search.addEventListener('input', () => {
            const query = search.value.trim().toLocaleLowerCase();
            table.querySelectorAll('.lydo-annual-row').forEach((row) => {
                row.hidden = !row.dataset.barangay.toLocaleLowerCase().includes(query);
            });
        });
    }
})();
</script>
