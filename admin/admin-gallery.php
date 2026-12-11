<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../db/pastil_db.php';
require_once __DIR__ . '/../include/auth.php';
require_once __DIR__ . '/../include/csrf.php';

$active_page = 'admin-gallery.php';

$pdo->exec("
    CREATE TABLE IF NOT EXISTS gallery (
        id           INT AUTO_INCREMENT PRIMARY KEY,
        src          VARCHAR(500) NOT NULL,
        title        VARCHAR(150) NOT NULL DEFAULT '',
        caption      VARCHAR(255) NOT NULL DEFAULT '',
        category     VARCHAR(60)  NOT NULL DEFAULT 'Food',
        show_on_site TINYINT(1)   NOT NULL DEFAULT 1,
        created_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
    )
");

$photo_categories = ['Food', 'Daily bundle', 'The shop', 'Customers'];

$flash = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate()) {
        http_response_code(403);
        exit('Invalid or missing CSRF token.');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_id'])) {
    $tid = (int)$_POST['toggle_id'];
    $pdo->prepare('UPDATE gallery SET show_on_site = NOT show_on_site WHERE id = ?')->execute([$tid]);
    header('Location: admin-gallery.php' . (!empty($_GET['cat']) ? '?cat=' . urlencode($_GET['cat']) : ''));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    $did = (int)$_POST['delete_id'];
    $row = $pdo->prepare('SELECT src FROM gallery WHERE id = ?');
    $row->execute([$did]);
    $row = $row->fetch();
    if ($row && str_starts_with($row['src'], '../')) {
        $path = __DIR__ . '/' . $row['src'];
        if (file_exists($path)) @unlink($path);
    }
    $pdo->prepare('DELETE FROM gallery WHERE id = ?')->execute([$did]);
    header('Location: admin-gallery.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_id'])) {
    $eid   = (int)$_POST['edit_id'];
    $title = trim($_POST['edit_title'] ?? '');
    $cat   = in_array($_POST['edit_category'], $photo_categories) ? $_POST['edit_category'] : 'Food';
    $pdo->prepare('UPDATE gallery SET title = ?, category = ? WHERE id = ?')->execute([$title, $cat, $eid]);
    header('Location: admin-gallery.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_photo'])) {
    $title    = trim($_POST['photo_title'] ?? 'Untitled');
    $category = in_array($_POST['photo_category'], $photo_categories) ? $_POST['photo_category'] : 'Food';
    $file     = $_FILES['photo_file'] ?? null;

    $upload_ok = false;
    $src       = '';

    if ($file && $file['error'] === UPLOAD_ERR_OK) {
        $ext     = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'webp'];
        if (in_array($ext, $allowed)) {
            $dir = __DIR__ . '/../assets/images/gallery/';
            if (!is_dir($dir)) mkdir($dir, 0755, true);
            $fname = 'photo_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            if (move_uploaded_file($file['tmp_name'], $dir . $fname)) {
                $src       = '../assets/images/gallery/' . $fname;
                $upload_ok = true;
            }
        }
    }

    if ($upload_ok) {
        $pdo->prepare('INSERT INTO gallery (src, title, category, show_on_site) VALUES (?, ?, ?, 1)')
            ->execute([$src, $title, $category]);
        $flash = 'success';
    } else {
        $flash = 'error';
    }
}

$active_cat = $_GET['cat'] ?? 'All photos';
if ($active_cat !== 'All photos' && !in_array($active_cat, $photo_categories)) {
    $active_cat = 'All photos';
}

if ($active_cat === 'All photos') {
    $photos = $pdo->query('SELECT * FROM gallery ORDER BY created_at DESC')->fetchAll();
} else {
    $stmt = $pdo->prepare('SELECT * FROM gallery WHERE category = ? ORDER BY created_at DESC');
    $stmt->execute([$active_cat]);
    $photos = $stmt->fetchAll();
}

$total = (int)$pdo->query('SELECT COUNT(*) FROM gallery')->fetchColumn();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pastil sa Daet – Gallery</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="../assets/styles/admin.css?v=<?= time() ?>">
</head>
<body class="d-flex">

<?php include '../include/aside.php'; ?>

<div class="admin-main overflow-hidden">
    <header class="admin-topbar d-flex align-items-center gap-3">
        <button class="sidebar-toggler d-lg-none" data-bs-toggle="offcanvas" data-bs-target="#mobileSidebar" aria-label="Open menu">
            <span></span><span></span><span></span>
        </button>
        <div>
            <h1 class="admin-page-title">Gallery</h1>
            <p class="admin-page-subtitle">Photos shown on the website</p>
        </div>
        <div class="ms-auto d-flex align-items-center gap-2">
            <div class="admin-search-wrap d-none d-sm-block">
                <input type="text" id="gallerySearch" class="admin-search-input" placeholder="Search..." data-filter>
            </div>
            <div class="user-avatar-circle">A</div>
        </div>
    </header>

    <main class="flex-grow-1 overflow-auto p-3 p-md-4">

        <?php if ($flash === 'success'): ?>
        <div class="alert border-0 rounded-3 mb-3 d-flex align-items-center gap-2 flash-success">
            Photo uploaded successfully.
        </div>
        <?php elseif ($flash === 'error'): ?>
        <div class="alert border-0 rounded-3 mb-3 flash-error">
            Upload failed. Please use a JPG or PNG file.
        </div>
        <?php endif; ?>

        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2 class="panel-title">All photos (<?= $total ?>)</h2>
            <button class="btn-brand-red btn-gradient-red" data-bs-toggle="modal" data-bs-target="#uploadModal">
                + Upload photos
            </button>
        </div>

        <label class="gallery-dropzone mb-4" id="dropZone" for="dzFileInput">
            <input type="file" id="dzFileInput" accept=".jpg,.jpeg,.png,.webp" multiple
                   class="visually-hidden">
            <svg xmlns="http://www.w3.org/2000/svg" id="dzIcon" width="32" height="32" fill="none"
                 viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" class="dz-icon">
                <path stroke-linecap="round" stroke-linejoin="round"
                      d="M3 16.5V19a1 1 0 001 1h16a1 1 0 001-1v-2.5M16 8l-4-4m0 0L8 8m4-4v12"/>
            </svg>
            <div id="dzText" class="dz-text">Drop photos here to upload</div>
            <div id="dzSub" class="dz-sub">or browse files (JPG or PNG)</div>
            <div id="dzPreviews" class="dz-preview-strip d-none"></div>
        </label>

        <div class="filter-bar mb-4">
            <?php
            $all_cats  = array_merge(['All photos'], $photo_categories);
            foreach ($all_cats as $cat):
                $href  = 'admin-gallery.php' . ($cat !== 'All photos' ? '?cat=' . urlencode($cat) : '');
                $is_active = ($cat === $active_cat);
            ?>
            <a href="<?= htmlspecialchars($href) ?>"
               class="filter-pill <?= $is_active ? 'active' : '' ?>">
                <?= htmlspecialchars($cat) ?>
            </a>
            <?php endforeach; ?>
        </div>

        <?php if (empty($photos)): ?>
        <div class="admin-card text-center py-5">
            <p class="muted">No photos in this category yet. Upload one above!</p>
        </div>
        <?php else: ?>
        <div class="row g-4" id="photoGrid">
            <?php foreach ($photos as $photo): ?>
            <div class="col-12 col-sm-6 col-md-4 col-xl-4 gallery-card-wrap"
                 data-title="<?= htmlspecialchars(strtolower($photo['title'])) ?>">
                <div class="admin-card p-0 overflow-hidden h-100">

                    <div class="gallery-new-img-wrap" data-label="<?= htmlspecialchars($photo['title']) ?>">
                        <img src="<?= htmlspecialchars($photo['src']) ?>"
                             alt="<?= htmlspecialchars($photo['title']) ?>"
                             class="gallery-new-img"
                             onerror="this.closest('.gallery-new-img-wrap').classList.add('gallery-placeholder')">
                    </div>

                    <div class="p-3">
                        <span class="gallery-cat-badge"><?= htmlspecialchars($photo['category']) ?></span>

                        <div class="mt-2 mb-3 gallery-card-title">
                            <?= htmlspecialchars($photo['title'] ?: 'Untitled') ?>
                        </div>

                        <form method="POST" class="d-flex align-items-center justify-content-between mb-3">
                            <?= csrf_field() ?>
                            <input type="hidden" name="toggle_id" value="<?= (int)$photo['id'] ?>">
                            <span class="toggle-label">Show on website</span>
                            <label class="switch">
                                <input type="checkbox" <?= $photo['show_on_site'] ? 'checked' : '' ?> onchange="this.closest('form').submit()">
                                <span class="slider"></span>
                            </label>
                        </form>

                        <div class="d-flex gap-2">
                            <button class="btn-table-action"
                                    data-bs-toggle="modal"
                                    data-bs-target="#editModal"
                                    data-id="<?= (int)$photo['id'] ?>"
                                    data-title="<?= htmlspecialchars($photo['title'], ENT_QUOTES) ?>"
                                    data-category="<?= htmlspecialchars($photo['category'], ENT_QUOTES) ?>">
                                Edit
                            </button>
                            <button class="btn-table-action is-danger"
                                    onclick="confirmDelete(<?= (int)$photo['id'] ?>, '<?= htmlspecialchars(addslashes($photo['title'])) ?>')">
                                Delete
                            </button>
                        </div>
                    </div>

                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <p class="mt-4 footnote">
            Customer photos are shown only with permission. Photos set to "Show on website" appear in the photo spots on the Home and About us pages.
        </p>

    </main>
</div>

<div class="modal fade" id="uploadModal" tabindex="-1" aria-labelledby="uploadModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 modal-soft">
            <form method="POST" enctype="multipart/form-data" id="uploadForm">
                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title panel-title" id="uploadModalLabel">Upload photo</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold label-sm">Photo file *</label>
                        <label class="modal-dz-box" id="modalDzBox" for="modalFileInput">
                            <input type="file" name="photo_file" id="modalFileInput"
                                   accept=".jpg,.jpeg,.png,.webp" class="visually-hidden" required>
                            <img id="modalPreviewImg" src="" alt="" class="photo-preview d-none">
                            <div id="modalDzHint">
                                <svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" fill="none"
                                     viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" class="dz-icon">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                          d="M3 16.5V19a1 1 0 001 1h16a1 1 0 001-1v-2.5M16 8l-4-4m0 0L8 8m4-4v12"/>
                                </svg>
                                <div class="dz-text dz-text-sm">Click or drop a photo here</div>
                                <div class="dz-sub dz-sub-sm">JPG or PNG, max 5 MB</div>
                            </div>
                        </label>
                        <div id="modalFileName" class="form-text mt-1 d-none"></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold label-sm">Title *</label>
                        <input type="text" name="photo_title" id="modalPhotoTitle" class="form-control"
                               placeholder="e.g. The one we started with" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold label-sm">Category *</label>
                        <select name="photo_category" class="form-select" required>
                            <?php foreach ($photo_categories as $cat): ?>
                            <option value="<?= htmlspecialchars($cat) ?>"><?= htmlspecialchars($cat) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0 gap-2">
                    <button type="button" class="btn-outline-pill btn-pill-sm" data-bs-dismiss="modal">Cancel</button>
                    <?= csrf_field() ?>
                    <button type="submit" name="upload_photo" class="btn-brand-red btn-gradient-red">Upload</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="editModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 modal-soft">
            <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="edit_id" id="editId">
                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title panel-title">Edit photo</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold label-sm">Title</label>
                        <input type="text" name="edit_title" id="editTitle" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold label-sm">Category</label>
                        <select name="edit_category" id="editCategory" class="form-select">
                            <?php foreach ($photo_categories as $cat): ?>
                            <option value="<?= htmlspecialchars($cat) ?>"><?= htmlspecialchars($cat) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0 gap-2">
                    <button type="button" class="btn-outline-pill btn-pill-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-gradient-lime btn-pill-sm">Save changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<form method="POST" id="deleteForm" class="d-none">
                <?= csrf_field() ?>
    <input type="hidden" name="delete_id" id="deleteId">
</form>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>

const uploadModal    = new bootstrap.Modal(document.getElementById('uploadModal'));
const modalFileInput = document.getElementById('modalFileInput');
const modalPreview   = document.getElementById('modalPreviewImg');
const modalDzHint    = document.getElementById('modalDzHint');
const modalDzBox     = document.getElementById('modalDzBox');
const modalFileName  = document.getElementById('modalFileName');
const modalTitle     = document.getElementById('modalPhotoTitle');

function loadFileIntoModal(file) {
    if (!file || !file.type.startsWith('image/')) return;

    const dt = new DataTransfer();
    dt.items.add(file);
    modalFileInput.files = dt.files;

    const reader = new FileReader();
    reader.onload = e => {
        modalPreview.src = e.target.result;
        modalPreview.classList.remove('d-none');
        modalDzHint.classList.add('d-none');
        modalDzBox.classList.add('has-file');
    };
    reader.readAsDataURL(file);

    if (!modalTitle.value) {
        modalTitle.value = file.name.replace(/\.[^.]+$/, '').replace(/[-_]/g, ' ');
    }

    modalFileName.textContent = file.name + ' (' + (file.size / 1024).toFixed(0) + ' KB)';
    modalFileName.classList.remove('d-none');
}

function resetModalFile() {
    modalPreview.src = '';
    modalPreview.classList.add('d-none');
    modalDzHint.classList.remove('d-none');
    modalDzBox.classList.remove('has-file');
    modalFileName.classList.add('d-none');
    modalFileName.textContent = '';
    modalTitle.value          = '';
    modalFileInput.value      = '';
}

modalFileInput.addEventListener('change', function() {
    if (this.files[0]) loadFileIntoModal(this.files[0]);
});

modalDzBox.addEventListener('dragover', e => {
    e.preventDefault();
    modalDzBox.classList.add('dragging');
});
modalDzBox.addEventListener('dragleave', () => modalDzBox.classList.remove('dragging'));
modalDzBox.addEventListener('drop', e => {
    e.preventDefault();
    modalDzBox.classList.remove('dragging');
    const file = e.dataTransfer.files[0];
    if (file) loadFileIntoModal(file);
});

document.getElementById('uploadModal').addEventListener('hidden.bs.modal', resetModalFile);

const dz      = document.getElementById('dropZone');
const dzText  = document.getElementById('dzText');
const dzInput = document.getElementById('dzFileInput');

dzInput.addEventListener('change', function() {
    if (!this.files.length) return;
    resetModalFile();
    loadFileIntoModal(this.files[0]);
    uploadModal.show();
    this.value = '';
});

dz.addEventListener('dragover', e => {
    e.preventDefault();
    dz.classList.add('dragging');
    dzText.textContent = 'Release to upload';
});

dz.addEventListener('dragleave', e => {
    if (!dz.contains(e.relatedTarget)) {
        dz.classList.remove('dragging');
        dzText.textContent = 'Drop photos here to upload';
    }
});

document.addEventListener('dragover', e => e.preventDefault());
document.addEventListener('drop', e => {
    e.preventDefault();
    dz.classList.remove('dragging');
    dzText.textContent = 'Drop photos here to upload';

    const files = [...e.dataTransfer.files].filter(f => f.type.startsWith('image/'));
    if (!files.length) return;

    resetModalFile();
    loadFileIntoModal(files[0]);
    uploadModal.show();

    if (files.length > 1) {
        setTimeout(() => {
            alert(files.length + ' files detected. Only the first one has been loaded. Please upload them one at a time.');
        }, 400);
    }
});

document.getElementById('editModal').addEventListener('show.bs.modal', function(e) {
    const btn = e.relatedTarget;
    document.getElementById('editId').value       = btn.dataset.id;
    document.getElementById('editTitle').value    = btn.dataset.title;
    document.getElementById('editCategory').value = btn.dataset.category;
});

function confirmDelete(id, title) {
    if (confirm('Delete photo "' + title + '"? This cannot be undone.')) {
        document.getElementById('deleteId').value = id;
        document.getElementById('deleteForm').submit();
    }
}

document.getElementById('gallerySearch')?.addEventListener('input', function() {
    const q = this.value.toLowerCase();
    document.querySelectorAll('.gallery-card-wrap').forEach(card => {
        card.classList.toggle('d-none', !card.dataset.title.includes(q));
    });
});
</script>
</body>
</html>
