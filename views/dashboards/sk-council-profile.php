<?php
require_once 'core/Database.php';

$database = new Database();
$db = $database->connect();
$barangay_name = trim(str_replace('Barangay ', '', $_SESSION['barangay_name'] ?? ''));
$profileStmt = $db->prepare('SELECT image_path FROM sk_council_profiles WHERE barangay_name = :barangay_name LIMIT 1');
$profileStmt->execute([':barangay_name' => $barangay_name]);
$council_image_path = $profileStmt->fetchColumn() ?: null;

$page_title = 'SK Council Photo';
ob_start();
?>
<section class="mx-auto max-w-3xl">
    <div class="mb-6">
        <h3 class="text-xl font-bold text-slate-900">SK Council Photo</h3>
        <p class="mt-1 text-sm text-slate-600">Upload a photo of your SK Council. It will appear on the public barangay page and in the dashboard profile icon.</p>
    </div>

    <div class="card p-6">
        <?php if ($council_image_path && is_file($council_image_path)): ?>
            <img id="councilPhotoPreview" src="/FundSystem/<?= htmlspecialchars(ltrim($council_image_path, '/'), ENT_QUOTES, 'UTF-8') ?>" alt="Current SK Council photo" class="mb-6 max-h-72 w-full rounded-xl object-cover">
        <?php else: ?>
            <img id="councilPhotoPreview" src="" alt="SK Council photo preview" class="mb-6 hidden max-h-72 w-full rounded-xl object-cover">
            <div id="councilPhotoPlaceholder" class="mb-6 flex h-48 items-center justify-center rounded-xl border-2 border-dashed border-slate-300 bg-slate-50 text-sm text-slate-500">No SK Council photo uploaded yet</div>
        <?php endif; ?>

        <form id="councilPhotoForm" class="space-y-4">
            <div>
                <label for="councilPhotoInput" class="mb-1.5 block text-sm font-semibold text-slate-700">Choose a JPEG photo</label>
                <input type="file" id="councilPhotoInput" name="photo" accept="image/jpeg,.jpg,.jpeg" required class="block w-full text-sm text-slate-700 file:mr-4 file:rounded-lg file:border-0 file:bg-slate-100 file:px-4 file:py-2 file:font-semibold hover:file:bg-slate-200">
                <p class="mt-1 text-xs text-slate-500">JPEG only (.jpg or .jpeg), up to 5MB.</p>
            </div>
            <button type="submit" id="saveCouncilPhoto" class="rounded-lg bg-slate-900 px-5 py-2.5 text-sm font-semibold text-white hover:bg-slate-800">Save Council Photo</button>
        </form>
    </div>
</section>

<script>
const councilPhotoInput = document.getElementById('councilPhotoInput');
const councilPhotoPreview = document.getElementById('councilPhotoPreview');
const councilPhotoPlaceholder = document.getElementById('councilPhotoPlaceholder');
const councilPhotoForm = document.getElementById('councilPhotoForm');

councilPhotoInput.addEventListener('change', () => {
    const file = councilPhotoInput.files[0];
    if (!file) return;

    const extension = file.name.split('.').pop().toLowerCase();
    if (!['jpg', 'jpeg'].includes(extension) || (file.type && file.type !== 'image/jpeg')) {
        councilPhotoInput.value = '';
        Swal.fire({
            icon: 'error',
            title: 'JPEG required',
            text: 'Please choose a JPEG image (.jpg or .jpeg).',
            confirmButtonColor: '#0f172a'
        });
        return;
    }

    councilPhotoPreview.src = URL.createObjectURL(file);
    councilPhotoPreview.classList.remove('hidden');
    if (councilPhotoPlaceholder) councilPhotoPlaceholder.classList.add('hidden');
});

councilPhotoForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    const button = document.getElementById('saveCouncilPhoto');
    button.disabled = true;
    button.textContent = 'Saving...';

    try {
        const response = await fetch('/FundSystem/api/sk-council/update_profile', {
            method: 'POST',
            body: new FormData(councilPhotoForm)
        });
        const result = await response.json();

        if (!result.success) {
            throw new Error(result.message || 'Unable to save the SK Council photo.');
        }

        await Swal.fire({
            icon: 'success',
            title: 'Photo published',
            text: result.message,
            confirmButtonColor: '#0f172a'
        });
        window.location.reload();
    } catch (error) {
        Swal.fire({
            icon: 'error',
            title: 'Upload failed',
            text: error.message || 'Could not connect to the server. Please try again.',
            confirmButtonColor: '#0f172a'
        });
    } finally {
        button.disabled = false;
        button.textContent = 'Save Council Photo';
    }
});
</script>
<?php
$content = ob_get_clean();
require 'views/layout.php';
?>
