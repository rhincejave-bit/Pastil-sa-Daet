<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../db/pastil_db.php';
require_once __DIR__ . '/../include/auth.php';
require_once __DIR__ . '/../include/csrf.php';

$active_page = 'admin-products.php';

$categories = $pdo->query('SELECT id, name FROM categories ORDER BY display_order, id')->fetchAll();

$success_msg = '';
$error_msg   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !csrf_validate()) {
    http_response_code(403);
    exit('Invalid or missing CSRF token.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_product'])) {
    $name     = trim($_POST['product_name'] ?? '');
    $cat_id   = (int)($_POST['category_id'] ?? 0);
    $price    = (float)($_POST['price'] ?? 0);
    $desc     = trim($_POST['description'] ?? '');
    $avail    = isset($_POST['is_available']) ? 1 : 0;
    $label    = $_POST['label'] ?? '';
    $best     = $label === 'best_seller' ? 1 : 0;
    $promo    = $label === 'daily_promo' ? 1 : 0;

    $favorite  = isset($_POST['is_favorite']) ? 1 : 0;
    $fav_full  = false;
    if ($favorite && (int)$pdo->query('SELECT COUNT(*) FROM products WHERE is_favorite = 1')->fetchColumn() >= 3) {
        $favorite = 0;
        $fav_full = true;
    }

    if ($name && $cat_id && $price > 0) {
        $image = '';
        if (!empty($_FILES['photo_file']['name']) && $_FILES['photo_file']['error'] === UPLOAD_ERR_OK) {
            $ext     = strtolower(pathinfo($_FILES['photo_file']['name'], PATHINFO_EXTENSION));
            $allowed = ['jpg', 'jpeg', 'png', 'webp'];
            if (in_array($ext, $allowed)) {
                $dir = __DIR__ . '/../assets/images/products/';
                if (!is_dir($dir)) mkdir($dir, 0755, true);
                $fname = 'prod_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                if (move_uploaded_file($_FILES['photo_file']['tmp_name'], $dir . $fname)) {
                    $image = '../assets/images/products/' . $fname;
                }
            }
        }

        $stmt = $pdo->prepare('INSERT INTO products (category_id, name, description, price, image, is_available, is_best_seller, is_daily_promo, is_favorite)
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([$cat_id, $name, $desc, $price, $image, $avail, $best, $promo, $favorite]);
        $success_msg = 'Product "' . htmlspecialchars($name) . '" added successfully!';
        if ($fav_full) {
            $success_msg .= ' Customer favorites already has 3 products, so this one was not added there.';
        }
    } else {
        $error_msg = 'Please fill in all required fields (name, category, price).';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_id'])) {
    $tid = (int)$_POST['toggle_id'];
    $pdo->prepare('UPDATE products SET is_available = NOT is_available WHERE id = ?')->execute([$tid]);
    header('Location: admin-products.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    $did = (int)$_POST['delete_id'];
    $row = $pdo->prepare('SELECT image FROM products WHERE id = ?');
    $row->execute([$did]);
    $row = $row->fetch();
    if ($row && $row['image'] && str_starts_with($row['image'], '../')) {
        $path = __DIR__ . '/' . $row['image'];
        if (file_exists($path)) @unlink($path);
    }
    $pdo->prepare('DELETE FROM products WHERE id = ?')->execute([$did]);
    header('Location: admin-products.php');
    exit;
}

if (isset($_GET['updated'])) {
    $success_msg = 'Product updated.';
}

$products = $pdo->query("
    SELECT p.id, p.name, c.name AS category, p.price, p.is_available, p.image, p.description, p.category_id,
           p.is_best_seller, p.is_daily_promo, p.is_favorite
    FROM products p
    LEFT JOIN categories c ON c.id = p.category_id
    ORDER BY p.id DESC
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pastil sa Daet – Products</title>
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
            <h1 class="admin-page-title">Products</h1>
            <p class="admin-page-subtitle">Manage what customers can order</p>
        </div>
        <div class="d-flex align-items-center gap-2 ms-auto">
            <div class="admin-search-wrap d-none d-sm-block">
                <input type="text" id="productSearch" class="admin-search-input" placeholder="Search..." data-filter>
            </div>
            <div class="user-avatar-circle">A</div>
        </div>
    </header>

    <main class="flex-grow-1 overflow-auto p-3 p-md-4">

        <?php if ($success_msg): ?>
        <div class="alert border-0 rounded-3 d-flex align-items-center gap-2 mb-3 flash-success">
            <?= $success_msg ?>
        </div>
        <?php endif; ?>
        <?php if ($error_msg): ?>
        <div class="alert border-0 rounded-3 d-flex align-items-center gap-2 mb-3 flash-error">
            <?= htmlspecialchars($error_msg) ?>
        </div>
        <?php endif; ?>

        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2 class="panel-title">
                All products (<?= count($products) ?>)
            </h2>
            <button type="button" class="btn-brand-red btn-gradient-red" id="showAddForm">
                + Add new product
            </button>
        </div>

        <div class="row g-4 align-items-start">
        <div class="col-12 col-xxl-8 products-list-col">
        <div class="admin-card">
            <h2 class="panel-title mb-3">Product list</h2>
            <div class="table-responsive">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Photo</th>
                            <th>Product</th>
                            <th class="d-none d-sm-table-cell">Category</th>
                            <th>Price</th>
                            <th>Available</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody id="productTableBody">
                        <?php if (empty($products)): ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">No products yet. Add one!</td>
                        </tr>
                        <?php endif; ?>
                        <?php foreach ($products as $prod): ?>
                        <tr class="product-row" data-name="<?= htmlspecialchars(strtolower($prod['name'])) ?>">
                            <td>
                                <?php if ($prod['image']): ?>
                                <img src="<?= htmlspecialchars($prod['image']) ?>"
                                     alt="<?= htmlspecialchars($prod['name']) ?>"
                                     class="thumb-cell"
                                     onerror="this.src='../assets/images/logo.png'">
                                <?php else: ?>
                                <div class="thumb-cell thumb-empty d-flex align-items-center justify-content-center">
                                    <span class="thumb-empty-text">No<br>photo</span>
                                </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= htmlspecialchars($prod['name']) ?>
                                <?php $tags = array_filter([
                                    $prod['is_favorite'] ? 'Favorite' : '',
                                    $prod['is_best_seller'] ? 'Best seller' : '',
                                    $prod['is_daily_promo'] ? 'Daily promo' : '',
                                ]); ?>
                                <?php if ($tags): ?>
                                <div class="hint-text"><?= htmlspecialchars(implode(' · ', $tags)) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="d-none d-sm-table-cell muted">
                                <?= htmlspecialchars($prod['category'] ?? '-') ?>
                            </td>
                            <td>&#8369;<?= number_format((float)$prod['price'], 2) ?></td>
                            <td>
                                <form method="POST" class="d-inline">
                                    <input type="hidden" name="toggle_id" value="<?= (int)$prod['id'] ?>">
                                    <?= csrf_field() ?>
                                    <label class="switch">
                                        <input type="checkbox" <?= $prod['is_available'] ? 'checked' : '' ?> onchange="this.closest('form').submit()">
                                        <span class="slider"></span>
                                    </label>
                                </form>
                            </td>
                            <td>
                                <a class="btn-table-action text-decoration-none"
                                   href="admin-edit-product.php?id=<?= (int)$prod['id'] ?>">Edit</a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        </div>
        <div class="col-12 products-add-col">
            <section class="admin-card" aria-labelledby="addTitle">
                <h2 class="panel-title mb-3" id="addTitle">Add new product</h2>
                <form method="POST" enctype="multipart/form-data" id="addForm">
                    <?= csrf_field() ?>
                <div>
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label fw-semibold label-sm">Product photo</label>
                            <label class="drop-photo-box w-100" id="addDropBox">
                                <input type="file" name="photo_file" accept=".jpg,.jpeg,.png,.webp"
                                       class="visually-hidden" id="addPhotoInput"
                                       onchange="previewPhoto(this,'addPreview','addDropBox')">
                                <img id="addPreview" src="" alt="" class="photo-preview d-none">
                                <div id="addDropHint">
                                    <div class="drop-photo-title">Drop a photo here</div>
                                    <div class="drop-photo-sub">or browse files (JPG or PNG)</div>
                                </div>
                            </label>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold label-sm">Product name *</label>
                            <input type="text" name="product_name" class="form-control"
                                   placeholder="e.g. Pastil" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold label-sm">Category *</label>
                            <select name="category_id" class="form-select" required>
                                <option value="" disabled selected>Select a category</option>
                                <?php foreach ($categories as $cat): ?>
                                <option value="<?= (int)$cat['id'] ?>"><?= htmlspecialchars($cat['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold label-sm">Price (&#8369;) *</label>
                            <input type="number" step="0.50" name="price" class="form-control"
                                   placeholder="0.00" min="0" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold label-sm" for="addLabel">Menu label</label>
                            <select name="label" id="addLabel" class="form-select">
                                <option value="">None</option>
                                <option value="best_seller">Best seller</option>
                                <option value="daily_promo">Daily promo</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <div class="d-flex align-items-center justify-content-between">
                                <div>
                                    <div class="fw-semibold label-sm">Show in Customer favorites</div>
                                    <div class="hint-text">Home page, up to 3 products</div>
                                </div>
                                <label class="switch">
                                    <input type="checkbox" name="is_favorite" aria-label="Show in Customer favorites">
                                    <span class="slider"></span>
                                </label>
                            </div>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold label-sm">Description</label>
                            <textarea name="description" class="form-control" rows="3"
                                      placeholder="Short description for the menu card"></textarea>
                        </div>
                        <div class="col-12">
                            <div class="d-flex align-items-center justify-content-between">
                                <div>
                                    <div class="fw-semibold label-sm">Available for ordering</div>
                                </div>
                                <label class="switch">
                                    <input type="checkbox" name="is_available" checked>
                                    <span class="slider"></span>
                                </label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="d-grid gap-2 mt-3">
                    <button type="submit" name="add_product" class="btn-brand-red btn-gradient-red">Save product</button>
                    <button type="reset" class="btn-outline-pill">Cancel</button>
                </div>
            </form>
            </section>
        </div>
        </div>
    </main>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function previewPhoto(input, previewId, dropBoxId) {
    const file = input.files[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = e => {
        const preview = document.getElementById(previewId);
        preview.src = e.target.result;
        preview.classList.remove('d-none');
        if (dropBoxId) {
            document.getElementById('addDropHint').classList.add('d-none');
        }
    };
    reader.readAsDataURL(file);
}

document.getElementById('showAddForm').addEventListener('click', function () {
    const field = document.querySelector('#addForm [name="product_name"]');
    field.scrollIntoView({ behavior: 'smooth', block: 'center' });
    field.focus({ preventScroll: true });
});

document.getElementById('addForm').addEventListener('reset', function () {
    const preview = document.getElementById('addPreview');
    preview.removeAttribute('src');
    preview.classList.add('d-none');
    document.getElementById('addDropHint').classList.remove('d-none');
});

document.getElementById('productSearch')?.addEventListener('input', function() {
    const q = this.value.toLowerCase();
    document.querySelectorAll('.product-row').forEach(row => {
        row.classList.toggle('d-none', !row.dataset.name.includes(q));
    });
});
</script>
</body>
</html>
